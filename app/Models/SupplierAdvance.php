<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\SupplierAdvanceFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $advance_number
 * @property string $supplier_id
 * @property string $account_id
 * @property string $amount
 * @property string $status
 * @property Carbon $payment_date
 * @property array<string, mixed>|null $supplier_snapshot
 * @property-read Collection<int, SupplierAdvanceTransaction> $transactions
 * @property-read Collection<int, SupplierAdvanceApplication> $applications
 * @property-read Supplier|null $supplier
 * @property-read Account|null $account
 * @property-read User|null $preparer
 * @property-read User|null $approver
 * @property-read JournalEntry|null $journalEntry
 */
class SupplierAdvance extends Model
{
    /** @use HasFactory<SupplierAdvanceFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'advance_number',
        'supplier_id',
        'account_id',
        'amount',
        'currency',
        'payment_date',
        'description',
        'supplier_snapshot',
        'status',
        'idempotency_key',
        'request_hash',
        'prepared_by',
        'submitted_by',
        'approved_by',
        'cancelled_by',
        'journal_entry_id',
        'submitted_at',
        'approved_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'payment_date' => 'date',
        'supplier_snapshot' => 'array',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function availableKobo(): int
    {
        $balanceKobo = $this->transactions()
            ->get(['direction', 'amount'])
            ->sum(fn (SupplierAdvanceTransaction $transaction): int => $transaction->direction === 'debit'
                ? $transaction->amountKobo()
                : -$transaction->amountKobo());

        return $balanceKobo;
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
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

    /** @return HasMany<SupplierAdvanceTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(SupplierAdvanceTransaction::class);
    }

    /** @return HasMany<SupplierAdvanceApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(SupplierAdvanceApplication::class);
    }
}
