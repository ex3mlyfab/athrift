<?php

use App\Http\Controllers\Commerce\POSController;
use App\Http\Controllers\Commerce\StockLevelController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

require __DIR__.'/settings.php';

Route::middleware(['auth'])->group(function () {
    // POS
    Route::get('/commerce/pos', [POSController::class, 'index'])->name('pos.index');
    Route::post('/commerce/pos/checkout', [POSController::class, 'checkout'])->name('pos.checkout');

    // Stock Levels
    Route::get('/commerce/stock', [StockLevelController::class, 'index'])->name('stock.index');

    // Uploads removed to admin.php

});
