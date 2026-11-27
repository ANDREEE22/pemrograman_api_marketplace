<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Keranjang;
use App\Models\KeranjangItem;
use App\Models\Produk;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class KeranjangController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $keranjang = $this->keranjangUser($request);

        return response()->json([
            'data' => $this->ringkasan($keranjang),
            'meta' => null,
        ]);
    }

    public function tambahItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'produk_id' => ['required', 'integer', 'exists:produk,id'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $produk = Produk::tersedia()->find($data['produk_id']);

        if (! $produk) {
            throw ValidationException::withMessages([
                'produk_id' => ['Produk tidak tersedia.'],
            ]);
        }

        $keranjang = $this->keranjangUser($request);

        $item = KeranjangItem::firstOrNew([
            'keranjang_id' => $keranjang->id,
            'produk_id' => $produk->id,
        ]);

        $jumlahBaru = ($item->jumlah ?? 0) + $data['jumlah'];

        if ($jumlahBaru > $produk->stok) {
            throw ValidationException::withMessages([
                'jumlah' => ["Stok tersedia hanya {$produk->stok}."],
            ]);
        }

        $item->jumlah = $jumlahBaru;
        $item->save();

        return response()->json([
            'data' => $this->ringkasan($keranjang),
            'meta' => null,
        ], 201);
    }

    public function ubahItem(Request $request, KeranjangItem $item): JsonResponse
    {
        $this->pastikanMilik($request, $item);

        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        if ($data['jumlah'] > $item->produk->stok) {
            throw ValidationException::withMessages([
                'jumlah' => ["Stok tersedia hanya {$item->produk->stok}."],
            ]);
        }

        $item->update(['jumlah' => $data['jumlah']]);

        return response()->json([
            'data' => $this->ringkasan($item->keranjang),
            'meta' => null,
        ]);
    }

    public function hapusItem(Request $request, KeranjangItem $item)
    {
        $this->pastikanMilik($request, $item);

        $item->delete();

        return response()->noContent();
    }

    private function keranjangUser(Request $request): Keranjang
    {
        return Keranjang::firstOrCreate(['user_id' => $request->user()->id]);
    }

    private function pastikanMilik(Request $request, KeranjangItem $item): void
    {
        if ($item->keranjang->user_id !== $request->user()->id) {
            throw new AuthorizationException('Item ini bukan bagian dari keranjang Anda.');
        }
    }

    private function ringkasan(Keranjang $keranjang): array
    {
        $keranjang->load('item.produk:id,nama,harga,stok');

        $item = $keranjang->item->map(fn (KeranjangItem $i) => [
            'id' => $i->id,
            'produk_id' => $i->produk_id,
            'nama' => $i->produk->nama,
            'harga' => $i->produk->harga,
            'jumlah' => $i->jumlah,
            'subtotal' => $i->produk->harga * $i->jumlah,
        ]);

        return [
            'item' => $item->values(),
            'total' => $item->sum('subtotal'),
        ];
    }
}