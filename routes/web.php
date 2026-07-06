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

    // Uploads
    Route::prefix('uploads')->name('uploads.')->group(function () {
        Route::get('tsca', [\App\Http\Controllers\Uploads\TscaUploadController::class, 'index'])->name('tsca.index');
        Route::post('tsca', [\App\Http\Controllers\Uploads\TscaUploadController::class, 'store'])->name('tsca.store');
        Route::get('tsca/template', [\App\Http\Controllers\Uploads\TscaUploadController::class, 'downloadTemplate'])->name('tsca.template');
        Route::get('tsca/{tscaUpload}', [\App\Http\Controllers\Uploads\TscaUploadController::class, 'show'])->name('tsca.show');
        Route::post('tsca/{tscaUpload}/approve', [\App\Http\Controllers\Uploads\TscaUploadController::class, 'approve'])->name('tsca.approve');
    });

});
