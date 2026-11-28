<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
use App\Models\User;
use App\Notifications\LoanDisbursedNotification;
use Athrift\Shared\Domain\Money;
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

    /**
     * Re-spread the outstanding balance across the unpaid instalments after
     * the loan balance changes (e.g. a sale return). Paid instalments and due
     * dates are left untouched so the payment history stays intact.
     *
     * Remaining interest stays as scheduled — a return reduces principal only,
     * mirroring how the return journal credits `loan.receivable`.
     */
    public function rebuildRemainingSchedule(Loan $loan): void
    {
        $pending = $loan->repayments()
            ->where('status', '!=', 'paid')
            ->orderBy('due_date')
            ->get();

        if ($pending->isEmpty()) {
            return;
        }

        $balanceKobo = (int) round((float) $loan->balance * 100);

        if ($balanceKobo <= 0) {
            $loan->repayments()->where('status', '!=', 'paid')->delete();

            return;
        }

        $interestPaidKobo = (int) round((float) $loan->repayments()
            ->where('status', 'paid')
            ->sum('interest_portion') * 100);

        $interestKobo = $loan->interest_upfront
            ? 0
            : max(0, (int) round((float) $loan->total_interest * 100) - $interestPaidKobo);

        $interestKobo = min($interestKobo, $balanceKobo);
        $principalKobo = $balanceKobo - $interestKobo;

        $count = $pending->count();
        $baseInterest = intdiv($interestKobo, $count);
        $basePrincipal = intdiv($principalKobo, $count);

        foreach ($pending->values() as $index => $repayment) {
            $isLast = $index === $count - 1;
            $interestPortion = $isLast ? $interestKobo : $baseInterest;
            $principalPortion = $isLast ? $principalKobo : $basePrincipal;

            $repayment->update([
                'interest_portion' => Money::ofKobo($interestPortion)->toDecimal(),
                'principal_portion' => Money::ofKobo($principalPortion)->toDecimal(),
                'amount' => Money::ofKobo($interestPortion + $principalPortion)->toDecimal(),
            ]);

            $interestKobo -= $interestPortion;
            $principalKobo -= $principalPortion;
        }
    }
}
