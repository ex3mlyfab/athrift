<?php

namespace App\Console\Commands;

use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('savings:credit-interest {period? : Month to accrue as YYYY-MM (defaults to last month)} {--dry-run : Preview without posting}')]
#[Description('Credit monthly savings interest from each plan rate')]
class CreditSavingsInterest extends Command
{
    /**
     * Plan rates are annual percentages; accrual is one twelfth per month.
     */
    public function handle(SavingsService $savings): int
    {
        $period = (string) ($this->argument('period') ?? now()->subMonthNoOverflow()->format('Y-m'));

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            $this->error('The period must be in YYYY-MM form.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $accounts = 0;
        $totalKobo = 0;

        UserSavingsAccount::query()
            ->where('status', 'active')
            ->with('savingsPlan')
            ->lazyById(200)
            ->each(function (UserSavingsAccount $account) use ($savings, $period, $dryRun, &$accounts, &$totalKobo): void {
                $rate = (float) $account->savingsPlan->interest_rate;
                $balanceKobo = (int) round((float) $account->balance * 100);

                if ($rate <= 0 || $balanceKobo <= 0) {
                    return;
                }

                $interestKobo = (int) round($balanceKobo * $rate / 100 / 12);

                if ($interestKobo <= 0) {
                    return;
                }

                if (! $dryRun) {
                    $savings->creditInterest(
                        $account,
                        $interestKobo / 100,
                        'savings.interest:'.$period.':'.$account->id,
                    );
                }

                $accounts++;
                $totalKobo += $interestKobo;
            });

        $verb = $dryRun ? 'Would credit' : 'Credited';

        $this->info(sprintf(
            '%s ₦%s of interest across %d account(s) for %s.',
            $verb,
            number_format($totalKobo / 100, 2),
            $accounts,
            $period,
        ));

        return self::SUCCESS;
    }
}
