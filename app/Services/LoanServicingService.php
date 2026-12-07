<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Non-repayment loan servicing events: penalties, write-offs, and recoveries.
 */
class LoanServicingService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly MemberReceivableService $receivables,
    ) {}

    /**
     * Charge a late or default penalty against a loan.
     */
    public function chargePenalty(
        Loan $loan,
        float $amount,
        string $idempotencyKey,
        User $actor,
        bool $collected = false
    ): JournalEntry {
        if ($amount <= 0) {
            throw new DomainException('The penalty amount must be greater than zero.');
        }

        if (! in_array($loan->status, ['active', 'defaulted'], true)) {
            throw new DomainException('Penalties can only be charged on active or defaulted loans.');
        }

        $money = Money::ofNaira($amount)->toDecimal();
        $key = 'loan.penalty:'.$loan->id.':'.$idempotencyKey;

        $entry = DB::transaction(fn (): JournalEntry => $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Loan penalty for '.$loan->user->name,
            lines: [
                JournalLine::debit(
                    $collected ? 'cash.bank' : 'receivable.members',
                    $money,
                    $collected ? null : $loan->user_id,
                    'Loan penalty',
                ),
                JournalLine::credit('revenue.fines', $money, null, 'Loan penalty'),
            ],
            idempotencyKey: $key,
            source: $loan,
            actorId: $actor->id,
        )));

        if (! $collected) {
            $this->receivables->chargeLoanPenalty($loan, $amount, $key);
        }

        return $entry;
    }

    /**
     * Write off the outstanding principal as a bad debt.
     */
    public function writeOff(Loan $loan, string $reason, User $actor): JournalEntry
    {
        if (trim($reason) === '') {
            throw new DomainException('A write-off reason is required.');
        }

        return DB::transaction(function () use ($loan, $reason, $actor): JournalEntry {
            $locked = Loan::whereKey($loan->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['active', 'defaulted'], true)) {
                throw new DomainException('Only active or defaulted loans can be written off.');
            }

            $outstanding = $this->outstandingPrincipal($locked);

            if ($outstanding <= 0) {
                throw new DomainException('There is no principal left to write off.');
            }

            $money = Money::ofNaira($outstanding)->toDecimal();

            $entry = $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Loan write-off for '.$locked->user->name,
                lines: [
                    JournalLine::debit('expense.bad_debt', $money, null, 'Loan write-off'),
                    JournalLine::credit('loan.receivable', $money, $locked->user_id, 'Loan write-off'),
                ],
                idempotencyKey: 'loan.write_off:'.$locked->id,
                source: $locked,
                actorId: $actor->id,
            ));

            $locked->update([
                'status' => 'written_off',
                'balance' => 0,
                'notes' => trim(($locked->notes ?? '')."\nWritten off: ".$reason),
            ]);

            return $entry;
        });
    }

    /**
     * Record cash recovered after a loan was written off.
     */
    public function recordRecovery(
        Loan $loan,
        float $amount,
        string $idempotencyKey,
        User $actor
    ): JournalEntry {
        if ($amount <= 0) {
            throw new DomainException('The recovery amount must be greater than zero.');
        }

        if ($loan->status !== 'written_off') {
            throw new DomainException('Recoveries can only be recorded for written-off loans.');
        }

        $money = Money::ofNaira($amount)->toDecimal();

        return DB::transaction(fn (): JournalEntry => $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Loan recovery for '.$loan->user->name,
            lines: [
                JournalLine::debit('cash.bank', $money, null, 'Loan recovery'),
                JournalLine::credit('expense.bad_debt', $money, null, 'Loan recovery'),
            ],
            idempotencyKey: 'loan.recovery:'.$loan->id.':'.$idempotencyKey,
            source: $loan,
            actorId: $actor->id,
        )));
    }

    /**
     * Principal still due, excluding interest and penalties.
     */
    public function outstandingPrincipal(Loan $loan): float
    {
        $paid = $loan->repayments()
            ->where('status', 'paid')
            ->get()
            ->sum(fn (LoanRepayment $repayment): float => (float) $repayment->principal_portion > 0
                ? (float) $repayment->principal_portion
                : (float) $repayment->amount);

        $openingPrincipal = (float) ($loan->opening_principal_amount ?? $loan->principal_amount);

        return max(0, $openingPrincipal - $paid);
    }
}
