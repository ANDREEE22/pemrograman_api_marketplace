<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AturanBisnisException;
use App\Http\Controllers\Controller;
use App\Models\IdempotencyKey;
use App\Models\Keranjang;
use App\Models\Pesanan;
use App\Models\PesananItem;
use App\Models\StokMutasi;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PesananController extends Controller
{
    private const TRANSISI = [
        'menunggu' => ['diproses', 'dibatalkan'],
        'diproses' => ['dikirim'],
        'dikirim' => ['selesai'],
    ];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'in:menunggu,diproses,dikirim,selesai,dibatalkan'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        $query = Pesanan::query()->with('item')->latest();

        if ($user->isPembeli()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isPenjual()) {
            $query->whereHas('toko', fn ($q) => $q->where('user_id', $user->id));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $hasil = $query->paginate($request->integer('per_page', 10));

        return response()->json([
            'data' => $hasil->items(),
            'meta' => [
                'current_page' => $hasil->currentPage(),
                'per_page' => $hasil->perPage(),
                'total' => $hasil->total(),
                'last_page' => $hasil->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Pesanan $pesanan): JsonResponse
    {
        $this->pastikanBisaLihat($request->user(), $pesanan);

        return response()->json([
            'data' => $pesanan->load('item', 'toko:id,nama,slug'),
            'meta' => null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $kunci = $request->header('Idempotency-Key');

        if (! $kunci || strlen($kunci) > 255) {
            return $this->error('VALIDATION_ERROR', 'Data tidak valid.', 422, [
                'Idempotency-Key' => ['Header Idempotency-Key wajib diisi (maksimal 255 karakter).'],
            ]);
        }

        $data = $request->validate([
            'alamat_pengiriman' => ['required', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $hash = hash('sha256', json_encode($data));

        $sebelumnya = IdempotencyKey::where('user_id', $user->id)
            ->where('kunci', $kunci)
            ->first();

        if ($sebelumnya) {
            if ($sebelumnya->request_hash !== $hash) {
                return $this->error(
                    'IDEMPOTENCY_KEY_REUSED',
                    'Idempotency-Key ini sudah dipakai untuk permintaan yang berbeda.',
                    422
                );
            }

            if ($sebelumnya->status === 'diproses') {
                return $this->error(
                    'IDEMPOTENCY_IN_PROGRESS',
                    'Permintaan dengan kunci ini sedang diproses.',
                    409
                );
            }

            // Permintaan ulang yang sudah selesai: kembalikan respons yang tersimpan
            return response()->json($sebelumnya->response_body, $sebelumnya->response_status);
        }

        try {
            $record = IdempotencyKey::create([
                'user_id' => $user->id,
                'kunci' => $kunci,
                'endpoint' => 'POST /api/v1/pesanan',
                'request_hash' => $hash,
                'status' => 'diproses',
                'expires_at' => now()->addDay(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan dengan kunci sama datang bersamaan
            return $this->error(
                'IDEMPOTENCY_IN_PROGRESS',
                'Permintaan dengan kunci ini sedang diproses.',
                409
            );
        }

        try {
            $hasil = DB::transaction(
                fn () => $this->prosesCheckout($user, $data['alamat_pengiriman'])
            );
        } catch (AturanBisnisException $e) {
            // Gagal karena aturan bisnis: hapus kunci agar pembeli bisa mencoba lagi
            $record->delete();

            return $this->error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        } catch (Throwable $e) {
            $record->delete();

            throw $e;
        }

        $respons = [
            'data' => $hasil->toArray(),
            'meta' => null,
        ];

        $record->update([
            'status' => 'selesai',
            'response_status' => 201,
            'response_body' => $respons,
        ]);

        return response()->json($respons, 201);
    }

    public function update(Request $request, Pesanan $pesanan): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:diproses,dikirim,selesai,dibatalkan'],
            'no_resi' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $tujuan = $data['status'];
        $pesanan->loadMissing('toko');

        $boleh = match (true) {
            $user->isAdmin() => true,
            $user->isPenjual() => $pesanan->toko->user_id === $user->id,
            $user->isPembeli() => $pesanan->user_id === $user->id && $tujuan === 'dibatalkan',
            default => false,
        };

        if (! $boleh) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk mengubah pesanan ini.');
        }

        try {
            $hasil = DB::transaction(function () use ($pesanan, $tujuan, $data) {
                // Kunci baris agar dua perubahan status tidak berjalan bersamaan
                $terkunci = Pesanan::lockForUpdate()->findOrFail($pesanan->id);

                if (! in_array($tujuan, self::TRANSISI[$terkunci->status] ?? [], true)) {
                    throw new AturanBisnisException(
                        'CONFLICT',
                        "Pesanan berstatus {$terkunci->status} tidak dapat diubah menjadi {$tujuan}.",
                        [],
                        409
                    );
                }

                if ($tujuan === 'dibatalkan') {
                    $this->kembalikanStok($terkunci);
                }

                $terkunci->update([
                    'status' => $tujuan,
                    'no_resi' => $data['no_resi'] ?? $terkunci->no_resi,
                ]);

                return $terkunci;
            });
        } catch (AturanBisnisException $e) {
            return $this->error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return response()->json([
            'data' => $hasil->load('item'),
            'meta' => null,
        ]);
    }

    private function prosesCheckout(User $user, string $alamat): Collection
    {
        $keranjang = Keranjang::with('item.produk')
            ->where('user_id', $user->id)
            ->first();

        if (! $keranjang || $keranjang->item->isEmpty()) {
            throw new AturanBisnisException('VALIDATION_ERROR', 'Keranjang kosong.', [], 422);
        }

        // Kurangi stok secara atomik. Jika stok tidak cukup, baris tidak terpengaruh.
        $kekurangan = [];

        foreach ($keranjang->item as $item) {
            $berhasil = DB::table('produk')
                ->where('id', $item->produk_id)
                ->where('status', 'aktif')
                ->whereNull('deleted_at')
                ->where('stok', '>=', $item->jumlah)
                ->decrement('stok', $item->jumlah, ['version' => DB::raw('version + 1')]);

            if ($berhasil === 0) {
                $kekurangan[] = [
                    'produk_id' => $item->produk_id,
                    'nama' => $item->produk->nama,
                    'diminta' => $item->jumlah,
                    'tersedia' => (int) DB::table('produk')
                        ->where('id', $item->produk_id)
                        ->lockForUpdate()
                        ->value('stok'),
                ];
            }
        }

        if (! empty($kekurangan)) {
            // Melempar exception membuat seluruh transaksi di-rollback
            throw new AturanBisnisException(
                'CONFLICT',
                'Stok tidak mencukupi atau produk tidak tersedia.',
                $kekurangan,
                409
            );
        }

        // Satu pesanan per toko
        $perToko = $keranjang->item->groupBy(fn ($item) => $item->produk->toko_id);
        $hasil = collect();

        foreach ($perToko as $tokoId => $items) {
            $total = $items->sum(fn ($i) => $i->produk->harga * $i->jumlah);

            $pesanan = Pesanan::create([
                'nomor_pesanan' => 'INV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'user_id' => $user->id,
                'toko_id' => $tokoId,
                'status' => 'menunggu',
                'total_harga' => $total,
                'alamat_pengiriman' => $alamat,
            ]);

            foreach ($items as $item) {
                PesananItem::create([
                    'pesanan_id' => $pesanan->id,
                    'produk_id' => $item->produk_id,
                    'nama_produk' => $item->produk->nama,
                    'harga_satuan' => $item->produk->harga,
                    'jumlah' => $item->jumlah,
                    'subtotal' => $item->produk->harga * $item->jumlah,
                ]);

                StokMutasi::create([
                    'produk_id' => $item->produk_id,
                    'pesanan_id' => $pesanan->id,
                    'perubahan' => -$item->jumlah,
                    'alasan' => 'checkout',
                ]);
            }

            $hasil->push($pesanan->load('item'));
        }

        $keranjang->item()->delete();

        return $hasil;
    }

    private function kembalikanStok(Pesanan $pesanan): void
    {
        foreach ($pesanan->item()->get() as $item) {
            DB::table('produk')
                ->where('id', $item->produk_id)
                ->increment('stok', $item->jumlah, ['version' => DB::raw('version + 1')]);

            StokMutasi::create([
                'produk_id' => $item->produk_id,
                'pesanan_id' => $pesanan->id,
                'perubahan' => $item->jumlah,
                'alasan' => 'pembatalan',
            ]);
        }
    }

    private function pastikanBisaLihat($user, Pesanan $pesanan): void
    {
        $pesanan->loadMissing('toko');

        $boleh = $user->isAdmin()
            || ($user->isPembeli() && $pesanan->user_id === $user->id)
            || ($user->isPenjual() && $pesanan->toko->user_id === $user->id);

        if (! $boleh) {
            throw new AuthorizationException('Anda tidak memiliki akses ke pesanan ini.');
        }
    }

    private function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details ?: null,
            ],
        ], $status);
    }
}