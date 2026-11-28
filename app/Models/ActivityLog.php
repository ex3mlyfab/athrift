<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ActivityLog — the immutable audit trail entry.
 *
 * WHY no updated_at: Audit entries are APPEND-ONLY. Once written, they must
 * never be modified or deleted. This is enforced via:
 *   1. No $fillable update fields (only create).
 *   2. Overriding save() to throw on updates.
 *   3. No SoftDeletes (we never "delete" an audit entry — that's a compliance risk).
 *
 * @property string $id ULID
 * @property string|null $actor_id ULID of the user who acted (null = system)
 * @property string $actor_type 'admin' | 'member' | 'system'
 * @property string $action Dot-notation: 'member.created', 'loan.approved'
 * @property string|null $subject_type Morph class name
 * @property string|null $subject_id ULID of the affected entity
 * @property array<string, mixed>|null $old_values State before change
 * @property array<string, mixed>|null $new_values State after change
 * @property array<string, mixed>|null $metadata {ip, user_agent, request_id, url}
 * @property Carbon $occurred_at Business timestamp
 */
class ActivityLog extends Model
{
    use HasUlids;

    /** Disable Eloquent's automatic timestamp management — we control occurred_at. */
    public $timestamps = false;

    protected $fillable = [
        'actor_id',
        'actor_type',
        'action',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'metadata',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * Prevent any updates to audit logs. Audit integrity is paramount.
     *
     * @throws \RuntimeException
     */
    public function save(array $options = []): bool
    {
        if (! $this->exists) {
            return parent::save($options);
        }

        throw new \RuntimeException(
            'ActivityLog records are immutable and cannot be updated. This is a compliance requirement.'
        );
    }

    /**
     * Prevent deletion of audit logs.
     *
     * @throws \RuntimeException
     */
    public function delete(): ?bool
    {
        throw new \RuntimeException(
            'ActivityLog records cannot be deleted. This is a compliance requirement.'
        );
    }

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    /**
     * @param  Builder<ActivityLog>  $query
     * @return Builder<ActivityLog>
     */
    public function scopeForActor(Builder $query, string $actorId): Builder
    {
        return $query->where('actor_id', $actorId);
    }

    /**
     * @param  Builder<ActivityLog>  $query
     * @return Builder<ActivityLog>
     */
    public function scopeForModule(Builder $query, string $module): Builder
    {
        return $query->where('action', 'like', "{$module}.%");
    }

    /**
     * @param  Builder<ActivityLog>  $query
     * @return Builder<ActivityLog>
     */
    public function scopeForSubject(Builder $query, string $type, string $id): Builder
    {
        return $query->where('subject_type', $type)->where('subject_id', $id);
    }
}
