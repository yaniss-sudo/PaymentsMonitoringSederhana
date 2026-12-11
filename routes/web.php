<?php

use App\Http\Controllers\GatewayController;
use Illuminate\Support\Facades\Route;

// Halaman utama daftar semua transaksi masuk di Simulator Payment Gateway
Route::get('/', [GatewayController::class, 'index']);

// Halaman bayar QRIS untuk pelanggan / demo
Route::get('/pay/{trxId}', [GatewayController::class, 'showSimulator']);

// Aksi konfirmasi bayar -> tembak webhook ke Toko (Port 8080)
Route::post('/pay/{trxId}/confirm', [GatewayController::class, 'simulatePay']);
