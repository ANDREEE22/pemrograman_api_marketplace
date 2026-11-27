<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stok_mutasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produk_id')
                ->constrained('produk')
                ->restrictOnDelete();
            $table->foreignId('pesanan_id')
                ->nullable()
                ->constrained('pesanan')
                ->nullOnDelete();
            $table->integer('perubahan');                       // negatif untuk pengurangan
            $table->enum('alasan', ['checkout', 'pembatalan', 'penyesuaian']);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['produk_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stok_mutasi');
    }
};