<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\PaymentVoucherFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $voucher_number
 * @property string|null $idempotency_key
 * @property string|null $request_hash
 * @property string|null $supplier_id
 * @property string $account_id
 * @property string|null $grn_id
 * @property string $amount
 * @property string $currency
 * @property string $description
 * @property string|null $expense_purpose
 * @property string|null $payment_method
 * @property string|null $payment_reference
 * @property string $wht_rate
 * @property string $wht_total
 * @property string $net_total
 * @property string $status
 * @property string $prepared_by
 * @property string|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $confirmed_at
 * @property string|null $confirmed_by
 * @property string|null $journal_entry_id
 * @property string|null $reversed_by
 * @property Carbon|null $reversed_at
 * @property string|null $reversal_reason
 * @property string|null $reversal_journal_entry_id
 * @property Carbon|null $payment_date
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GoodsReceivedNote|null $grn
 * @property-read Supplier|null $supplier
 * @property-read Account $account
 * @property-read User $preparer
 * @property-read User|null $submitter
 * @property-read User|null $approver
 * @property-read User|null $confirmer
 * @property-read User|null $reverser
 * @property-read JournalEntry|null $journalEntry
 * @property-read JournalEntry|null $reversalJournalEntry
 * @property-read Collection<int, SupplierPaymentAllocation> $paymentAllocations
 * @property-read Collection<int, SupplierPaymentAttempt> $attempts
 */
class PaymentVoucher extends Model
{
    /** @use HasFactory<PaymentVoucherFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'voucher_number',
        'idempotency_key',
        'request_hash',
        'supplier_id',
        'account_id',
        'grn_id',
        'amount',
        'currency',
        'description',
        'expense_purpose',
        'payment_method',
        'payment_reference',
        'payment_date',
        'wht_rate',
        'wht_total',
        'net_total',
        'status',
        'prepared_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'confirmed_by',
        'confirmed_at',
        'journal_entry_id',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
        'reversal_journal_entry_id',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'wht_rate' => 'decimal:4',
        'wht_total' => 'decimal:4',
        'net_total' => 'decimal:4',
        'payment_date' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'reversed_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function whtKobo(): int
    {
        return JournalLine::toKobo((string) $this->wht_total);
    }

    public function netKobo(): int
    {
        return JournalLine::toKobo((string) $this->net_total);
    }

    /**
     * @return BelongsTo<GoodsReceivedNote, $this>
     */
    public function grn(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class, 'grn_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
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

    /**
     * @return HasMany<SupplierPaymentAllocation, $this>
     */
    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    /** @return HasMany<SupplierPaymentAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(SupplierPaymentAttempt::class);
    }
}
