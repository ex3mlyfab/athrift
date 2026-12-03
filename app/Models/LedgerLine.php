<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $journal_entry_id
 * @property string $account_id
 * @property string|null $member_id
 * @property string|null $supplier_id
 * @property string $type 'debit' | 'credit'
 * @property string $amount
 * @property string $currency
 * @property string|null $memo
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property string $balance_after
 * @property Carbon $recorded_at
 * @property-read JournalEntry $journalEntry
 * @property-read Account $account
 * @property-read Model|null $reference
 * @property-read User|null $member
 * @property-read Supplier|null $supplier
 */
class LedgerLine extends Model
{
    use HasUlids;

    public $timestamps = false; // Ledger is immutable, handled by recorded_at

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'member_id',
        'supplier_id',
        'type',
        'amount',
        'currency',
        'memo',
        'reference_type',
        'reference_id',
        'balance_after',
        'recorded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'balance_after' => 'decimal:4',
        'recorded_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopePosted(Builder $query): Builder
    {
        return $query->whereHas('journalEntry', fn (Builder $journal) => $journal->whereIn('status', JournalEntry::LEDGER_STATUSES));
    }
}
