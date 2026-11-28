<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payment Provider
    |--------------------------------------------------------------------------
    |
    | The "manual" driver keeps the declare -> finance-confirm flow: members
    | declare a transfer and staff confirm it once the money lands. The
    | "paystack" driver verifies deposits through signed webhooks instead.
    |
    */

    'driver' => env('PAYMENTS_DRIVER', 'manual'),

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        'currency' => env('PAYSTACK_CURRENCY', 'NGN'),
    ],

];
