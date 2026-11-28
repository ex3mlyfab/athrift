<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's application to cease membership and withdraw all savings.
 *
 * @property string $id ULID
 * @property string $user_id
 * @property string $status 'pending' | 'approved' | 'paid' | 'rejected' | 'cancelled'
 * @property string|null $reason
 * @property string|null $payout_bank_name
 * @property string|null $payout_account_name
 * @property string|null $payout_account_number
 * @property string $total_savings
 * @property string $fee_percentage
 * @property string $fee_amount
 * @property string $net_payout
 * @property int $share_quantity
 * @property string $share_refund
 * @property Carbon|null $checked_at
 * @property string|null $reviewed_by_id
 * @property Carbon|null $reviewed_at
 * @property string|null $rejection_reason
 * @property string|null $journal_entry_id
 * @property string|null $share_transaction_id
 * @property string|null $payout_reference
 * @property string|null $paid_by_id
 * @property Carbon|null $paid_at
 * @property int $payout_attempts
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read User|null $reviewer
 * @property-read User|null $payer
 * @property-read JournalEntry|null $journalEntry
 * @property-read ShareTransaction|null $shareTransaction
 */
class MembershipExitRequest extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total_savings' => 'decimal:2',
            'fee_percentage' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'net_payout' => 'decimal:2',
            'share_quantity' => 'integer',
            'share_refund' => 'decimal:2',
            'checked_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
            'payout_attempts' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<ShareTransaction, $this>
     */
    public function shareTransaction(): BelongsTo
    {
        return $this->belongsTo(ShareTransaction::class);
    }
}
