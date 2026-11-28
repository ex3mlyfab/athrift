<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\AdminLoginRequest;
use App\Services\LoginAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin Login Controller.
 *
 * Handles authentication for the Admin Control Center.
 * Uses the 'admin' guard exclusively — completely isolated from the member portal.
 *
 * WHY separate controller (not Fortify): Fortify registers routes for the default
 * web guard. Using it for admin auth would bleed guards together. A dedicated
 * controller gives us full control over the admin auth flow, redirect targets,
 * and session management.
 */
final class AdminLoginController extends Controller
{
    /**
     * Show the admin login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('admin/auth/login', [
            'canResetPassword' => false, // Phase 2
        ]);
    }

    /**
     * Attempt to authenticate the admin.
     */
    public function store(AdminLoginRequest $request, LoginAuditLogger $audit): RedirectResponse
    {
        $credentials = $request->only('email', 'password');
        $remember = $request->boolean('remember');

        if (! Auth::guard('admin')->attempt($credentials, $remember)) {
            $audit->failed($request, 'admin', (string) $credentials['email']);

            return back()->withErrors([
                'email' => 'These credentials do not match our records.',
            ])->onlyInput('email');
        }

        $user = Auth::guard('admin')->user();

        // Double-check: even if credentials matched, enforce admin type + active status.
        if (! $user?->isAdmin() || ! $user->isActive()) {
            Auth::guard('admin')->logout();

            $audit->failed($request, 'admin', (string) $credentials['email'], 'not_an_active_admin');

            return back()->withErrors([
                'email' => 'Access denied. Admin accounts only.',
            ])->onlyInput('email');
        }

        // Update last login tracking.
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }
}
