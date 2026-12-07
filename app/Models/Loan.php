<?php

namespace App\Models;

use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $user_id
 * @property string $loan_product_id
 * @property string|null $legacy_reference
 * @property string $loan_type
 * @property bool $interest_upfront
 * @property string $interest_rate_category
 * @property string $principal_amount
 * @property string|null $opening_principal_amount
 * @property string $interest_rate
 * @property int $tenure_months
 * @property string $total_interest
 * @property string $total_payable
 * @property string $balance
 * @property string $status
 * @property Carbon $applied_at
 * @property Carbon|null $approved_at
 * @property string|null $approved_by_id
 * @property Carbon|null $disbursed_at
 * @property string|null $payout_bank_name
 * @property string|null $payout_account_name
 * @property string|null $payout_account_number
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read LoanProduct $product
 * @property-read User|null $approvedBy
 * @property-read Sale|null $sale
 * @property-read Collection<int, LoanRepayment> $repayments
 * @property-read Collection<int, LoanItem> $items
 * @property-read Collection<int, User> $guarantors
 */
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'loan_product_id',
        'legacy_reference',
        'loan_type',
        'interest_upfront',
        'interest_rate_category',
        'principal_amount',
        'opening_principal_amount',
        'interest_rate',
        'tenure_months',
        'total_interest',
        'total_payable',
        'balance',
        'status',
        'applied_at',
        'approved_at',
        'approved_by_id',
        'disbursed_at',
        'payout_bank_name',
        'payout_account_name',
        'payout_account_number',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'interest_upfront' => 'boolean',
            'principal_amount' => 'decimal:2',
            'opening_principal_amount' => 'decimal:2',
            'interest_rate' => 'decimal:2',
            'total_interest' => 'decimal:2',
            'total_payable' => 'decimal:2',
            'balance' => 'decimal:2',
            'applied_at' => 'datetime',
            'approved_at' => 'datetime',
            'disbursed_at' => 'datetime',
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
     * @return BelongsTo<LoanProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /**
     * @return HasMany<LoanRepayment, $this>
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class)->orderBy('due_date');
    }

    /**
     * Get the items (if goods/services) financed by this loan.
     *
     * @return HasMany<LoanItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(LoanItem::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function guarantors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'loan_guarantors', 'loan_id', 'guarantor_user_id')
            ->withTimestamps();
    }

    /**
     * @return HasOne<LoanDisbursement, $this>
     */
    public function disbursement(): HasOne
    {
        return $this->hasOne(LoanDisbursement::class);
    }

    /**
     * @return HasOne<Sale, $this>
     */
    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class, 'loan_id');
    }

    /**
     * Cash loans whose flat interest was deducted from the payout.
     */
    public function isUpfrontCash(): bool
    {
        return $this->loan_type === 'cash' && $this->interest_upfront;
    }
}
