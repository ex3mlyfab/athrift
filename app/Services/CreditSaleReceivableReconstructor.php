<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Rebuilds missing sale rows without changing receivable control balances. */
final class CreditSaleReceivableReconstructor
{
    public function __construct(
        private readonly AccountMappingResolver $mappings,
        private readonly MemberReceivableService $receivables,
    ) {}

    /** @return array{status: 'ready', sale_id: string, charge_kobo: int, settled_kobo: int, outstanding_kobo: int, reclassify_kobo: int, opening_capacity_kobo: int, gap_kobo: int, allocation_ids: list<string>, credits: list<array{type: string, source_id: string, amount_kobo: int, existing_kobo: int}>}|array{status: 'skipped', sale_id: string, message: string}|array{status: 'conflict', sale_id: string, message: string} */
    public function inspect(Sale $sale, bool $lock = false): array
    {
        if ($sale->sale_type !== 'CREDIT' || $sale->member_id === null) {
            return $this->skip($sale, 'Only member credit sales are eligible.');
        }

        $chargeKobo = $this->kobo((string) $sale->total_amount);

        if ($chargeKobo <= 0) {
            return $this->skip($sale, 'The sale has no positive charge to reconstruct.');
        }

        try {
            $existingQuery = MemberReceivable::query()
                ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
                ->where('source_id', $sale->id);

            if ($lock) {
                $existingQuery->lockForUpdate();
            }

            $existing = $existingQuery->get();

            if ($existing->count() > 1) {
                throw new DomainException('Multiple receivable rows already exist for this sale.');
            }

            if ($existing->count() === 1) {
                return $this->skip($sale, 'The sale already has a receivable register row.');
            }

            $keyCollision = MemberReceivable::query()
                ->where('idempotency_key', 'receivable.credit_sale:'.$sale->id)
                ->exists();

            if ($keyCollision) {
                throw new DomainException('The sale receivable idempotency key is already used by another row.');
            }

            $account = $this->mappings->resolve('receivable.members');
            $ledger = $this->ledgerPlan($sale, $account->id);

            if ($ledger === null) {
                return $this->skip($sale, 'No posted receivable charge exists for this sale.');
            }

            $chargeKobo = $ledger['charge_kobo'];
            $credits = $ledger['credits'];
            $settledKobo = array_sum(array_column($credits, 'amount_kobo'));
            $outstandingKobo = $chargeKobo - $settledKobo;
            $allocations = $this->existingAllocations($sale, $lock);
            $creditSources = array_fill_keys(
                array_map(fn (array $credit): string => $credit['type'].':'.$credit['source_id'], $credits),
                true,
            );
            $existingBySource = [];
            $movedByReceivable = [];
            $movedKobo = 0;
            $allocationIds = [];

            foreach ($allocations as $allocation) {
                $sourceKey = $allocation->type.':'.$allocation->source_id;

                if (! isset($creditSources[$sourceKey])) {
                    continue;
                }

                if ($allocation->receivable->user_id !== $sale->member_id) {
                    throw new DomainException('A sale allocation belongs to another member.');
                }

                $amountKobo = $this->kobo((string) $allocation->amount);
                $existingBySource[$sourceKey] = ($existingBySource[$sourceKey] ?? 0) + $amountKobo;
                $movedByReceivable[$allocation->member_receivable_id] = ($movedByReceivable[$allocation->member_receivable_id] ?? 0) + $amountKobo;
                $movedKobo += $amountKobo;
                $allocationIds[] = (string) $allocation->id;
            }

            foreach ($credits as &$credit) {
                $sourceKey = $credit['type'].':'.$credit['source_id'];
                $credit['existing_kobo'] = $existingBySource[$sourceKey] ?? 0;

                if ($credit['existing_kobo'] > $credit['amount_kobo']) {
                    throw new DomainException('Existing allocations exceed a posted sale credit.');
                }
            }

            unset($credit);

            foreach ($movedByReceivable as $receivableId => $amountKobo) {
                $receivable = MemberReceivable::query()->whereKey($receivableId)->firstOrFail();

                if ($receivable->settledKobo() < $amountKobo) {
                    throw new DomainException('Existing allocations exceed the settled balance on receivable '.$receivableId.'.');
                }
            }

            $reclassifyKobo = $outstandingKobo + $movedKobo;
            $registerKobo = $this->registerOutstandingKobo($sale->member_id);
            $controlKobo = $this->controlBalanceKobo($sale->member_id, $account->id);
            $gapKobo = $controlKobo - $registerKobo;

            if (MemberReceivable::query()
                ->where('user_id', $sale->member_id)
                ->whereColumn('settled_amount', '>', 'amount')
                ->exists()) {
                throw new DomainException('A member receivable has a settled amount greater than its charge.');
            }

            if ($gapKobo < 0) {
                throw new DomainException('The member register already exceeds the receivable control balance.');
            }

            $openingCapacityKobo = $this->openingCapacityKobo(
                $sale->member_id,
                $movedByReceivable,
                $lock,
            );

            if ($reclassifyKobo > $openingCapacityKobo + $gapKobo) {
                throw new DomainException(
                    'The sale needs '.$this->decimal($reclassifyKobo).' of reclassification, but only '
                    .$this->decimal($openingCapacityKobo + $gapKobo).' is available in opening balances or the control gap.'
                );
            }

            return [
                'status' => 'ready',
                'sale_id' => $sale->id,
                'charge_kobo' => $chargeKobo,
                'settled_kobo' => $settledKobo,
                'outstanding_kobo' => $outstandingKobo,
                'reclassify_kobo' => $reclassifyKobo,
                'opening_capacity_kobo' => $openingCapacityKobo,
                'gap_kobo' => $gapKobo,
                'allocation_ids' => $allocationIds,
                'credits' => $credits,
            ];
        } catch (DomainException $exception) {
            return $this->conflict($sale, $exception->getMessage());
        }
    }

