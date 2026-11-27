<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keranjang_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('keranjang_id')
                ->constrained('keranjang')
                ->cascadeOnDelete();
            $table->foreignId('produk_id')
                ->constrained('produk')
                ->cascadeOnDelete();
            $table->unsignedInteger('jumlah')->default(1);
            $table->timestamps();

            $table->unique(['keranjang_id', 'produk_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keranjang_item');
    }
};