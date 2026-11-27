<?php

namespace Database\Seeders;

use App\Models\Kategori;
use Illuminate\Database\Seeder;

class KategoriSeeder extends Seeder
{
    public function run(): void
    {
        $daftar = [
            'Makanan' => 'makanan',
            'Minuman' => 'minuman',
            'Kerajinan' => 'kerajinan',
        ];

        foreach ($daftar as $nama => $slug) {
            Kategori::updateOrCreate(['slug' => $slug], ['nama' => $nama]);
        }
    }
}