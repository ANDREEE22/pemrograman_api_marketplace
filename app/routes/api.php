<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\KeranjangController;
use App\Http\Controllers\Api\V1\PesananController;
use App\Http\Controllers\Api\V1\ProdukController;
use App\Http\Controllers\Api\V1\TokoController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login']);

    // Publik
    Route::get('toko', [TokoController::class, 'index']);
    Route::get('toko/{toko}', [TokoController::class, 'show']);
    Route::get('produk', [ProdukController::class, 'index']);
    Route::get('produk/{produk}', [ProdukController::class, 'show']);

    // Privat: harus login
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // Hanya penjual
        Route::middleware('role:penjual')->group(function () {
            Route::post('toko', [TokoController::class, 'store']);
            Route::post('produk', [ProdukController::class, 'store']);
        });

        // Penjual atau admin (pemilik dicek di controller)
        Route::middleware('role:penjual,admin')->group(function () {
            Route::match(['put', 'patch'], 'toko/{toko}', [TokoController::class, 'update']);
            Route::delete('toko/{toko}', [TokoController::class, 'destroy']);

            Route::match(['put', 'patch'], 'produk/{produk}', [ProdukController::class, 'update']);
            Route::delete('produk/{produk}', [ProdukController::class, 'destroy']);
        });

        // Hanya pembeli
        Route::middleware('role:pembeli')->group(function () {
            Route::get('keranjang', [KeranjangController::class, 'show']);
            Route::post('keranjang/item', [KeranjangController::class, 'tambahItem']);
            Route::patch('keranjang/item/{item}', [KeranjangController::class, 'ubahItem']);
            Route::delete('keranjang/item/{item}', [KeranjangController::class, 'hapusItem']);

            Route::post('pesanan', [PesananController::class, 'store']);
        });

        // Semua peran, data disaring di controller
        Route::get('pesanan', [PesananController::class, 'index']);
        Route::get('pesanan/{pesanan}', [PesananController::class, 'show']);
        Route::patch('pesanan/{pesanan}', [PesananController::class, 'update']);
    });

  

});