    /** @return array{status: 'applied', sale_id: string, charge_kobo: int, settled_kobo: int, outstanding_kobo: int, reclassify_kobo: int, opening_reduced_kobo: int, gap_consumed_kobo: int}|array{status: 'skipped', sale_id: string, message: string}|array{status: 'conflict', sale_id: string, message: string} */
    public function reconstruct(Sale $sale): array
    {
        return DB::transaction(function () use ($sale): array {
            $locked = Sale::query()->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->member_id === null) {
                return $this->skip($locked, 'Only member credit sales are eligible.');
            }

            MemberReceivable::query()
                ->where('user_id', $locked->member_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $account = $this->mappings->resolve('receivable.members');

            Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            $plan = $this->inspect($locked, true);

            if ($plan['status'] !== 'ready') {
                return $plan;
            }

            $receivable = $this->receivables->chargeCreditSale($locked);

            if ($receivable === null) {
                throw new DomainException('The sale receivable could not be created.');
            }

            $receivable->update([
                'description' => 'Reconstructed legacy credit sale '.($locked->order_no ?? $locked->id),
            ]);

            $allocations = MemberReceivableAllocation::query()
                ->whereIn('id', $plan['allocation_ids'])
                ->lockForUpdate()
                ->get();

            $movedByReceivable = [];

            foreach ($allocations as $allocation) {
                $oldReceivableId = $allocation->member_receivable_id;
                $allocation->update(['member_receivable_id' => $receivable->id]);
                $movedByReceivable[$oldReceivableId] = ($movedByReceivable[$oldReceivableId] ?? 0)
                    + $this->kobo((string) $allocation->amount);
            }

            foreach ($movedByReceivable as $oldReceivableId => $movedKobo) {
                $oldReceivable = MemberReceivable::query()->whereKey($oldReceivableId)->lockForUpdate()->firstOrFail();
                $settledKobo = $oldReceivable->settledKobo() - $movedKobo;

                if ($settledKobo < 0) {
                    throw new DomainException('Moving sale allocations would make receivable '.$oldReceivableId.' negative.');
                }

                $this->updateSettlement($oldReceivable, $settledKobo);
            }

            foreach ($plan['credits'] as $credit) {
                $remainingKobo = $credit['amount_kobo'] - $credit['existing_kobo'];

                if ($remainingKobo <= 0) {
                    continue;
                }

                MemberReceivableAllocation::create([
                    'member_receivable_id' => $receivable->id,
                    'type' => $credit['type'],
                    'source_id' => $credit['source_id'],
                    'amount' => Money::ofKobo($remainingKobo)->toDecimal(),
                    'idempotency_key' => 'receivable.alloc:'.$receivable->id.':'.$credit['type'].':'.$credit['source_id'],
                ]);
            }

            $allocatedKobo = $this->kobo((string) MemberReceivableAllocation::query()
                ->where('member_receivable_id', $receivable->id)
                ->sum('amount'));

            if ($allocatedKobo !== $plan['settled_kobo']) {
                throw new DomainException(
                    'Reconstructed allocations total '.$this->decimal($allocatedKobo)
                    .' but the sale ledger credits total '.$this->decimal($plan['settled_kobo']).'.'
                );
            }

            $this->updateSettlement($receivable, $plan['settled_kobo']);

            $remainingToReclassify = $plan['reclassify_kobo'];
            $openingReducedKobo = 0;

            $openings = MemberReceivable::query()
                ->where('user_id', $locked->member_id)
                ->where('type', MemberReceivable::TYPE_OPENING)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($openings as $opening) {
                if ($remainingToReclassify <= 0) {
                    break;
                }

                $capacityKobo = $opening->outstandingKobo();
                $takeKobo = min($capacityKobo, $remainingToReclassify);

                if ($takeKobo <= 0) {
                    continue;
                }

                $newAmountKobo = $opening->amountKobo() - $takeKobo;

                if ($newAmountKobo < $opening->settledKobo()) {
                    throw new DomainException('Reducing opening receivable '.$opening->id.' would make it negative.');
                }

                $opening->update(['amount' => Money::ofKobo($newAmountKobo)->toDecimal()]);
                $this->updateSettlement($opening, $opening->settledKobo());
                $remainingToReclassify -= $takeKobo;
                $openingReducedKobo += $takeKobo;
            }

            $gapConsumedKobo = $remainingToReclassify;

            if ($gapConsumedKobo < 0 || $gapConsumedKobo > $plan['gap_kobo']) {
                throw new DomainException('The sale no longer fits within the member control gap.');
            }

            $registerKobo = $this->registerOutstandingKobo($locked->member_id);
            $controlKobo = $this->controlBalanceKobo($locked->member_id, $account->id);

            if ($registerKobo !== $controlKobo) {
                throw new DomainException('Reconstruction would leave the member register out of balance.');
            }

            ActivityLog::create([
                'actor_id' => null,
                'actor_type' => 'system',
                'action' => 'member_receivable.reconstructed',
                'subject_type' => $locked->getMorphClass(),
                'subject_id' => $locked->id,
                'new_values' => [
                    'receivable_id' => $receivable->id,
                    'charge_kobo' => $plan['charge_kobo'],
                    'settled_kobo' => $plan['settled_kobo'],
                    'outstanding_kobo' => $plan['outstanding_kobo'],
                    'opening_reduced_kobo' => $openingReducedKobo,
                    'gap_consumed_kobo' => $gapConsumedKobo,
                    'moved_allocations' => $allocations->count(),
                ],
                'occurred_at' => now(),
            ]);

            return [
                'status' => 'applied',
                'sale_id' => $locked->id,
                'charge_kobo' => $plan['charge_kobo'],
                'settled_kobo' => $plan['settled_kobo'],
                'outstanding_kobo' => $plan['outstanding_kobo'],
                'reclassify_kobo' => $plan['reclassify_kobo'],
                'opening_reduced_kobo' => $openingReducedKobo,
                'gap_consumed_kobo' => $gapConsumedKobo,
            ];
        });
    }

