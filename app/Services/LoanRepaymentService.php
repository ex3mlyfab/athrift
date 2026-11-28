<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\LoanRepayment;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;

class LoanRepaymentService
{
    public function __construct(
        private readonly LedgerService $ledger
    ) {}

    /**
     * Process a loan repayment.
     */
    public function repay(LoanRepayment $repayment, User $processedBy, string $paymentMethod = 'bank_transfer'): void
    {
        if ($repayment->status === 'paid') {
            throw new \Exception('This repayment is already marked as paid.');
        }

        $loan = $repayment->loan;

        DB::transaction(function () use ($repayment, $loan, $paymentMethod, $processedBy) {
            $repayment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            // Update loan balance
            $newBalance = (float) $loan->balance - (float) $repayment->amount;
            $loan->update([
                'balance' => $newBalance,
            ]);

            if ($newBalance <= 0) {
                $loan->update(['status' => 'completed']);
            }

            $principal = (float) $repayment->principal_portion;
            $interest = (float) $repayment->interest_portion;

            if ($principal <= 0 && $interest <= 0) {
                $principal = (float) $repayment->amount;
            }

            $lines = [];

            if ($principal > 0) {
                $lines[] = JournalLine::credit(
                    'loan.receivable',
                    Money::ofNaira($principal)->toDecimal(),
                    $loan->user_id,
                    'Loan principal'
                );
            }

            if ($interest > 0) {
                $lines[] = JournalLine::credit(
                    'revenue.loan_interest',
                    Money::ofNaira($interest)->toDecimal(),
                    $loan->user_id,
                    'Loan interest'
                );
            }

            if ($lines !== []) {
                $fromSavings = in_array($paymentMethod, ['savings', 'tscc'], true);

                array_unshift($lines, JournalLine::debit(
                    $fromSavings ? 'savings.control' : 'cash.bank',
                    Money::ofNaira((float) $repayment->amount)->toDecimal(),
                    $fromSavings ? $loan->user_id : null,
                    'Loan repayment'
                ));

                $this->ledger->post(new JournalPayload(
                    date: now(),
                    memo: 'Loan repayment for '.$loan->user->name,
                    lines: $lines,
                    idempotencyKey: 'loan.repayment:'.$repayment->id,
                    source: $repayment,
                    actorId: $processedBy->id,
                ));
            }
        });
    }
}
