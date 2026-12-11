<?php

use App\Http\Controllers\GatewayController;
use Illuminate\Support\Facades\Route;

Route::post('/transactions', [GatewayController::class, 'createTransaction']);
Route::post('/transactions/{trxId}/submit-proof', [GatewayController::class, 'submitProof']);
Route::post('/transactions/{trxId}/confirm', [GatewayController::class, 'apiConfirmPay']);
