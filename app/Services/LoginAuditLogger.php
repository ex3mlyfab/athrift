<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Records failed authentication attempts in the immutable audit trail.
 *
 * Only the attempted email and request context are stored — never the password.
 */
final class LoginAuditLogger
{
    public function failed(Request $request, string $guard, string $email, ?string $reason = null): void
    {
        ActivityLog::create([
            'actor_id' => null,
            'actor_type' => 'system',
            'action' => 'auth.login.failed',
            'subject_type' => null,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => null,
            'metadata' => array_merge(app('audit.context', []), [
                'guard' => $guard,
                'email' => Str::lower($email),
                'ip' => $request->ip(),
                'reason' => $reason,
            ]),
            'occurred_at' => now(),
        ]);
    }
}
