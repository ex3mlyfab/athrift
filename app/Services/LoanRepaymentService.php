<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LoanRepayment;
use App\Models\User;
use Athrift\Accounting\Application\Services\AccountingService;
use Illuminate\Support\Facades\DB;

class LoanRepaymentService
{
    public function __construct(
        private readonly AccountingService $accountingService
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

        DB::transaction(function () use ($repayment, $loan, $paymentMethod) {
            $repayment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            // Update loan balance
            $newBalance = $loan->balance - $repayment->amount;
            $loan->update([
                'balance' => $newBalance,
            ]);

            if ($newBalance <= 0) {
                $loan->update(['status' => 'completed']);
            }

            // Generate Accounting Journal Entry
            $debitAccount = $paymentMethod === 'savings' ? '2100' : '1000';
            $journal = JournalEntry::create([
                'reference' => 'LOAN-REP-'.$repayment->id,
                'description' => 'Loan Repayment for '.$loan->user->name,
                'transaction_date' => now()->toDateString(),
                'status' => 'draft',
            ]);
            $journal->lines()->create([
                'account_id' => Account::where('code', $debitAccount)->firstOrFail()->id,
                'type' => 'debit',
                'amount' => $repayment->amount,
                'currency' => 'NGN',
                'recorded_at' => now(),
            ]);
            $journal->lines()->create([
                'account_id' => Account::where('code', '1300')->firstOrFail()->id,
                'type' => 'credit',
                'amount' => $repayment->principal_portion,
                'currency' => 'NGN',
                'recorded_at' => now(),
            ]);
            $journal->lines()->create([
                'account_id' => Account::where('code', '4000')->firstOrFail()->id,
                'type' => 'credit',
                'amount' => $repayment->interest_portion,
                'currency' => 'NGN',
                'recorded_at' => now(),
            ]);
            $this->accountingService->postJournal($journal);
        });
    }
}
