<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Sale;
use App\Models\SalePayment;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Maintains the member receivables subledger behind `receivable.members`.
 *
 * Every debit to the control account creates a receivable row, and every
 * credit (cash settlement or credit-note return) is allocated against the
 * sale it belongs to. Cash settlements may continue to the oldest open
 * charges; credit-note returns never settle unrelated charges. All writes
 * are keyed so retried business actions never double-charge or double-settle.
 */
final class MemberReceivableService
{
    public function chargeCreditSale(Sale $sale): ?MemberReceivable
    {
        if ($sale->sale_type !== 'CREDIT' || $sale->member_id === null) {
            return null;
        }

        $amountKobo = $this->kobo((string) $sale->total_amount);

        if ($amountKobo <= 0) {
            return null;
        }

        return $this->charge(
            memberId: $sale->member_id,
            type: MemberReceivable::TYPE_CREDIT_SALE,
            sourceId: $sale->id,
            description: 'Credit sale '.($sale->order_no ?? $sale->id),
            amountKobo: $amountKobo,
            idempotencyKey: 'receivable.credit_sale:'.$sale->id,
            issuedAt: $sale->sale_date ?? now(),
        );
    }

    public function chargeLoanFee(Loan $loan, float $amount): MemberReceivable
    {
        return $this->charge(
            memberId: $loan->user_id,
            type: MemberReceivable::TYPE_LOAN_FEE,
            sourceId: $loan->id,
            description: 'Processing fee for loan '.$loan->id,
            amountKobo: $this->kobo((string) $amount),
            idempotencyKey: 'receivable.loan_fee:'.$loan->id,
        );
    }

    public function chargeLoanPenalty(Loan $loan, float $amount, string $journalKey): MemberReceivable
    {
        return $this->charge(
            memberId: $loan->user_id,
            type: MemberReceivable::TYPE_LOAN_PENALTY,
            sourceId: $loan->id,
            description: 'Loan penalty for loan '.$loan->id,
            amountKobo: $this->kobo((string) $amount),
            idempotencyKey: 'receivable.loan_penalty:'.$journalKey,
        );
    }

    public function chargeFine(string $memberId, float $amount, string $fineReference): MemberReceivable
    {
        return $this->charge(
            memberId: $memberId,
            type: MemberReceivable::TYPE_FINE,
            sourceId: $fineReference,
            description: 'Member fine '.$fineReference,
            amountKobo: $this->kobo((string) $amount),
            idempotencyKey: 'receivable.fine:'.$fineReference,
        );
    }

    /**
     * Register a balance that predates the subledger so the register and the
     * `receivable.members` control account agree from the first reconcile.
     */
    public function chargeOpeningBalance(string $memberId, int $amountKobo): MemberReceivable
    {
        return $this->charge(
            memberId: $memberId,
            type: MemberReceivable::TYPE_OPENING,
            sourceId: null,
            description: 'Opening balance carried forward from the receivable control account',
            amountKobo: $amountKobo,
            idempotencyKey: 'receivable.opening:'.$memberId,
            issuedAt: now(),
        );
    }

    /**
     * Close a late-appearing gap between the control account and the register:
     * create the member's opening row, or add the difference to the existing
     * one and reopen it when earlier settlement had already closed it.
     */
    public function topUpOpeningBalance(string $memberId, int $amountKobo): MemberReceivable
    {
        return DB::transaction(function () use ($memberId, $amountKobo): MemberReceivable {
            $opening = MemberReceivable::query()
                ->where('idempotency_key', 'receivable.opening:'.$memberId)
                ->lockForUpdate()
                ->first();

            if ($opening === null) {
                return $this->chargeOpeningBalance($memberId, $amountKobo);
            }

            $opening->update([
                'amount' => Money::ofKobo($opening->amountKobo() + $amountKobo)->toDecimal(),
                'status' => MemberReceivable::STATUS_OPEN,
                'settled_at' => null,
            ]);

            return $opening;
        });
    }

    /**
     * Apply a confirmed cash settlement to the sale's receivable, then to the
     * member's other open charges, oldest first.
     */
    public function applySettlement(SalePayment $payment): void
    {
        $sale = $payment->sale;

        if ($sale->member_id === null) {
            return;
        }

        $this->allocate(
            memberId: $sale->member_id,
            amountKobo: $this->kobo((string) $payment->amount),
            type: MemberReceivableAllocation::TYPE_SETTLEMENT,
            sourceKey: $payment->id,
            targetSaleId: $sale->id,
        );
    }

