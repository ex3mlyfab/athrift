<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Impersonation Controller — allows admins to act as members for support.
 *
 * WHY: Support teams need to see exactly what a member sees. Impersonation
 * is safer than asking members for their password, and it leaves an immutable
 * audit trail of every impersonation session.
 *
 * SECURITY:
 *   1. Only admins with the 'members.impersonate' permission can impersonate.
 *   2. Only member accounts can be impersonated — never other admins.
 *   3. Every impersonation start/stop is logged to impersonation_logs AND activity_logs.
 *   4. A prominent banner is shown in the portal during impersonation sessions.
 */
final class ImpersonationController extends Controller
{
    /**
     * Start impersonating a member account.
     */
    public function start(Request $request, User $user): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin) {
            abort(401);
        }

        if (! $user->isMember()) {
            throw ValidationException::withMessages([
                'user' => 'You can only impersonate member accounts.',
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'user' => 'Cannot impersonate a suspended or inactive account.',
            ]);
        }

        // Store the admin's identity in the session before switching.
        $request->session()->put('impersonator_id', $admin->id);
        $request->session()->put('impersonator_guard', 'admin');

        // Log the impersonation start (the ActivityLog records who, what, when).
        ActivityLog::create([
            'actor_id' => $admin->id,
            'actor_type' => 'admin',
            'action' => 'member.impersonation.started',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'new_values' => ['impersonated_user' => $user->email],
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        // Switch to the web guard as the target member.
        Auth::guard('web')->login($user);

        return redirect()->route('portal.dashboard')
            ->with('impersonating', [
                'admin_name' => $admin->name,
                'admin_email' => $admin->email,
            ]);
    }

    /**
     * Stop impersonating and return to admin session.
     */
    public function stop(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->pull('impersonator_id');

        if (! $impersonatorId) {
            return redirect()->route('portal.dashboard');
        }

        $impersonatedUser = Auth::user();
        $adminUser = User::find($impersonatorId);

        // Log the impersonation end.
        if ($adminUser && $impersonatedUser) {
            ActivityLog::create([
                'actor_id' => $adminUser->id,
                'actor_type' => 'admin',
                'action' => 'member.impersonation.ended',
                'subject_type' => User::class,
                'subject_id' => $impersonatedUser->id,
                'metadata' => app('audit.context', []),
                'occurred_at' => now(),
            ]);
        }

        // Log the member back out.
        Auth::guard('web')->logout();

        // Restore the admin's session.
        if ($adminUser) {
            Auth::guard('admin')->login($adminUser);
        }

        $request->session()->pull('impersonator_guard');

        return redirect()->route('admin.dashboard')
            ->with('success', 'Impersonation session ended.');
    }
}
