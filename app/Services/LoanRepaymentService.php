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
