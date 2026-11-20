<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

it('adds baseline hardening headers to web responses', function () {
    $this->get(route('portal.login'))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

it('adds HSTS and a CSP for production HTTPS requests', function () {
    app()->detectEnvironment(fn (): string => 'production');

    $response = (new SecurityHeaders)->handle(
        Request::create('https://athrift.example/portal/login'),
        fn (): Response => new Response('ok'),
    );

    expect($response->headers->get('Strict-Transport-Security'))
        ->toBe('max-age=31536000; includeSubDomains')
        ->and($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'self'")
        ->toContain("img-src 'self' data: blob:");
});

it('does not emit a CSP outside production so Vite HMR keeps working', function () {
    $response = (new SecurityHeaders)->handle(
        Request::create('http://localhost/portal/login'),
        fn (): Response => new Response('ok'),
    );

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse();
});
