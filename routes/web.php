<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

require __DIR__.'/settings.php';

Route::middleware(['auth'])->group(function () {
    // POS
    Route::get('/commerce/pos', [\App\Http\Controllers\Commerce\POSController::class, 'index'])->name('pos.index');
    Route::post('/commerce/pos/checkout', [\App\Http\Controllers\Commerce\POSController::class, 'checkout'])->name('pos.checkout');

    // Stock Levels
    Route::get('/commerce/stock', [\App\Http\Controllers\Commerce\StockLevelController::class, 'index'])->name('stock.index');

});
