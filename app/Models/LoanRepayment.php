<?php

namespace App\Models;

use Database\Factories\LoanRepaymentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $loan_id
 * @property string $amount
 * @property string $principal_portion
 * @property string $interest_portion
 * @property Carbon $due_date
 * @property string $status
 * @property Carbon|null $paid_at
 * @property string|null $payment_method
 * @property string|null $idempotency_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Loan $loan
 */
class LoanRepayment extends Model
{
    /** @use HasFactory<LoanRepaymentFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'loan_id',
        'amount',
        'principal_portion',
        'interest_portion',
        'due_date',
        'status',
        'paid_at',
        'payment_method',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'principal_portion' => 'decimal:2',
            'interest_portion' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
