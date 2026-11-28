<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $reference
 * @property string|null $member_id
 * @property string|null $supplier_id
 * @property Carbon $issue_date
 * @property Carbon $due_date
 * @property string $amount
 * @property string $currency
 * @property string $purpose
 * @property string $status
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $member
 * @property-read Supplier|null $supplier
 */
class Invoice extends Model
{
    use HasUlids;

    protected $fillable = [
        'reference',
        'member_id',
        'supplier_id',
        'issue_date',
        'due_date',
        'amount',
        'purpose',
        'currency',
        'status',
        'notes',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'amount' => 'decimal:4',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
