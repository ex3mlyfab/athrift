<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Seed Administrator
    |--------------------------------------------------------------------------
    |
    | Credentials used by the RBAC and production seeders to bootstrap the
    | first administrator. Read through config so `config:cache` deployments
    | keep working; the password must be strong when seeding production.
    |
    */

    'admin' => [
        'email' => env('SEED_ADMIN_EMAIL', env('SUPER_ADMIN_EMAIL')),
        'password' => env('SEED_ADMIN_PASSWORD', env('SUPER_ADMIN_PASSWORD')),
    ],

];
