<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $user_savings_account_id
 * @property string $amount
 * @property string $type
 * @property string|null $channel
 * @property string $status
 * @property string|null $reference
 * @property string|null $external_reference
 * @property Carbon|null $declared_at
 * @property Carbon|null $confirmed_at
 * @property string|null $confirmed_by_id
 * @property string|null $failure_reason
 * @property string|null $idempotency_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserSavingsAccount $userSavingsAccount
 * @property-read User|null $confirmer
 */
class SavingsContribution extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'declared_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<UserSavingsAccount, $this>
     */
    public function userSavingsAccount(): BelongsTo
    {
        return $this->belongsTo(UserSavingsAccount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }

    /**
     * @return HasOne<PaymentTransaction, $this>
     */
    public function paymentTransaction(): HasOne
    {
        return $this->hasOne(PaymentTransaction::class, 'savings_contribution_id')->latestOfMany();
    }
}
