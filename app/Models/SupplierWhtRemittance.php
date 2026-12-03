<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierWhtRemittanceFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $remittance_number
 * @property string $supplier_id
 * @property string $account_id
 * @property string $amount
 * @property string $currency
 * @property string $reference
 * @property Carbon $remitted_at
 * @property string $remitted_by
 * @property string $journal_entry_id
 * @property string $idempotency_key
 * @property string $request_hash
 * @property Carbon $created_at
 * @property-read Supplier $supplier
 * @property-read Account $account
 * @property-read User $remitter
 * @property-read JournalEntry $journalEntry
 * @property-read Collection<int, SupplierWhtRemittanceItem> $items
 */
class SupplierWhtRemittance extends Model
{
    /** @use HasFactory<SupplierWhtRemittanceFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'remittance_number',
        'supplier_id',
        'account_id',
        'amount',
        'currency',
        'reference',
        'remitted_at',
        'remitted_by',
        'journal_entry_id',
        'idempotency_key',
        'request_hash',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'remitted_at' => 'date',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new InvalidProcurementStateException('Supplier WHT remittances are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier WHT remittances cannot be deleted.');
        });
    }

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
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
    public function remitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remitted_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return HasMany<SupplierWhtRemittanceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SupplierWhtRemittanceItem::class);
    }
}
