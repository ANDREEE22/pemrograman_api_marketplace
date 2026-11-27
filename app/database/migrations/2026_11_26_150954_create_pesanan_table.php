<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesanan', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_pesanan')->unique();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();          // pembeli
            $table->foreignId('toko_id')
                ->constrained('toko')
                ->restrictOnDelete();          // penjual
            $table->enum('status', [
                'menunggu', 'diproses', 'dikirim', 'selesai', 'dibatalkan',
            ])->default('menunggu');
            $table->unsignedBigInteger('total_harga');
            $table->text('alamat_pengiriman');
            $table->string('no_resi')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['toko_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pesanan');
    }
};