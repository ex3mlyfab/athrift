<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && $user->requires_password_change) {
            $allowedRoutes = ['password.change', 'password.change.store', 'portal.logout', 'admin.logout'];
            
            if (! in_array($request->route()->getName(), $allowedRoutes)) {
                return redirect()->route('password.change');
            }
        }

        return $next($request);
    }
}