    /**
     * Apply a credit-note return only against the sale it returns.
     */
    public function applyReturn(Sale $sale, float $amount, string $sourceKey): void
    {
        if ($sale->member_id === null) {
            return;
        }

        $this->allocate(
            memberId: $sale->member_id,
            amountKobo: $this->kobo((string) $amount),
            type: MemberReceivableAllocation::TYPE_RETURN,
            sourceKey: $sourceKey,
            targetSaleId: $sale->id,
        );
    }

    public function outstandingKobo(string $memberId): int
    {
        return (int) MemberReceivable::query()
            ->where('user_id', $memberId)
            ->where('status', MemberReceivable::STATUS_OPEN)
            ->get()
            ->sum(fn (MemberReceivable $receivable): int => $receivable->outstandingKobo());
    }

    private function charge(
        string $memberId,
        string $type,
        ?string $sourceId,
        string $description,
        int $amountKobo,
        string $idempotencyKey,
        CarbonInterface|string|null $issuedAt = null,
    ): MemberReceivable {
        return MemberReceivable::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'user_id' => $memberId,
                'type' => $type,
                'source_id' => $sourceId,
                'reference' => 'AR-'.Str::ulid(),
                'description' => $description,
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'settled_amount' => '0.00',
                'status' => MemberReceivable::STATUS_OPEN,
                'issued_at' => $issuedAt ?? now(),
            ],
        );
    }

    private function allocate(
        string $memberId,
        int $amountKobo,
        string $type,
        string $sourceKey,
        ?string $targetSaleId,
    ): void {
        if ($amountKobo <= 0) {
            return;
        }

        // A retried posting must not allocate the same credit twice.
        if (MemberReceivableAllocation::query()
            ->where('type', $type)
            ->where('source_id', $sourceKey)
            ->exists()) {
            return;
        }

        $open = MemberReceivable::query()
            ->where('user_id', $memberId)
            ->where('status', MemberReceivable::STATUS_OPEN)
            ->lockForUpdate();

        /** @var list<MemberReceivable> $targets */
        $targets = [];

        if ($targetSaleId !== null) {
            $target = (clone $open)
                ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
                ->where('source_id', $targetSaleId)
                ->first();

            if ($type === MemberReceivableAllocation::TYPE_RETURN) {
                if ($target === null) {
                    throw new DomainException('This credit sale has no open receivable register entry.');
                }

                if ($target->outstandingKobo() < $amountKobo) {
                    throw new DomainException('A credit-note return cannot exceed the outstanding balance on the sale receivable.');
                }

                $targets[] = $target;
            } elseif ($target !== null) {
                $targets[] = $target;
            }
        }

        if ($type !== MemberReceivableAllocation::TYPE_RETURN) {
            $others = (clone $open)
                ->when(
                    $targets !== [],
                    fn ($query) => $query->where('id', '!=', $targets[0]->id),
                )
                ->orderBy('issued_at')
                ->orderBy('id')
                ->get();

            foreach ($others as $receivable) {
                $targets[] = $receivable;
            }
        }

        $remaining = $amountKobo;

        foreach ($targets as $receivable) {
            if ($remaining <= 0) {
                break;
            }

            $outstanding = $receivable->outstandingKobo();

            if ($outstanding <= 0) {
                continue;
            }

            $take = min($remaining, $outstanding);

            MemberReceivableAllocation::create([
                'member_receivable_id' => $receivable->id,
                'type' => $type,
                'source_id' => $sourceKey,
                'amount' => Money::ofKobo($take)->toDecimal(),
                'idempotency_key' => 'receivable.alloc:'.$receivable->id.':'.$type.':'.$sourceKey,
            ]);

            $settled = $receivable->settledKobo() + $take;
            $isSettled = $settled >= $receivable->amountKobo();

            $receivable->update([
                'settled_amount' => Money::ofKobo($settled)->toDecimal(),
                'status' => $isSettled
                    ? MemberReceivable::STATUS_SETTLED
                    : MemberReceivable::STATUS_OPEN,
                'settled_at' => $isSettled ? now() : null,
            ]);

            $remaining -= $take;
        }
    }

    private function kobo(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
