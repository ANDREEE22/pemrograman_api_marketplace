<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Toko;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TokoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'nama' => ['nullable', 'string', 'max:100'],
            'urut' => ['nullable', 'in:nama,-nama,created_at,-created_at'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Toko::query()->where('status', 'aktif');

        if ($request->filled('nama')) {
            $query->where('nama', 'like', '%'.$request->input('nama').'%');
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

    public function show(Toko $toko): JsonResponse
    {
        return response()->json([
            'data' => $toko,
            'meta' => null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'alamat' => ['required', 'string', 'max:500'],
        ]);

        $user = $request->user();

        if ($user->toko()->exists()) {
            return response()->json([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Akun ini sudah memiliki toko.',
                    'details' => null,
                ],
            ], 409);
        }

        $toko = $user->toko()->create([
            'nama' => $data['nama'],
            'slug' => $this->buatSlug($data['nama']),
            'alamat' => $data['alamat'],
            'status' => 'aktif',
        ]);

        return response()->json([
            'data' => $toko,
            'meta' => null,
        ], 201);
    }

    public function update(Request $request, Toko $toko): JsonResponse
    {
        $this->pastikanPemilikAtauAdmin($request, $toko);

        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:100'],
            'alamat' => ['sometimes', 'required', 'string', 'max:500'],
            'status' => ['sometimes', 'required', 'in:aktif,nonaktif'],
        ]);

        if (isset($data['nama'])) {
            $data['slug'] = $this->buatSlug($data['nama'], $toko->id);
        }

        $toko->update($data);

        return response()->json([
            'data' => $toko->fresh(),
            'meta' => null,
        ]);
    }

    public function destroy(Request $request, Toko $toko)
    {
        $this->pastikanPemilikAtauAdmin($request, $toko);

        if ($toko->pesanan()->exists()) {
            return response()->json([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Toko yang memiliki riwayat pesanan tidak dapat dihapus. Ubah statusnya menjadi nonaktif.',
                    'details' => null,
                ],
            ], 409);
        }

        $toko->delete();

        return response()->noContent();
    }

    private function pastikanPemilikAtauAdmin(Request $request, Toko $toko): void
    {
        $user = $request->user();

        if (! $user->isAdmin() && $toko->user_id !== $user->id) {
            throw new AuthorizationException('Anda tidak memiliki akses ke toko ini.');
        }
    }

    private function buatSlug(string $nama, ?int $abaikanId = null): string
    {
        $dasar = Str::slug($nama);
        $slug = $dasar;
        $nomor = 2;

        while (
            Toko::where('slug', $slug)
                ->when($abaikanId, fn ($q) => $q->where('id', '!=', $abaikanId))
                ->exists()
        ) {
            $slug = $dasar.'-'.$nomor++;
        }

        return $slug;
    }
}