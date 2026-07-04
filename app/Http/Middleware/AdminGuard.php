<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * AdminGuard Middleware — enforces admin-only access to /admin/* routes.
 *
 * WHY a dedicated middleware vs. just using `auth:admin`:
 *   - `auth:admin` checks authentication but NOT user type.
 *   - A member who somehow authenticates on the admin guard would be allowed through.
 *   - This middleware adds the second check: the authenticated user MUST have type='admin'
 *     and status='active'.
 *
 * This is the PRIMARY security boundary for the Admin Control Center.
 */
final class AdminGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('admin')->user();

        if ($user === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('admin.login')
                ->with('error', 'Please log in to access the Admin Control Center.');
        }

        if (! $user->isAdmin()) {
            Auth::guard('admin')->logout();

            return redirect()->route('admin.login')
                ->with('error', 'Access denied. Admin accounts only.');
        }

        if (! $user->isActive()) {
            Auth::guard('admin')->logout();

            return redirect()->route('admin.login')
                ->with('error', 'Your admin account has been suspended. Contact the Super Admin.');
        }

        return $next($request);
    }
}
