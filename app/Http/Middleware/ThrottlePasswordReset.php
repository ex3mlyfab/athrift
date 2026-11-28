<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify owns the password-reset routes and exposes no per-route middleware
 * hook, so apply throttling (and audit context) here by route name.
 */
final class ThrottlePasswordReset
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('password.email', 'password.update')) {
            return $next($request);
        }

        return app(ThrottleRequests::class)->handle(
            $request,
            fn (Request $request) => app(AuditRequest::class)->handle($request, $next),
            3,
            1,
        );
    }
}
