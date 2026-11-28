<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Services\LoanIssuanceService;
use Illuminate\Console\Command;

class BackfillLoanSchedules extends Command
{
    protected $signature = 'athrift:backfill-loan-schedules';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate repayment schedules for active loans that never got one';

    /**
     * Loans issued before schedules were created at approval have no repayment rows.
     */
    public function handle(LoanIssuanceService $issuance): int
    {
        $loans = Loan::query()
            ->whereIn('status', ['active', 'approved'])
            ->where('total_payable', '>', 0)
            ->whereDoesntHave('repayments')
            ->get();

        $generated = 0;

        foreach ($loans as $loan) {
            if ((int) $loan->tenure_months < 1) {
                $this->warn('Skipped loan '.$loan->id.': tenure is not set.');

                continue;
            }

            $issuance->generateRepaymentSchedule($loan);
            $generated++;
        }

        $this->info('Generated repayment schedules for '.$generated.' loans.');

        return self::SUCCESS;
    }
}
