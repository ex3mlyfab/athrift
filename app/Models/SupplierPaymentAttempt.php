<?php

namespace App\Models;

use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierPaymentAttemptFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $payment_voucher_id
 * @property string $attempt_type
 * @property int $attempt_number
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string $status
 * @property string|null $payment_reference
 * @property string|null $failure_reason
 * @property string $created_by
 * @property string|null $journal_entry_id
 * @property Carbon $created_at
 * @property-read PaymentVoucher $paymentVoucher
 * @property-read User $creator
 * @property-read JournalEntry|null $journalEntry
 */
class SupplierPaymentAttempt extends Model
{
    /** @use HasFactory<SupplierPaymentAttemptFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'payment_voucher_id',
        'attempt_type',
        'attempt_number',
        'idempotency_key',
        'request_hash',
        'status',
        'payment_reference',
        'failure_reason',
        'created_by',
        'journal_entry_id',
        'created_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new InvalidProcurementStateException('Supplier payment attempts are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier payment attempts cannot be deleted.');
        });
    }

    /** @return BelongsTo<PaymentVoucher, $this> */
    public function paymentVoucher(): BelongsTo
    {
        return $this->belongsTo(PaymentVoucher::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
