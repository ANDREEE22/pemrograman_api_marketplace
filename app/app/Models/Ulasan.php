<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ulasan extends Model
{
    protected $table = 'ulasan';

    protected $fillable = ['pesanan_item_id', 'user_id', 'produk_id', 'rating', 'komentar'];

    public function pesananItem()
    {
        return $this->belongsTo(PesananItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class);
    }
}