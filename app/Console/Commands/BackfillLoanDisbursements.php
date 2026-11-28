<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\LoanDisbursement;
use Athrift\Shared\Domain\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class BackfillLoanDisbursements extends Command
{
    protected $signature = 'loans:backfill-disbursements {--dry-run : Report what would be created without writing}';

    protected $description = 'Create completed disbursement records for historical cash loans';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $created = 0;
        $skipped = 0;

        Loan::query()
            ->where('loan_type', 'cash')
            ->whereNotNull('disbursed_at')
            ->whereDoesntHave('disbursement')
            ->with('product')
            ->chunkById(200, function ($loans) use ($dryRun, &$created, &$skipped): void {
                foreach ($loans as $loan) {
                    if ($loan->disbursement()->exists()) {
                        $skipped++;

                        continue;
                    }

                    $gross = Money::ofNaira((float) $loan->principal_amount);
                    $fee = Money::ofNaira((float) ($loan->product->processing_fee ?? 0));
                    $netKobo = max(0, $gross->amountInKobo - $fee->amountInKobo);

                    if ($dryRun) {
                        $this->line("Would create disbursement for loan {$loan->id} (net ".Money::ofKobo($netKobo)->toDisplay().').');
                        $created++;

                        continue;
                    }

                    LoanDisbursement::create([
                        'loan_id' => $loan->id,
                        'reference' => 'LD-'.Str::ulid(),
                        'status' => LoanDisbursement::STATUS_COMPLETED,
                        'gross_amount' => $gross->toDecimal(),
                        'flat_interest' => Money::zero()->toDecimal(),
                        'processing_fee' => $fee->toDecimal(),
                        'net_amount' => Money::ofKobo($netKobo)->toDecimal(),
                        'bank_name' => $loan->payout_bank_name,
                        'account_name' => $loan->payout_account_name,
                        'account_number' => $loan->payout_account_number,
                        'prepared_by_id' => $loan->approved_by_id,
                        'prepared_at' => $loan->approved_at,
                        'completed_by_id' => $loan->approved_by_id,
                        'completed_at' => $loan->disbursed_at,
                    ]);

                    $created++;
                }
            });

        $verb = $dryRun ? 'Would create' : 'Created';
        $this->info("{$verb} {$created} disbursement record(s); skipped {$skipped}.");

        if ($dryRun) {
            $this->comment('Dry run: no records were written.');
        }

        return self::SUCCESS;
    }
}
