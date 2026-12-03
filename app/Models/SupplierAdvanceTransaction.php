<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierAdvanceTransactionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $supplier_advance_id
 * @property string $supplier_id
 * @property string $type
 * @property string $direction
 * @property string $amount
 * @property string $balance_after
 * @property string|null $supplier_advance_application_id
 * @property string|null $supplier_payable_id
 * @property string|null $account_id
 * @property string|null $journal_entry_id
 * @property string $idempotency_key
 * @property string|null $request_hash
 * @property string|null $reason
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read SupplierAdvance|null $advance
 * @property-read SupplierAdvanceApplication|null $application
 * @property-read SupplierPayable|null $payable
 * @property-read Account|null $account
 * @property-read JournalEntry|null $journalEntry
 * @property-read User|null $creator
 */
class SupplierAdvanceTransaction extends Model
{
    /** @use HasFactory<SupplierAdvanceTransactionFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'supplier_advance_id',
        'supplier_id',
        'type',
        'direction',
        'amount',
        'balance_after',
        'supplier_advance_application_id',
        'supplier_payable_id',
        'account_id',
        'journal_entry_id',
        'idempotency_key',
        'request_hash',
        'reason',
        'created_by',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'balance_after' => 'decimal:4',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new InvalidProcurementStateException('Supplier advance register entries are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier advance register entries cannot be deleted.');
        });
    }

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function balanceAfterKobo(): int
    {
        return JournalLine::toKobo((string) $this->balance_after);
    }

    /** @return BelongsTo<SupplierAdvance, $this> */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(SupplierAdvance::class, 'supplier_advance_id');
    }

    /** @return BelongsTo<SupplierAdvanceApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(SupplierAdvanceApplication::class, 'supplier_advance_application_id');
    }

    /** @return BelongsTo<SupplierPayable, $this> */
    public function payable(): BelongsTo
    {
        return $this->belongsTo(SupplierPayable::class, 'supplier_payable_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
