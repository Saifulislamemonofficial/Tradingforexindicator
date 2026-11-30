<?php

use App\Http\Controllers\Api\BridgeSyncController;
use App\Http\Controllers\Api\MarketDataController;
use App\Http\Middleware\AuthenticateBridgeToken;
use Illuminate\Support\Facades\Route;

/*
| Read-only MT5 bridge API. Every request is authenticated by the
| per-account bridge token and rate limited per account.
*/
Route::prefix('v1/sync')
    ->middleware(['throttle:mt5-bridge-ip', AuthenticateBridgeToken::class, 'throttle:mt5-bridge'])
    ->group(function () {
        Route::get('status', [BridgeSyncController::class, 'status'])->name('api.sync.status');
        Route::post('/', [BridgeSyncController::class, 'push'])->name('api.sync.push');
        Route::post('error', [BridgeSyncController::class, 'error'])->name('api.sync.error');
    });

/*
| Closed OHLC candles for market analysis, sent by the same read-only bridge
| (same token and limits). Data in only.
*/
Route::prefix('v1/market')
    ->middleware(['throttle:mt5-bridge-ip', AuthenticateBridgeToken::class, 'throttle:mt5-bridge'])
    ->group(function () {
        Route::post('candles', [MarketDataController::class, 'push'])->name('api.market.candles');
    });
