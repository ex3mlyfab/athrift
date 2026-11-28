<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
use App\Models\User;
use App\Models\UserSavingsAccount;

class LoanScoringService
{
    /**
     * Calculate the maximum loan amount a user is eligible for.
     * Rule: Maximum of 200% of their total active savings.
     */
    public function calculateMaxEligibleAmount(User $user): float
    {
        $totalSavings = UserSavingsAccount::where('user_id', $user->id)
            ->where('status', 'active')
            ->sum('balance');

        return (float) $totalSavings * 2;
    }

    /**
     * Check if the user meets all criteria to apply for a loan.
     *
     * @return array{0: bool, 1: string}
     */
    public function canApplyForLoan(User $user): array
    {
        $maxEligible = $this->calculateMaxEligibleAmount($user);

        if ($maxEligible <= 0) {
            return [false, 'You must have active savings to apply for a loan.'];
        }

        $hasActiveLoans = Loan::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved', 'active', 'defaulted'])
            ->exists();

        if ($hasActiveLoans) {
            return [false, 'You already have an active, pending, or defaulted loan.'];
        }

        return [true, 'Eligible'];
    }
}