    /** @return array{charge_kobo: int, credits: list<array{type: string, source_id: string, amount_kobo: int, existing_kobo: int}>}|null */
    private function ledgerPlan(Sale $sale, string $accountId): ?array
    {
        $paymentIds = SalePayment::query()->where('sale_id', $sale->id)->pluck('id')
            ->values()->map(fn ($id): string => (string) $id)->all();
        $returnIds = SaleReturn::query()->where('sale_id', $sale->id)->pluck('id')
            ->values()->map(fn ($id): string => (string) $id)->all();
        $saleMorph = $sale->getMorphClass();
        $paymentMorph = (new SalePayment)->getMorphClass();
        $returnMorph = (new SaleReturn)->getMorphClass();

        $entries = JournalEntry::query()
            ->onLedger()
            ->where(function (Builder $query) use ($sale, $paymentIds, $returnIds, $saleMorph, $paymentMorph, $returnMorph): void {
                $query->where(fn (Builder $source) => $source
                    ->where('source_type', $saleMorph)
                    ->where('source_id', $sale->id))
                    ->orWhere(fn (Builder $source) => $source
                        ->where('source_type', $paymentMorph)
                        ->whereIn('source_id', $paymentIds))
                    ->orWhere(fn (Builder $source) => $source
                        ->where('source_type', $returnMorph)
                        ->whereIn('source_id', $returnIds));
            })
            ->whereHas('lines', fn (Builder $lines) => $lines->where('account_id', $accountId))
            ->with('lines')
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        if ($entries->isEmpty()) {
            return null;
        }

        $chargeKobo = 0;
        $credits = [];

        foreach ($entries as $entry) {
            if ($entry->status !== 'posted' || $entry->reversal_of_id !== null) {
                throw new DomainException('A receivable journal for this sale has been reversed and needs manual review.');
            }

            $debitKobo = 0;
            $creditKobo = 0;

            foreach ($entry->lines->where('account_id', $accountId) as $line) {
                if ($line->member_id !== $sale->member_id) {
                    throw new DomainException('A receivable ledger line does not belong to the sale member.');
                }

                $amountKobo = $this->kobo((string) $line->amount);

                if ($line->type === 'debit') {
                    $debitKobo += $amountKobo;
                } else {
                    $creditKobo += $amountKobo;
                }
            }

            if ($debitKobo > 0 && $creditKobo > 0) {
                throw new DomainException('A sale journal both debits and credits the member receivable.');
            }

            if ($debitKobo > 0) {
                if ($entry->source_type !== $saleMorph || $entry->source_id !== $sale->id || $entry->idempotency_key !== 'sale:'.$sale->id) {
                    throw new DomainException('An unexpected debit was posted to the sale receivable.');
                }

                $chargeKobo += $debitKobo;

                continue;
            }

            if ($creditKobo <= 0) {
                continue;
            }

            $source = $this->creditSource($entry, $sale, ['payments' => $paymentIds, 'returns' => $returnIds]);
            [$type, $sourceId] = explode(':', $source, 2);
            $sourceKey = $type.':'.$sourceId;

            if (isset($credits[$sourceKey])) {
                throw new DomainException('Multiple receivable credits use the same allocation source.');
            }

            $credits[$sourceKey] = [
                'type' => $type,
                'source_id' => $sourceId,
                'amount_kobo' => $creditKobo,
                'existing_kobo' => 0,
            ];
        }

        if ($chargeKobo <= 0) {
            return null;
        }

        if ($chargeKobo !== $this->kobo((string) $sale->total_amount)) {
            throw new DomainException('The posted sale charge does not equal the sale total.');
        }

        $settledKobo = array_sum(array_column($credits, 'amount_kobo'));

        if ($settledKobo > $chargeKobo) {
            throw new DomainException('Posted sale credits exceed the original receivable charge.');
        }

        return [
            'charge_kobo' => $chargeKobo,
            'credits' => array_values($credits),
        ];
    }

