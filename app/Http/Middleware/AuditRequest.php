<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * AuditRequest Middleware — stamps each admin request with a unique request ID
 * and makes it available to the audit service for correlation.
 *
 * This middleware DOES NOT log every request — that would generate noise.
 * It generates a request correlation ID that domain event listeners pick up
 * via the AuditContext singleton when recording activity_log entries.
 *
 * Runs only on the admin guard routes.
 */
final class AuditRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        // Generate a request correlation ID — ties all audit events in this request together.
        $requestId = (string) Str::ulid();
        $request->headers->set('X-Request-Id', $requestId);

        // Make audit context available to all listeners during this request.
        app()->instance('audit.context', [
            'request_id' => $requestId,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
        ]);

        return $next($request);
    }
}
