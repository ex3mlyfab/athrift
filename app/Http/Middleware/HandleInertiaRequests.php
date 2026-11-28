<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'type' => $request->user()->type,
                    'roles' => $request->user()->roles->pluck('name'),
                    'permissions' => $request->user()->roles->flatMap->permissions->pluck('name')->unique()->values(),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'impersonating' => $this->impersonating($request),
            'unread_notifications' => $request->user()?->unreadNotifications()->count() ?? 0,
            'vapid_public_key' => config('webpush.vapid.public_key'),
        ];
    }

    /**
     * Session context for the portal impersonation banner, or null.
     *
     * @return array{admin_name: string, admin_email: string|null, started_at: string|null, expires_at: string|null, stop_url: string}|null
     */
    private function impersonating(Request $request): ?array
    {
        $adminId = $request->session()->get(BlockDuringImpersonation::ADMIN_ID_KEY);

        if (! $adminId) {
            return null;
        }

        $admin = is_string($adminId) || is_int($adminId) ? User::find($adminId) : null;
        $startedAt = $request->session()->get(BlockDuringImpersonation::STARTED_AT_KEY);

        return [
            'admin_name' => $admin->name ?? 'Administrator',
            'admin_email' => $admin?->email,
            'started_at' => $startedAt,
            'expires_at' => $startedAt
                ? Carbon::parse($startedAt)->addMinutes(BlockDuringImpersonation::TTL_MINUTES)->toIso8601String()
                : null,
            'stop_url' => route('portal.impersonation.stop', absolute: false),
        ];
    }
}
