<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
use App\Models\User;
use App\Notifications\LoanDisbursedNotification;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Activates a loan: records who approved it and builds the amortisation schedule.
 *
 * Sale-linked loans do not post a disbursement journal here — the sale posting
 * already debits `loan.receivable` and credits revenue.
 */
class LoanIssuanceService
{
    public function activate(Loan $loan, User $approver): Loan
    {
        if (! in_array($loan->status, ['pending', 'approved'], true)) {
            throw new DomainException('Only pending or approved loans can be activated.');
        }

        $loan->update([
            'status' => 'active',
            'approved_by_id' => $loan->approved_by_id ?? $approver->id,
            'approved_at' => $loan->approved_at ?? now(),
            'disbursed_at' => $loan->disbursed_at ?? now(),
        ]);

        $this->generateRepaymentSchedule($loan);

        DB::afterCommit(fn () => $loan->user->notify(new LoanDisbursedNotification($loan)));

        return $loan;
    }

    /**
     * Build the monthly schedule once; re-running is a no-op.
     */
    public function generateRepaymentSchedule(Loan $loan): void
    {
        if ($loan->repayments()->exists()) {
            return;
        }

        $tenure = (int) $loan->tenure_months;

        if ($tenure < 1) {
            throw new DomainException('The loan tenure must be at least one month.');
        }

        $principal = round((float) $loan->principal_amount, 2);
        $interest = $loan->interest_upfront ? 0.0 : round((float) $loan->total_interest, 2);
        $monthlyPrincipal = round($principal / $tenure, 2);
        $monthlyInterest = round($interest / $tenure, 2);
        $startDate = Carbon::parse($loan->disbursed_at ?? now());

        $principalRemaining = $principal;
        $interestRemaining = $interest;

        for ($i = 1; $i <= $tenure; $i++) {
            // The final instalment absorbs the rounding remainder so the
            // schedule always sums exactly to principal + interest.
            $isLast = $i === $tenure;
            $principalPortion = $isLast ? $principalRemaining : $monthlyPrincipal;
            $interestPortion = $isLast ? $interestRemaining : $monthlyInterest;

            $loan->repayments()->create([
                'amount' => round($principalPortion + $interestPortion, 2),
                'principal_portion' => $principalPortion,
                'interest_portion' => $interestPortion,
                'due_date' => $startDate->copy()->addMonthsNoOverflow($i),
                'status' => 'pending',
            ]);

            $principalRemaining = round($principalRemaining - $principalPortion, 2);
            $interestRemaining = round($interestRemaining - $interestPortion, 2);
        }
    }
}
