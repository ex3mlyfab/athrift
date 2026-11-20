<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Forces a password change for freshly created or imported accounts.
 *
 * WHY shared: members and admins both receive temporary credentials, but they
 * authenticate on different guards and must return to different dashboards.
 * The active guard is inferred from the route namespace.
 */
final class ForcePasswordChangeController extends Controller
{
    public function create(Request $request): Response
    {
        $guard = $this->guard($request);

        return Inertia::render('auth/force-password-change', [
            'updateUrl' => $guard === 'admin'
                ? route('admin.password.change.store', absolute: false)
                : route('portal.password.change.store', absolute: false),
            'logoutUrl' => $guard === 'admin'
                ? route('admin.logout', absolute: false)
                : route('portal.logout', absolute: false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $guard = $this->guard($request);

        /** @var User $user */
        $user = Auth::guard($guard)->user();

        $user->update([
            'password' => $validated['password'],
            'requires_password_change' => false,
        ]);

        return redirect()
            ->route($guard === 'admin' ? 'admin.dashboard' : 'portal.dashboard')
            ->with('success', 'Password updated successfully. Welcome!');
    }

    private function guard(Request $request): string
    {
        return $request->routeIs('admin.*') ? 'admin' : 'web';
    }
}
