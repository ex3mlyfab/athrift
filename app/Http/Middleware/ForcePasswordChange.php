<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirects accounts flagged with `requires_password_change` to the change
 * screen for their active guard until they pick a new password.
 */
class ForcePasswordChange
{
    /**
     * Routes reachable while a password change is outstanding.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTES = [
        'portal.password.change',
        'portal.password.change.store',
        'portal.logout',
        'admin.password.change',
        'admin.password.change.store',
        'admin.logout',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Impersonation sessions belong to the admin, not the member being viewed.
        if ($request->session()->has('impersonator_id')) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        $guard = str_starts_with((string) $routeName, 'admin.') ? 'admin' : 'web';

        $user = Auth::guard($guard)->user();

        if (! $user?->requires_password_change) {
            return $next($request);
        }

        if (in_array($routeName, self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        return redirect()->route($guard === 'admin' ? 'admin.password.change' : 'portal.password.change');
    }
}
