<?php

use App\Http\Controllers\Tv\PairingController;
use App\Http\Controllers\Tv\TvApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/tv')->name('tv.api.')->group(function (): void {
    Route::post('/pair', [PairingController::class, 'store'])
        ->middleware('throttle:tv-pairing')
        ->name('pair');

    Route::middleware(['tv.device', 'throttle:tv-api'])->group(function (): void {
        Route::get('/bootstrap', [TvApiController::class, 'bootstrap'])->name('bootstrap');
        Route::get('/version', [TvApiController::class, 'version'])->name('version');
        Route::get('/snapshot', [TvApiController::class, 'snapshot'])->name('snapshot');
        Route::post('/heartbeat', [TvApiController::class, 'heartbeat'])->name('heartbeat');
        Route::post('/acknowledgements', [TvApiController::class, 'acknowledge'])->name('acknowledgements');
        Route::post('/unpair', [TvApiController::class, 'unpair'])->name('unpair');
    });
});
