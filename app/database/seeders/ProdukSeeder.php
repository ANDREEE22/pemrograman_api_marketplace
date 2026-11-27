<?php

namespace Database\Seeders;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\Toko;
use Illuminate\Database\Seeder;

class ProdukSeeder extends Seeder
{
    public function run(): void
    {
        $toko = Toko::where('slug', 'toko-sumber-rasa')->firstOrFail();

        $daftar = [
            [
                'nama' => 'Keripik Singkong Pedas',
                'slug' => 'keripik-singkong-pedas',
                'harga' => 15000,
                'stok' => 20,
                'kategori' => ['makanan'],
            ],
            [
                'nama' => 'Sirup Jahe Merah',
                'slug' => 'sirup-jahe-merah',
                'harga' => 25000,
                'stok' => 1,   // sengaja 1 untuk uji stok terakhir
                'kategori' => ['minuman'],
            ],
        ];

        foreach ($daftar as $data) {
            $produk = Produk::updateOrCreate(
                ['toko_id' => $toko->id, 'slug' => $data['slug']],
                [
                    'nama' => $data['nama'],
                    'harga' => $data['harga'],
                    'stok' => $data['stok'],
                    'status' => 'aktif',
                ]
            );

            $idKategori = Kategori::whereIn('slug', $data['kategori'])->pluck('id');
            $produk->kategori()->sync($idKategori);
        }
    }
}