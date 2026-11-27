<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $akun = [
            ['name' => 'Pembeli Uji',  'email' => 'pembeli@test.com',  'role' => 'pembeli'],
            ['name' => 'Penjual Uji',  'email' => 'penjual@test.com',  'role' => 'penjual'],
            ['name' => 'Admin Uji',    'email' => 'admin@test.com',    'role' => 'admin'],
            ['name' => 'Pembeli Uji 2', 'email' => 'pembeli2@test.com', 'role' => 'pembeli'],
        ];

        foreach ($akun as $data) {
            User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'role' => $data['role'],
                    'password' => Hash::make('password'),
                ]
            );
        }
    }
}