<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\ImpersonationLog;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confines an impersonation session to the member portal.
 *
 * WHY: impersonation logs the admin into the `web` guard but leaves the admin
 * guard session alive. Without this middleware the browser could keep using
 * `/admin/*` while the audit trail says a member is browsing. It also bounds
 * how long a session may stay open (TTL) and closes the session cleanly when
 * the admin is gone.
 */
final class BlockDuringImpersonation
{
    public const ADMIN_ID_KEY = 'impersonator_id';

    public const GUARD_KEY = 'impersonator_guard';

    public const STARTED_AT_KEY = 'impersonation_started_at';

    public const LOG_ID_KEY = 'impersonation_log_id';

    public const TTL_MINUTES = 30;

    /**
     * Admin routes still reachable mid-session — ending the session itself.
     *
     * @var list<string>
     */
    private const ALLOWED_ADMIN_ROUTES = [
        'admin.impersonate.stop',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $adminId = $request->session()->get(self::ADMIN_ID_KEY);

        if (! $adminId) {
            return $next($request);
        }

        if ($this->expired($request)) {
            return $this->endExpiredSession($request, (string) $adminId);
        }

        $routeName = $request->route()?->getName();

        if (
            str_starts_with((string) $routeName, 'admin.')
            && ! in_array($routeName, self::ALLOWED_ADMIN_ROUTES, true)
        ) {
            abort(403, 'End the impersonation session before returning to the admin area.');
        }

        return $next($request);
    }

    private function expired(Request $request): bool
    {
        $startedAt = $request->session()->get(self::STARTED_AT_KEY);

        if (! $startedAt) {
            return true;
        }

        return Carbon::parse($startedAt)
            ->addMinutes(self::TTL_MINUTES)
            ->isPast();
    }

    private function endExpiredSession(Request $request, string $adminId): RedirectResponse
    {
        $admin = User::find($adminId);
        $member = Auth::guard('web')->user();

        if ($admin && $member) {
            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'member.impersonation.expired',
                'subject_type' => User::class,
                'subject_id' => $member->id,
                'metadata' => app('audit.context', []),
                'occurred_at' => now(),
            ]);
        }

        $logId = $request->session()->get(self::LOG_ID_KEY);

        if ($logId) {
            ImpersonationLog::whereKey($logId)->update(['ended_at' => now()]);
        }

        Auth::guard('web')->logout();

        $request->session()->forget([
            self::ADMIN_ID_KEY,
            self::GUARD_KEY,
            self::STARTED_AT_KEY,
            self::LOG_ID_KEY,
        ]);
        $request->session()->regenerateToken();

        if (! $admin) {
            return redirect()->route('admin.login')
                ->with('error', 'Impersonation session expired. Please log in again.');
        }

        Auth::guard('admin')->login($admin);

        return redirect()->route('admin.dashboard')
            ->with('error', 'Impersonation session expired automatically.');
    }
}
