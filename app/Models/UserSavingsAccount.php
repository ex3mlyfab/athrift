<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $user_id
 * @property string $savings_plan_id
 * @property string $balance
 * @property string $status
 * @property string|null $target_amount
 * @property Carbon|null $maturity_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read SavingsPlan $savingsPlan
 * @property-read Collection<int, RecurringDebit> $recurringDebits
 * @property-read Collection<int, SavingsContribution> $contributions
 */
class UserSavingsAccount extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $casts = [
        'maturity_date' => 'date',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<SavingsPlan, $this>
     */
    public function savingsPlan(): BelongsTo
    {
        return $this->belongsTo(SavingsPlan::class);
    }

    /**
     * @return HasMany<RecurringDebit, $this>
     */
    public function recurringDebits(): HasMany
    {
        return $this->hasMany(RecurringDebit::class);
    }

    /**
     * @return HasMany<SavingsContribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(SavingsContribution::class);
    }
}
