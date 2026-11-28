<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A provider-side payment attempt tied to a member deposit declaration.
 *
 * @property string $id ULID
 * @property string $user_id
 * @property string|null $savings_contribution_id
 * @property string $provider
 * @property string $reference
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read SavingsContribution|null $savingsContribution
 */
class PaymentTransaction extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payload' => 'array',
            'paid_at' => 'datetime',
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
     * @return BelongsTo<SavingsContribution, $this>
     */
    public function savingsContribution(): BelongsTo
    {
        return $this->belongsTo(SavingsContribution::class);
    }
}
