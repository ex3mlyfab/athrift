<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CooperativeSetting;
use App\Models\ShareTransaction;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records member share purchases against the equity share capital account.
 */
class ShareService
{
    public const PAR_VALUE_KEY = 'equity.share_par_value';

    public const DEFAULT_PAR_VALUE = 100.0;

    public function __construct(private readonly EquityService $equity) {}

    /**
     * The current whole-naira par value of one share.
     */
    public function parValue(): float
    {
        $value = CooperativeSetting::where('key', self::PAR_VALUE_KEY)->value('value');

        if ($value === null || $value === '') {
            return self::DEFAULT_PAR_VALUE;
        }

        $parValue = (float) $value;

        if ($parValue <= 0) {
            throw new DomainException('The configured share par value must be greater than zero.');
        }

        return $parValue;
    }

    public function purchase(User $member, int $quantity, User $admin, ?string $note = null): ShareTransaction
    {
        if ($quantity < 1) {
            throw new DomainException('Buy at least one share.');
        }

        if (! $member->isMember() || ! $member->isActive()) {
            throw new DomainException('Only active members can buy shares.');
        }

        $unitPrice = $this->parValue();

        return DB::transaction(function () use ($member, $quantity, $admin, $note, $unitPrice): ShareTransaction {
            User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $unitKobo = (int) round($unitPrice * 100);
            $amountKobo = $unitKobo * $quantity;

            $transaction = ShareTransaction::create([
                'user_id' => $member->id,
                'type' => ShareTransaction::TYPE_PURCHASE,
                'quantity' => $quantity,
                'unit_price' => Money::ofKobo($unitKobo)->toDecimal(),
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'reference' => 'SHT-'.Str::ulid(),
                'idempotency_key' => 'share.purchase:'.Str::uuid(),
                'created_by_id' => $admin->id,
                'notes' => $note,
            ]);

            $entry = $this->equity->purchaseShares(
                $member->id,
                $amountKobo / 100,
                $transaction->reference,
            );

            $transaction->update(['journal_entry_id' => $entry->id]);

            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'equity.shares.purchased',
                'subject_type' => ShareTransaction::class,
                'subject_id' => $transaction->id,
                'new_values' => [
                    'member_id' => $member->id,
                    'quantity' => $quantity,
                    'unit_price' => $transaction->unit_price,
                    'amount' => $transaction->amount,
                ],
                'occurred_at' => now(),
            ]);

            return $transaction->fresh(['user', 'journalEntry']);
        });
    }

    /**
     * Shares held and the capital originally contributed for them, in kobo.
     *
     * Refunds return the member's remaining contributed capital rather than a
     * revaluation at the current par value, so share capital cannot be paid
     * out beyond what was actually contributed.
     *
     * @return array{shares: int, kobo: int}
     */
    public function refundable(User $member): array
    {
        $purchasedKobo = (int) round((float) ShareTransaction::query()
            ->where('user_id', $member->id)
            ->where('type', ShareTransaction::TYPE_PURCHASE)
            ->sum('amount') * 100);

        $refundedKobo = (int) round((float) ShareTransaction::query()
            ->where('user_id', $member->id)
            ->where('type', ShareTransaction::TYPE_REFUND)
            ->sum('amount') * 100);

        $shares = (int) ShareTransaction::query()
            ->where('user_id', $member->id)
            ->sum('quantity');

        return [
            'shares' => max(0, $shares),
            'kobo' => max(0, $purchasedKobo - $refundedKobo),
        ];
    }

    /**
     * Refund all remaining share capital, e.g. when a member exits.
     *
     * The credit defaults to `cash.bank`; membership exits pass a payable
     * purpose so cash is only credited once the bank payout is confirmed.
     */
    public function refund(User $member, User $admin, string $idempotencyKey, ?string $note = null, string $creditPurpose = 'cash.bank'): ?ShareTransaction
    {
        return DB::transaction(function () use ($member, $admin, $idempotencyKey, $note, $creditPurpose): ?ShareTransaction {
            User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $existing = ShareTransaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing->fresh(['user', 'journalEntry']);
            }

            $refundable = $this->refundable($member);

            if ($refundable['shares'] === 0 || $refundable['kobo'] === 0) {
                return null;
            }

            $amountKobo = $refundable['kobo'];
            $reference = 'SHT-'.Str::ulid();

            $transaction = ShareTransaction::create([
                'user_id' => $member->id,
                'type' => ShareTransaction::TYPE_REFUND,
                'quantity' => -$refundable['shares'],
                'unit_price' => Money::ofKobo(intdiv($amountKobo, $refundable['shares']))->toDecimal(),
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'created_by_id' => $admin->id,
                'notes' => $note,
            ]);

            $entry = $this->equity->refundShares(
                $member->id,
                $amountKobo / 100,
                $reference,
                $idempotencyKey,
                $creditPurpose,
            );

            $transaction->update(['journal_entry_id' => $entry->id]);

            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'equity.shares.refunded',
                'subject_type' => ShareTransaction::class,
                'subject_id' => $transaction->id,
                'new_values' => [
                    'member_id' => $member->id,
                    'quantity' => $refundable['shares'],
                    'amount' => $transaction->amount,
                ],
                'occurred_at' => now(),
            ]);

            return $transaction->fresh(['user', 'journalEntry']);
        });
    }

    /**
     * Shares held by a member as at the end of the given date.
     */
    public function holdings(User $member, ?CarbonInterface $asOf = null): int
    {
        return (int) ShareTransaction::query()
            ->where('user_id', $member->id)
            ->when(
                $asOf !== null,
                fn ($query) => $query->whereDate('created_at', '<=', $asOf->toDateString()),
            )
            ->sum('quantity');
    }

    /**
     * Positive share holdings keyed by member id.
     *
     * @return array<string, int>
     */
    public function holdingsByMember(?CarbonInterface $asOf = null): array
    {
        /** @var array<string, int> */
        return ShareTransaction::query()
            ->when(
                $asOf !== null,
                fn ($query) => $query->whereDate('created_at', '<=', $asOf->toDateString()),
            )
            ->selectRaw('user_id, SUM(quantity) as held')
            ->groupBy('user_id')
            ->havingRaw('SUM(quantity) > 0')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->user_id => (int) $row->held])
            ->all();
    }
}
