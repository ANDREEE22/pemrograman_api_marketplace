<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('toko_id')
                ->constrained('toko')
                ->cascadeOnDelete();
            $table->string('nama');
            $table->string('slug');
            $table->text('deskripsi')->nullable();
            $table->unsignedBigInteger('harga');          // rupiah, integer
            $table->unsignedInteger('stok')->default(0);
            $table->unsignedInteger('version')->default(1); // optimistic lock
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['toko_id', 'slug']);
            $table->index(['toko_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'])) {
            DB::statement('ALTER TABLE produk ADD CONSTRAINT produk_stok_nonnegatif CHECK (stok >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('produk');
    }
};