    /** @param array{payments: array<int, string>, returns: array<int, string>} $sourceIds */
    private function creditSource(JournalEntry $entry, Sale $sale, array $sourceIds): string
    {
        $key = (string) $entry->idempotency_key;
        $sourceId = (string) $entry->source_id;
        $paymentMorph = (new SalePayment)->getMorphClass();
        $returnMorph = (new SaleReturn)->getMorphClass();

        if ($entry->source_type === $paymentMorph && in_array($sourceId, $sourceIds['payments'], true) && $key === 'credit.settlement:'.$sourceId) {
            return MemberReceivableAllocation::TYPE_SETTLEMENT.':'.$sourceId;
        }

        if (str_starts_with($key, 'sale.return:'.$sale->id.':')) {
            if (
                ($entry->source_type === $sale->getMorphClass() && $sourceId === $sale->id)
                || ($entry->source_type === $returnMorph && in_array($sourceId, $sourceIds['returns'], true))
            ) {
                return MemberReceivableAllocation::TYPE_RETURN.':'.$key;
            }
        }

        throw new DomainException('An unexpected credit was posted to the sale receivable.');
    }

    /** @return Collection<int, MemberReceivableAllocation> */
    private function existingAllocations(Sale $sale, bool $lock): Collection
    {
        $paymentIds = SalePayment::query()->where('sale_id', $sale->id)->pluck('id');

        $query = MemberReceivableAllocation::query()
            ->with('receivable')
            ->where(function (Builder $query) use ($sale, $paymentIds): void {
                $query->where(fn (Builder $source) => $source
                    ->where('type', MemberReceivableAllocation::TYPE_SETTLEMENT)
                    ->whereIn('source_id', $paymentIds))
                    ->orWhere(fn (Builder $source) => $source
                        ->where('type', MemberReceivableAllocation::TYPE_RETURN)
                        ->where('source_id', 'like', 'sale.return:'.$sale->id.':%'));
            });

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /** @param array<string, int> $movedByReceivable */
    private function openingCapacityKobo(string $memberId, array $movedByReceivable, bool $lock): int
    {
        $query = MemberReceivable::query()
            ->where('user_id', $memberId)
            ->where('type', MemberReceivable::TYPE_OPENING)
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return (int) $query->get()->sum(
            fn (MemberReceivable $opening): int => $opening->outstandingKobo() + ($movedByReceivable[$opening->id] ?? 0)
        );
    }

    private function registerOutstandingKobo(string $memberId): int
    {
        $amount = MemberReceivable::query()
            ->where('user_id', $memberId)
            ->sum(DB::raw('amount - settled_amount'));

        return $this->kobo((string) $amount);
    }

    private function controlBalanceKobo(string $memberId, string $accountId): int
    {
        $amount = LedgerLine::query()
            ->posted()
            ->where('account_id', $accountId)
            ->where('member_id', $memberId)
            ->sum(DB::raw("CASE WHEN type = 'debit' THEN amount ELSE -amount END"));

        return $this->kobo((string) $amount);
    }

    private function updateSettlement(MemberReceivable $receivable, int $settledKobo): void
    {
        if ($settledKobo < 0 || $settledKobo > $receivable->amountKobo()) {
            throw new DomainException('The settled amount must remain between zero and the receivable amount.');
        }

        $isSettled = $settledKobo === $receivable->amountKobo();

        $receivable->update([
            'settled_amount' => Money::ofKobo($settledKobo)->toDecimal(),
            'status' => $isSettled ? MemberReceivable::STATUS_SETTLED : MemberReceivable::STATUS_OPEN,
            'settled_at' => $isSettled ? now() : null,
        ]);
    }

    private function kobo(string $amount): int
    {
        return Money::ofNaira($amount)->amountInKobo;
    }

    private function decimal(int $kobo): string
    {
        return Money::ofKobo($kobo)->toDecimal();
    }

    /** @return array{status: 'skipped', sale_id: string, message: string} */
    private function skip(Sale $sale, string $message): array
    {
        return ['status' => 'skipped', 'sale_id' => $sale->id, 'message' => $message];
    }

    /** @return array{status: 'conflict', sale_id: string, message: string} */
    private function conflict(Sale $sale, string $message): array
    {
        return ['status' => 'conflict', 'sale_id' => $sale->id, 'message' => $message];
    }
}
