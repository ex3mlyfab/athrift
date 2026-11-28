<?php

declare(strict_types=1);

use App\Http\Middleware\AdminGuard;
use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\BlockDuringImpersonation;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MemberActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottlePasswordReset;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));

            Route::middleware('web')
                ->group(base_path('routes/portal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin*')) {
                return route('admin.login');
            }

            return route('portal.login');
        });

        $middleware->redirectUsersTo(function (Request $request) {
            if ($request->is('admin*')) {
                return route('admin.dashboard');
            }

            return route('portal.dashboard'); // or wherever portal home is
        });

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Provider webhooks authenticate by signature, not by session token.
        $middleware->validateCsrfTokens(except: [
            'webhooks/payments/*',
        ]);

        // Config is not yet bound when this callback runs, so read the env directly.
        $trustedProxies = env('TRUSTED_PROXIES');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(at: array_map('trim', explode(',', $trustedProxies)));
        }

        $middleware->web(append: [
            SecurityHeaders::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ForcePasswordChange::class,
            BlockDuringImpersonation::class,
            ThrottlePasswordReset::class,
        ]);

        /*
         * Named middleware aliases — use as ->middleware('admin.guard') etc.
         */
        $middleware->alias([
            'admin.guard' => AdminGuard::class,
            'member.active' => MemberActive::class,
            'permission' => CheckPermission::class,
            'audit' => AuditRequest::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
