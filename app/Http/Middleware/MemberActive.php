<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * MemberActive Middleware — ensures the authenticated member can access the portal.
 *
 * Checks that the authenticated user:
 *   1. Exists and is authenticated on the web guard.
 *   2. Has type = 'member' (admins use the admin guard, not the portal).
 *   3. Has status = 'active' (suspended/inactive members cannot use the portal).
 */
final class MemberActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('portal.login')
                ->with('error', 'Please log in to access your account.');
        }

        if (! $user->isMember()) {
            Auth::logout();

            return redirect()->route('portal.login')
                ->with('error', 'Invalid account type for this portal.');
        }

        if ($user->isExited()) {
            Auth::logout();

            return redirect()->route('portal.login')
                ->with('error', 'Your membership has ended. Please contact the cooperative for assistance.');
        }

        if ($user->isSuspended()) {
            Auth::logout();

            return redirect()->route('portal.login')
                ->with('error', 'Your account has been suspended. Please contact the administrator.');
        }

        if (! $user->isActive()) {
            return redirect()->route('portal.pending')
                ->with('info', 'Your account is pending activation by the administrator.');
        }

        return $next($request);
    }
}
