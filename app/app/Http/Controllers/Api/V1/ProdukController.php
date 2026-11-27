<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProdukController extends Controller
{
    private const URUT_YANG_DIIZINKAN = ['nama', '-nama', 'harga', '-harga', 'created_at', '-created_at'];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'nama' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'harga_min' => ['nullable', 'integer', 'min:0'],
            'harga_max' => ['nullable', 'integer', 'min:0', 'gte:harga_min'],
            'urut' => ['nullable', 'in:'.implode(',', self::URUT_YANG_DIIZINKAN)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Produk::query()->tersedia()->with(['toko:id,nama,slug', 'kategori:id,nama,slug']);

        if ($request->filled('nama')) {
            $query->where('nama', 'like', '%'.$request->input('nama').'%');
        }

        if ($request->filled('kategori')) {
            $query->whereHas('kategori', fn ($q) => $q->where('slug', $request->input('kategori')));
        }

        if ($request->filled('harga_min')) {
            $query->where('harga', '>=', $request->integer('harga_min'));
        }

        if ($request->filled('harga_max')) {
            $query->where('harga', '<=', $request->integer('harga_max'));
        }

        $urut = $request->input('urut', '-created_at');
        $arah = str_starts_with($urut, '-') ? 'desc' : 'asc';
        $query->orderBy(ltrim($urut, '-'), $arah);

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

    public function show(Produk $produk): JsonResponse
    {
        // Produk nonaktif atau dari toko nonaktif tidak boleh terlihat publik
        if (! Produk::tersedia()->whereKey($produk->id)->exists()) {
            return response()->json([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Data tidak ditemukan.',
                    'details' => null,
                ],
            ], 404);
        }

        return response()->json([
            'data' => $produk->load(['toko:id,nama,slug', 'kategori:id,nama,slug']),
            'meta' => null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'harga' => ['required', 'integer', 'min:0'],
            'stok' => ['required', 'integer', 'min:0'],
            'kategori_ids' => ['nullable', 'array'],
            'kategori_ids.*' => ['integer', 'distinct', 'exists:kategori,id'],
        ]);

        $toko = $request->user()->toko;

        if (! $toko) {
            return response()->json([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Buat toko terlebih dahulu sebelum menambah produk.',
                    'details' => null,
                ],
            ], 409);
        }

        $produk = DB::transaction(function () use ($data, $toko) {
            $produk = $toko->produk()->create([
                'nama' => $data['nama'],
                'slug' => $this->buatSlug($data['nama'], $toko->id),
                'deskripsi' => $data['deskripsi'] ?? null,
                'harga' => $data['harga'],
                'stok' => $data['stok'],
                'status' => 'aktif',
            ]);

            if ($data['stok'] > 0) {
                StokMutasi::create([
                    'produk_id' => $produk->id,
                    'perubahan' => $data['stok'],
                    'alasan' => 'penyesuaian',
                ]);
            }

            $produk->kategori()->sync($data['kategori_ids'] ?? []);

            return $produk;
        });

        return response()->json([
            'data' => $produk->load('kategori:id,nama,slug'),
            'meta' => null,
        ], 201);
    }

    public function update(Request $request, Produk $produk): JsonResponse
    {
        $this->pastikanPemilikAtauAdmin($request, $produk);

        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'deskripsi' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'harga' => ['sometimes', 'required', 'integer', 'min:0'],
            'status' => ['sometimes', 'required', 'in:aktif,nonaktif'],
            'kategori_ids' => ['sometimes', 'array'],
            'kategori_ids.*' => ['integer', 'distinct', 'exists:kategori,id'],
            // stok tidak diubah di sini; lewat checkout/pembatalan atau penyesuaian terpisah
        ]);

        DB::transaction(function () use ($data, $produk) {
            if (isset($data['nama'])) {
                $data['slug'] = $this->buatSlug($data['nama'], $produk->toko_id, $produk->id);
            }

            $kategoriIds = $data['kategori_ids'] ?? null;
            unset($data['kategori_ids']);

            $produk->update($data + ['version' => $produk->version + 1]);

            if ($kategoriIds !== null) {
                $produk->kategori()->sync($kategoriIds);
            }
        });

        return response()->json([
            'data' => $produk->fresh()->load('kategori:id,nama,slug'),
            'meta' => null,
        ]);
    }

    public function destroy(Request $request, Produk $produk)
    {
        $this->pastikanPemilikAtauAdmin($request, $produk);

        // Soft delete: pesanan lama tetap merujuk produk ini
        $produk->delete();

        return response()->noContent();
    }

    private function pastikanPemilikAtauAdmin(Request $request, Produk $produk): void
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return;
        }

        if (! $produk->toko || $produk->toko->user_id !== $user->id) {
            throw new AuthorizationException('Anda tidak memiliki akses ke produk ini.');
        }
    }

    private function buatSlug(string $nama, int $tokoId, ?int $abaikanId = null): string
    {
        $dasar = Str::slug($nama);
        $slug = $dasar;
        $nomor = 2;

        while (
            Produk::withTrashed()
                ->where('toko_id', $tokoId)
                ->where('slug', $slug)
                ->when($abaikanId, fn ($q) => $q->where('id', '!=', $abaikanId))
                ->exists()
        ) {
            $slug = $dasar.'-'.$nomor++;
        }

        return $slug;
    }
}