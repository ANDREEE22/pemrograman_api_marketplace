<?php

namespace Database\Seeders;

use App\Models\Toko;
use App\Models\User;
use Illuminate\Database\Seeder;

class TokoSeeder extends Seeder
{
    public function run(): void
    {
        $penjual = User::where('email', 'penjual@test.com')->firstOrFail();

        Toko::updateOrCreate(
            ['user_id' => $penjual->id],
            [
                'nama' => 'Toko Sumber Rasa',
                'slug' => 'toko-sumber-rasa',
                'alamat' => 'Cikarang, Jawa Barat',
                'status' => 'aktif',
            ]
        );
    }
}