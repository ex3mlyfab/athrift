<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * CheckPermission Middleware — granular RBAC enforcement.
 *
 * Usage in routes:
 *   Route::get('/members', ...)->middleware('permission:members.view');
 *   Route::post('/loans/approve', ...)->middleware('permission:loans.approve');
 *
 * WHY middleware vs. Policy for route-level checks:
 *   - Middleware is more expressive in route definitions and works well for
 *     simple permission checks that don't depend on the specific model instance.
 *   - Laravel Policies are used for model-level authorization (e.g., "can this
 *     admin edit THIS specific member?"). Both are used in concert.
 */
final class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = Auth::guard('admin')->user() ?? Auth::user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasPermission($permission)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'You do not have permission to perform this action.',
                    'required_permission' => $permission,
                ], 403);
            }

            abort(403, "Permission required: [{$permission}]");
        }

        return $next($request);
    }
}
