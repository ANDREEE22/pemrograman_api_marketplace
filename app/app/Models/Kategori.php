<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kategori extends Model
{
    protected $table = 'kategori';

    protected $fillable = ['nama', 'slug'];

    public function produk()
    {
        return $this->belongsToMany(Produk::class, 'produk_kategori');
    }
}