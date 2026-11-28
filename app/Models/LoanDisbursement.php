<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LoanDisbursementFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The prepared bank payout for a cash loan.
 *
 * @property string $id ULID
 * @property string $loan_id
 * @property string $reference
 * @property string $status 'prepared' | 'completed'
 * @property string $gross_amount
 * @property string $flat_interest
 * @property string $processing_fee
 * @property string $net_amount
 * @property string|null $bank_name
 * @property string|null $account_name
 * @property string|null $account_number
 * @property string|null $prepared_by_id
 * @property Carbon|null $prepared_at
 * @property string|null $completed_by_id
 * @property Carbon|null $completed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Loan $loan
 * @property-read User|null $preparedBy
 * @property-read User|null $completedBy
 */
class LoanDisbursement extends Model
{
    /** @use HasFactory<LoanDisbursementFactory> */
    use HasFactory, HasUlids;

    public const STATUS_PREPARED = 'prepared';

    public const STATUS_COMPLETED = 'completed';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'flat_interest' => 'decimal:2',
            'processing_fee' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'prepared_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }

    public function isPrepared(): bool
    {
        return $this->status === self::STATUS_PREPARED;
    }
}
