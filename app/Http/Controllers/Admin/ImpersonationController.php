<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\BlockDuringImpersonation;
use App\Models\ActivityLog;
use App\Models\ImpersonationLog;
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
 *   3. The admin must re-enter their password and state a reason first.
 *   4. Every start/end is logged to impersonation_logs AND activity_logs.
 *   5. BlockDuringImpersonation confines the session to the portal and
 *      expires it after a fixed TTL.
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

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'password' => ['required', 'current_password:admin'],
        ]);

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

        $log = ImpersonationLog::create([
            'admin_id' => $admin->id,
            'impersonated_user_id' => $user->id,
            'started_at' => now(),
            'reason' => $validated['reason'],
        ]);

        // Store the admin's identity in the session before switching.
        $request->session()->put(BlockDuringImpersonation::ADMIN_ID_KEY, $admin->id);
        $request->session()->put(BlockDuringImpersonation::GUARD_KEY, 'admin');
        $request->session()->put(BlockDuringImpersonation::STARTED_AT_KEY, now()->toIso8601String());
        $request->session()->put(BlockDuringImpersonation::LOG_ID_KEY, $log->id);

        ActivityLog::create([
            'actor_id' => $admin->id,
            'actor_type' => 'admin',
            'action' => 'member.impersonation.started',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'new_values' => [
                'impersonated_user' => $user->email,
                'reason' => $validated['reason'],
            ],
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
     * Stop impersonating and return to the admin session.
     */
    public function stop(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->get(BlockDuringImpersonation::ADMIN_ID_KEY);

        if (! $impersonatorId) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'No impersonation session is active.');
        }

        return $this->endSession($request, (string) $impersonatorId);
    }

    /**
     * Stop impersonating from the portal — the member-facing exit.
     */
    public function stopFromPortal(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->get(BlockDuringImpersonation::ADMIN_ID_KEY);

        if (! $impersonatorId) {
            abort(403, 'No impersonation session is active.');
        }

        return $this->endSession($request, (string) $impersonatorId);
    }

    private function endSession(Request $request, string $impersonatorId): RedirectResponse
    {
        $impersonatedUser = Auth::guard('web')->user();
        $admin = User::find($impersonatorId);

        if ($admin && $impersonatedUser) {
            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'member.impersonation.ended',
                'subject_type' => User::class,
                'subject_id' => $impersonatedUser->id,
                'new_values' => ['ended_by' => $request->routeIs('portal.*') ? 'member-exit' : 'admin'],
                'metadata' => app('audit.context', []),
                'occurred_at' => now(),
            ]);
        }

        $logId = $request->session()->pull(BlockDuringImpersonation::LOG_ID_KEY);

        if ($logId) {
            ImpersonationLog::whereKey($logId)->update(['ended_at' => now()]);
        }

        $request->session()->forget([
            BlockDuringImpersonation::ADMIN_ID_KEY,
            BlockDuringImpersonation::GUARD_KEY,
            BlockDuringImpersonation::STARTED_AT_KEY,
        ]);

        // Log the member back out.
        Auth::guard('web')->logout();

        // Restore the admin's session.
        if ($admin) {
            Auth::guard('admin')->login($admin);
        }

        if (! $admin) {
            return redirect()->route('admin.login')
                ->with('error', 'Impersonation session ended. Please log in again.');
        }

        return redirect()->route('admin.dashboard')
            ->with('success', 'Impersonation session ended.');
    }
}
