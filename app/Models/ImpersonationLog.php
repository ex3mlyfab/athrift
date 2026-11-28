<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ImpersonationLog — the support-session ledger for admin impersonation.
 *
 * One row per session; `ended_at` is stamped when the admin returns or the
 * session expires, so support activity can be reconciled afterwards.
 *
 * @property string $id ULID
 * @property string $admin_id ULID of the impersonating admin
 * @property string $impersonated_user_id ULID of the member being viewed
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $reason Why the admin needed member access
 */
final class ImpersonationLog extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'admin_id',
        'impersonated_user_id',
        'started_at',
        'ended_at',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function impersonatedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonated_user_id');
    }
}
