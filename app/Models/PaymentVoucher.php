<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $voucher_number
 * @property string|null $supplier_id
 * @property string $account_id
 * @property string|null $grn_id
 * @property string $amount
 * @property string $currency
 * @property string $description
 * @property string|null $expense_purpose
 * @property string $status
 * @property string $prepared_by
 * @property string|null $approved_by
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GoodsReceivedNote|null $grn
 * @property-read Supplier|null $supplier
 * @property-read Account $account
 * @property-read User $preparer
 * @property-read User|null $approver
 */
class PaymentVoucher extends Model
{
    use HasUlids;

    protected $fillable = [
        'voucher_number',
        'supplier_id',
        'account_id',
        'grn_id',
        'amount',
        'currency',
        'description',
        'expense_purpose',
        'status',
        'prepared_by',
        'approved_by',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'paid_at' => 'datetime',
    ];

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
}
