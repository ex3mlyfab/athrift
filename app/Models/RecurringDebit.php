<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $user_savings_account_id
 * @property string $amount
 * @property string $frequency
 * @property Carbon $next_run_date
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserSavingsAccount $userSavingsAccount
 */
class RecurringDebit extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $casts = [
        'next_run_date' => 'date',
    ];

    /**
     * @return BelongsTo<UserSavingsAccount, $this>
     */
    public function userSavingsAccount(): BelongsTo
    {
        return $this->belongsTo(UserSavingsAccount::class);
    }
}
