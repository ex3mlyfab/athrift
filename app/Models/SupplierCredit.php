<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\SupplierCreditFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $credit_number
 * @property string $supplier_credit_number
 * @property string $supplier_id
 * @property string $source_type
 * @property string $source_id
 * @property string $type
 * @property Carbon $credit_date
 * @property string $amount
 * @property string $status
 * @property string $reason
 * @property array<string, mixed>|null $source_snapshot
 * @property string|null $override_reason
 * @property-read Collection<int, SupplierCreditItem> $items
 * @property-read Collection<int, SupplierCreditApplication> $applications
 * @property-read Collection<int, SupplierCreditTransaction> $transactions
 * @property-read Supplier|null $supplier
 * @property-read Model|null $source
 * @property-read User|null $preparer
 * @property-read User|null $approver
 * @property-read JournalEntry|null $journalEntry
 * @property-read JournalEntry|null $reversalJournalEntry
 */
class SupplierCredit extends Model
{
    /** @use HasFactory<SupplierCreditFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'credit_number',
        'supplier_credit_number',
        'supplier_id',
        'source_type',
        'source_id',
        'type',
        'credit_date',
        'amount',
        'currency',
        'reason',
        'source_snapshot',
        'status',
        'override_reason',
        'override_approved_by',
        'prepared_by',
        'submitted_by',
        'approved_by',
        'cancelled_by',
        'reversed_by',
        'journal_entry_id',
        'reversal_journal_entry_id',
        'idempotency_key',
        'request_hash',
        'submitted_at',
        'approved_at',
        'cancelled_at',
        'reversed_at',
        'cancellation_reason',
        'reversal_reason',
    ];

    protected $casts = [
        'credit_date' => 'date',
        'amount' => 'decimal:4',
        'source_snapshot' => 'array',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function availableKobo(): int
    {
        return $this->transactions()
            ->get(['direction', 'amount'])
            ->sum(fn (SupplierCreditTransaction $transaction): int => $transaction->direction === 'debit'
                ? $transaction->amountKobo()
                : -$transaction->amountKobo());
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reversalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /** @return HasMany<SupplierCreditItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SupplierCreditItem::class)->orderBy('id');
    }

    /** @return HasMany<SupplierCreditApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(SupplierCreditApplication::class);
    }

    /** @return HasMany<SupplierCreditTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(SupplierCreditTransaction::class);
    }
}
