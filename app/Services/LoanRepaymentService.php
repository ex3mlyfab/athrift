<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Facades\DB;

class LoanRepaymentService
{
    public const PAYMENT_METHODS = ['bank_transfer', 'cash', 'savings', 'tscc'];

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly SavingsService $savings,
        private readonly LoanIssuanceService $issuance,
    ) {}

    /**
     * Confirm a scheduled repayment.
     *
     * Savings-funded repayments debit the member's accounts first so the
     * savings subledger and the general ledger stay in agreement; the
     * repayment itself is then a cash movement.
     */
    public function repay(LoanRepayment $repayment, User $processedBy, string $paymentMethod = 'bank_transfer'): void
    {
        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new DomainException('Choose a valid repayment method.');
        }

        DB::transaction(function () use ($repayment, $processedBy, $paymentMethod): void {
            $locked = LoanRepayment::query()->whereKey($repayment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                throw new DomainException('This repayment is already marked as paid.');
            }

            $locked->loadMissing('loan.user');

            if ($paymentMethod === 'savings') {
                $this->withdrawFromSavings(
                    $locked->loan->user,
                    (float) $locked->amount,
                    'loan.repayment.withdrawal:'.$locked->id,
                    (string) $processedBy->id,
                );
            }

            $locked->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            $this->settle($locked, $paymentMethod, $processedBy->id);
        });
    }

    /**
     * Settle a loan ahead of its schedule in a single receipt.
     *
     * The full outstanding balance is collected at once with no early-settlement
     * rebate — remaining scheduled interest included, because flat interest is
     * contractual and recognises as it is paid. The unpaid instalments are
     * replaced by one payoff row so the schedule stops showing amounts that can
     * never fall due, which also closes rows left behind when earlier payments
     * were made out of order. Repeating the call after a completed payoff is a
     * no-op.
     */
    public function payOff(Loan $loan, User $processedBy, string $paymentMethod = 'bank_transfer'): void
    {
        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new DomainException('Choose a valid repayment method.');
        }

        DB::transaction(function () use ($loan, $processedBy, $paymentMethod): void {
            $locked = Loan::query()->whereKey($loan->getKey())->lockForUpdate()->firstOrFail();
            $locked->loadMissing('user');

            if ($locked->repayments()->where('idempotency_key', $this->payoffKey($locked->id))->exists()) {
                return;
            }

            if ($locked->status !== 'active') {
                throw new DomainException('Only an active loan can be settled early.');
            }

            $balanceKobo = (int) round((float) $locked->balance * 100);

            if ($balanceKobo <= 0) {
                throw new DomainException('This loan has already been settled.');
            }

            $pending = $locked->repayments()
                ->where('status', '!=', 'paid')
                ->orderBy('due_date')
                ->orderBy('id')
                ->get();

            if ($pending->isEmpty()) {
                throw new DomainException('This loan has no outstanding instalments to settle.');
            }

            $scheduledInterestKobo = $pending->sum(
                fn (LoanRepayment $repayment): int => Money::ofNaira((string) $repayment->interest_portion)->amountInKobo,
            );
            $interestKobo = min($scheduledInterestKobo, $balanceKobo);
            $principalKobo = $balanceKobo - $interestKobo;

            if ($paymentMethod === 'savings') {
                $this->withdrawFromSavings(
                    $locked->user,
                    $balanceKobo / 100,
                    'loan.payoff.withdrawal:'.$locked->id,
                    (string) $processedBy->id,
                );
            }

            $payoff = $locked->repayments()->create([
                'amount' => Money::ofKobo($balanceKobo)->toDecimal(),
                'principal_portion' => Money::ofKobo($principalKobo)->toDecimal(),
                'interest_portion' => Money::ofKobo($interestKobo)->toDecimal(),
                'due_date' => now()->toDateString(),
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
                'idempotency_key' => $this->payoffKey($locked->id),
            ]);

            $locked->repayments()
                ->where('status', '!=', 'paid')
                ->whereKeyNot($payoff->getKey())
                ->delete();

            $this->settle($payoff, $paymentMethod, $processedBy->id);
        });
    }

    /**
     * Apply an already-paid repayment to the loan balance and post the ledger.
     *
     * Shared by admin confirmations and the TSCC upload job so every channel
     * relieves loan.receivable and recognises interest the same way. The
     * payment is treated as received in cash: savings-funded repayments have
     * already been withdrawn into cash by repay().
     */
    public function settle(LoanRepayment $repayment, string $paymentMethod, int|string|null $actorId): void
    {
        DB::transaction(function () use ($repayment, $paymentMethod, $actorId): void {
            $loan = Loan::query()->whereKey($repayment->loan_id)->lockForUpdate()->firstOrFail();
            $loan->loadMissing('user');

            $amount = (float) $repayment->amount;

            if ($amount <= 0) {
                throw new DomainException('The repayment amount must be greater than zero.');
            }

            $newBalance = round((float) $loan->balance - $amount, 2);

            $loan->update([
                'balance' => max(0.0, $newBalance),
            ]);

            if ($newBalance <= 0) {
                $loan->update(['status' => 'completed']);
            }

            // A payment made out of order, or one that settled an amount no
            // instalment matched, moves the balance without moving the rows;
            // re-spread so the unpaid instalments keep summing to the balance.
            $this->issuance->rebuildRemainingSchedule($loan);

            $principal = (float) $repayment->principal_portion;
            $interest = (float) $repayment->interest_portion;

            if ($principal <= 0 && $interest <= 0) {
                $principal = $amount;
            }

            $lines = [
                JournalLine::debit('cash.bank', Money::ofNaira($amount)->toDecimal(), null, 'Loan repayment'),
            ];

            if ($principal > 0) {
                $lines[] = JournalLine::credit(
                    'loan.receivable',
                    Money::ofNaira($principal)->toDecimal(),
                    $loan->user_id,
                    'Loan principal',
                );
            }

            if ($interest > 0) {
                $lines[] = JournalLine::credit(
                    'revenue.loan_interest',
                    Money::ofNaira($interest)->toDecimal(),
                    $loan->user_id,
                    'Loan interest',
                );
            }

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Loan repayment for '.$loan->user->name.' ('.$paymentMethod.')',
                lines: $lines,
                idempotencyKey: 'loan.repayment:'.$repayment->id,
                source: $repayment,
                actorId: $actorId,
            ));
        });
    }

    private function payoffKey(string $loanId): string
    {
        return 'loan.payoff:'.$loanId;
    }

    /**
     * Debit the member's savings accounts, oldest first, until the amount is
     * covered. Every withdrawal posts its own savings journal and updates the
     * subledger so reconciliation stays exact.
     */
    private function withdrawFromSavings(User $member, float $amount, string $idempotencyKey, ?string $actorId): void
    {
        $remainingKobo = Money::ofNaira($amount)->amountInKobo;

        $accounts = $member->savingsAccounts()
            ->where('status', 'active')
            ->with('savingsPlan')
            ->orderBy('id')
            ->get();

        foreach ($accounts as $account) {
            $availableKobo = (int) round((float) $account->balance * 100)
                - (int) round((float) $account->savingsPlan->minimum_balance * 100);

            if ($availableKobo <= 0) {
                continue;
            }

            $takeKobo = min($availableKobo, $remainingKobo);

            $this->savings->withdraw(
                $account,
                $takeKobo / 100,
                $idempotencyKey.':'.$account->id,
                $actorId,
            );

            $remainingKobo -= $takeKobo;

            if ($remainingKobo <= 0) {
                return;
            }
        }

        if ($remainingKobo > 0) {
            throw new DomainException('Insufficient savings balance to settle this repayment.');
        }
    }
}
