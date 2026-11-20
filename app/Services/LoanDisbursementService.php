<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Loan;
use App\Models\User;
use App\Notifications\LoanDisbursedNotification;
use Athrift\Shared\Domain\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LoanDisbursementService
{
    public function __construct(
        private readonly LedgerService $ledger
    ) {}

    /**
     * Disburse an approved loan.
     */
    public function disburse(Loan $loan, User $disbursedBy): void
    {
        if ($loan->status !== 'approved') {
            throw new \Exception('Only approved loans can be disbursed.');
        }

        DB::transaction(function () use ($loan, $disbursedBy) {
            $loan->update([
                'status' => 'active',
                'disbursed_at' => now(),
            ]);

            $loan->user->notify(new LoanDisbursedNotification($loan));

            // Generate Repayment Schedule
            $this->generateRepaymentSchedule($loan);

            $amount = Money::ofNaira((float) $loan->principal_amount)->toDecimal();
            $creditPurpose = $loan->loan_type === 'itemized' ? 'revenue.sales' : 'cash.bank';

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Loan disbursement for '.$loan->user->name,
                lines: [
                    JournalLine::debit('loan.receivable', $amount, $loan->user_id, 'Loan principal'),
                    JournalLine::credit($creditPurpose, $amount, $loan->user_id, 'Loan disbursement'),
                ],
                idempotencyKey: 'loan.disbursement:'.$loan->id,
                source: $loan,
                actorId: $disbursedBy->id,
            ));

            $this->collectProcessingFee($loan, $disbursedBy);
        });
    }

    /**
     * Recognise a product processing fee. Cash loans are netted from the
     * disbursement; itemized loans carry the fee as a member receivable.
     */
    private function collectProcessingFee(Loan $loan, User $actor): void
    {
        $fee = (float) ($loan->product?->processing_fee ?? 0);

        if ($fee <= 0) {
            return;
        }

        $money = Money::ofNaira($fee)->toDecimal();
        $collected = $loan->loan_type !== 'itemized';

        $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Loan processing fee for '.$loan->user->name,
            lines: [
                JournalLine::debit(
                    $collected ? 'cash.bank' : 'receivable.members',
                    $money,
                    $collected ? null : $loan->user_id,
                    'Loan processing fee',
                ),
                JournalLine::credit('revenue.fees', $money, null, 'Loan processing fee'),
            ],
            idempotencyKey: 'loan.processing_fee:'.$loan->id,
            source: $loan,
            actorId: $actor->id,
        ));
    }

    private function generateRepaymentSchedule(Loan $loan): void
    {
        $tenure = $loan->tenure_months;
        $monthlyPrincipal = $loan->principal_amount / $tenure;
        $monthlyInterest = $loan->total_interest / $tenure;
        $monthlyTotal = $monthlyPrincipal + $monthlyInterest;

        $startDate = Carbon::parse($loan->disbursed_at ?? now());

        for ($i = 1; $i <= $tenure; $i++) {
            $dueDate = $startDate->copy()->addMonthsNoOverflow($i);

            $loan->repayments()->create([
                'amount' => $monthlyTotal,
                'principal_portion' => $monthlyPrincipal,
                'interest_portion' => $monthlyInterest,
                'due_date' => $dueDate,
                'status' => 'pending',
            ]);
        }
    }
}
