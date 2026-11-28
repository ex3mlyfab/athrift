<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberReceivableFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A single member charge awaiting settlement: a credit sale, an itemized loan
 * fee, an uncollected loan penalty, or a fine billed to the member.
 *
 * The register is the subledger behind the `receivable.members` control
 * account; allocations reduce `settled_amount` as cash or credit notes arrive.
 *
 * @property string $id ULID
 * @property string $user_id
 * @property string $type
 * @property string|null $source_id
 * @property string $reference
 * @property string $description
 * @property string $amount
 * @property string $settled_amount
 * @property string $status
 * @property string $idempotency_key
 * @property Carbon $issued_at
 * @property Carbon|null $settled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $member
 * @property-read Collection<int, MemberReceivableAllocation> $allocations
 */
class MemberReceivable extends Model
{
    /** @use HasFactory<MemberReceivableFactory> */
    use HasFactory, HasUlids;

    public const TYPE_CREDIT_SALE = 'credit_sale';

    public const TYPE_LOAN_FEE = 'loan_fee';

    public const TYPE_LOAN_PENALTY = 'loan_penalty';

    public const TYPE_FINE = 'fine';

    /** Carried-forward balance from before the register existed. */
    public const TYPE_OPENING = 'opening';

    public const STATUS_OPEN = 'open';

    public const STATUS_SETTLED = 'settled';

    protected $fillable = [
        'user_id',
        'type',
        'source_id',
        'reference',
        'description',
        'amount',
        'settled_amount',
        'status',
        'idempotency_key',
        'issued_at',
        'settled_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'settled_amount' => 'decimal:2',
        'issued_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<MemberReceivableAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(MemberReceivableAllocation::class);
    }

    public function amountKobo(): int
    {
        return $this->kobo((string) $this->amount);
    }

    public function settledKobo(): int
    {
        return $this->kobo((string) $this->settled_amount);
    }

    public function outstandingKobo(): int
    {
        return max(0, $this->amountKobo() - $this->settledKobo());
    }

    private function kobo(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
