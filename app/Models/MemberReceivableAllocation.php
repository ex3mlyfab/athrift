<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberReceivableAllocationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One credit applied against a member receivable: a cash settlement or a
 * return credit note. Kept separately so every reduction is traceable to the
 * payment or return that caused it.
 *
 * @property string $id ULID
 * @property string $member_receivable_id
 * @property string $type
 * @property string $source_id
 * @property string $amount
 * @property string $idempotency_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MemberReceivable $receivable
 */
class MemberReceivableAllocation extends Model
{
    /** @use HasFactory<MemberReceivableAllocationFactory> */
    use HasFactory, HasUlids;

    public const TYPE_SETTLEMENT = 'settlement';

    public const TYPE_RETURN = 'return';

    protected $fillable = [
        'member_receivable_id',
        'type',
        'source_id',
        'amount',
        'idempotency_key',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<MemberReceivable, $this>
     */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(MemberReceivable::class, 'member_receivable_id');
    }
}
