<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

Route::post('/webhooks/payments/paystack', [PaymentWebhookController::class, 'paystack'])
    ->middleware('throttle:120,1')
    ->name('webhooks.payments.paystack');

require __DIR__.'/settings.php';
