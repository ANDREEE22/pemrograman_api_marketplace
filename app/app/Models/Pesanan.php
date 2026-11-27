<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pesanan extends Model
{
    protected $table = 'pesanan';

    protected $fillable = [
        'nomor_pesanan', 'user_id', 'toko_id', 'status',
        'total_harga', 'alamat_pengiriman', 'no_resi',
    ];

    public function pembeli()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function toko()
    {
        return $this->belongsTo(Toko::class);
    }

    public function item()
    {
        return $this->hasMany(PesananItem::class);
    }
}