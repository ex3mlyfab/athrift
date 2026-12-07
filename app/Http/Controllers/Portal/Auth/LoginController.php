<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal\Auth;

use App\Http\Controllers\Controller;
use App\Services\LoginAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Member Portal Login Controller.
 *
 * Uses the default 'web' guard (member portal).
 * Only members with status = 'active' are admitted — enforced by MemberActive middleware.
 */
final class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('portal/auth/login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request, LoginAuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            $audit->failed($request, 'web', $credentials['email']);

            return back()->withErrors([
                'email' => 'These credentials do not match our records.',
            ])->onlyInput('email');
        }

        $user = Auth::user();

        if ($user?->isAdmin()) {
            Auth::logout();

            $audit->failed($request, 'web', $credentials['email'], 'admin_account_on_portal');

            return back()->withErrors([
                'email' => 'Please use the Admin login page.',
            ])->onlyInput('email');
        }

        if ($user?->isMember() && $user->isSuspended()) {
            Auth::logout();

            $audit->failed($request, 'web', $credentials['email'], 'member_account_suspended');

            return back()->withErrors([
                'email' => 'Your account has been suspended. Please contact the cooperative for assistance.',
            ])->onlyInput('email');
        }

        if ($user?->isExited()) {
            Auth::logout();

            $audit->failed($request, 'web', $credentials['email'], 'membership_exited');

            return back()->withErrors([
                'email' => 'Your membership has ended. Please contact the cooperative for assistance.',
            ])->onlyInput('email');
        }

        // Update last login tracking.
        $user?->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        $request->session()->regenerate();

        return redirect()->intended(route('portal.dashboard'));
    }
}
