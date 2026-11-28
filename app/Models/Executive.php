<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\ExecutiveFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon as SupportCarbon;

/**
 * An executive post held by a member for a fixed or open-ended term.
 *
 * @property string $id ULID
 * @property string $user_id
 * @property string $post
 * @property Carbon $term_start_date
 * @property Carbon|null $term_end_date
 * @property string $status 'active' | 'finished'
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class Executive extends Model
{
    /** @use HasFactory<ExecutiveFactory> */
    use HasFactory, HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FINISHED = 'finished';

    protected $fillable = [
        'user_id',
        'post',
        'term_start_date',
        'term_end_date',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'term_start_date' => 'date',
            'term_end_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Executives whose term covers the given date.
     *
     * @param  Builder<Executive>  $query
     * @return Builder<Executive>
     */
    public function scopeCurrent(Builder $query, ?SupportCarbon $on = null): Builder
    {
        $on = ($on ?? today())->toDateString();

        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->whereDate('term_start_date', '<=', $on)
            ->where(function (Builder $query) use ($on): void {
                $query->whereNull('term_end_date')
                    ->orWhereDate('term_end_date', '>=', $on);
            });
    }

    public function isCurrent(?SupportCarbon $on = null): bool
    {
        $on = $on ?? today();

        return $this->status === self::STATUS_ACTIVE
            && $this->term_start_date->lte($on)
            && ($this->term_end_date === null || $this->term_end_date->gte($on));
    }
}
