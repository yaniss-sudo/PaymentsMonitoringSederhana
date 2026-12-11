<?php

use App\Http\Controllers\GatewayController;
use Illuminate\Support\Facades\Route;

Route::post('/transactions', [GatewayController::class, 'createTransaction']);
