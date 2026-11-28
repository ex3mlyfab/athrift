<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberFineFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fine charged against a member and collected immediately.
 *
 * @property string $id ULID
 * @property string $user_id
 * @property string $reference
 * @property string $amount
 * @property string $reason
 * @property string $collected_via 'cash' | 'savings'
 * @property string $status
 * @property string|null $journal_entry_id
 * @property string|null $savings_account_id
 * @property string|null $charged_by_id
 * @property-read User $user
 * @property-read JournalEntry|null $journalEntry
 * @property-read UserSavingsAccount|null $savingsAccount
 * @property-read User|null $chargedBy
 */
class MemberFine extends Model
{
    /** @use HasFactory<MemberFineFactory> */
    use HasFactory, HasUlids;

    public const CHANNEL_CASH = 'cash';

    public const CHANNEL_SAVINGS = 'savings';

    public const STATUS_RECORDED = 'recorded';

    protected $fillable = [
        'user_id',
        'reference',
        'amount',
        'reason',
        'collected_via',
        'status',
        'journal_entry_id',
        'savings_account_id',
        'charged_by_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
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
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<UserSavingsAccount, $this>
     */
    public function savingsAccount(): BelongsTo
    {
        return $this->belongsTo(UserSavingsAccount::class, 'savings_account_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function chargedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'charged_by_id');
    }
}
