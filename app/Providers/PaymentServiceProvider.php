<?php

declare(strict_types=1);

namespace App\Providers;

use App\Payments\Contracts\PaymentGateway;
use App\Payments\ManualGateway;
use App\Payments\PaystackGateway;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function (Application $app): PaymentGateway {
            return match ((string) config('payments.driver', 'manual')) {
                'paystack' => new PaystackGateway,
                default => new ManualGateway,
            };
        });
    }
}
