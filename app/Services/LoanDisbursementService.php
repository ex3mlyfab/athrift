<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\User;
use App\Notifications\LoanDisbursedNotification;
use Athrift\Accounting\Application\Services\AccountingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LoanDisbursementService
{
    public function __construct(
        private readonly AccountingService $accountingService
    ) {}

    /**
     * Disburse an approved loan.
     */
    public function disburse(Loan $loan, User $disbursedBy): void
    {
        if ($loan->status !== 'approved') {
            throw new \Exception('Only approved loans can be disbursed.');
        }

        DB::transaction(function () use ($loan) {
            $loan->update([
                'status' => 'active',
                'disbursed_at' => now(),
            ]);

            $loan->user->notify(new LoanDisbursedNotification($loan));

            // Generate Repayment Schedule
            $this->generateRepaymentSchedule($loan);

            // Generate Accounting Journal Entry
            $journal = JournalEntry::create([
                'reference' => 'LOAN-DISB-'.$loan->id,
                'description' => 'Loan Disbursement for '.$loan->user->name,
                'transaction_date' => now()->toDateString(),
                'status' => 'draft',
            ]);
            $journal->lines()->create([
                'account_id' => Account::where('code', '1300')->firstOrFail()->id, // Debit Loans Receivable
                'type' => 'debit',
                'amount' => $loan->principal_amount,
                'currency' => 'NGN',
                'recorded_at' => now(),
            ]);

            $creditAccountCode = $loan->loan_type === 'itemized' ? '4300' : '1000'; // Sales Revenue vs Cash in Bank

            $journal->lines()->create([
                'account_id' => Account::where('code', $creditAccountCode)->firstOrFail()->id,
                'type' => 'credit',
                'amount' => $loan->principal_amount,
                'currency' => 'NGN',
                'recorded_at' => now(),
            ]);
            $this->accountingService->postJournal($journal);
        });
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
