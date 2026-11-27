<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produk_kategori', function (Blueprint $table) {
            $table->foreignId('produk_id')
                ->constrained('produk')
                ->cascadeOnDelete();
            $table->foreignId('kategori_id')
                ->constrained('kategori')
                ->cascadeOnDelete();

            $table->primary(['produk_id', 'kategori_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produk_kategori');
    }
};