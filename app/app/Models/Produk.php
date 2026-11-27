<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Produk extends Model
{
    use SoftDeletes;

    protected $table = 'produk';

    protected $fillable = [
        'toko_id', 'nama', 'slug', 'deskripsi', 'harga', 'stok', 'version', 'status',
    ];

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'stok' => 'integer',
            'version' => 'integer',
        ];
    }

    public function toko()
    {
        return $this->belongsTo(Toko::class);
    }

    public function kategori()
    {
        return $this->belongsToMany(Kategori::class, 'produk_kategori');
    }

    public function ulasan()
    {
        return $this->hasMany(Ulasan::class);
    }

    public function scopeTersedia(Builder $query): Builder
    {
        return $query->where('status', 'aktif')
            ->whereHas('toko', fn (Builder $q) => $q->where('status', 'aktif'));
    }
}