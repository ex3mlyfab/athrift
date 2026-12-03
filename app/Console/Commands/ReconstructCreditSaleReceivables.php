<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sale;
use App\Services\CreditSaleReceivableReconstructor;
use Athrift\Shared\Domain\Money;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('athrift:reconstruct-credit-sale-receivables {--sale= : Limit reconstruction to one sale ID} {--apply : Write reconstructed receivables}')]
#[Description('Reconstruct missing sale-level member receivables from the ledger')]
class ReconstructCreditSaleReceivables extends Command
{
    public function handle(CreditSaleReceivableReconstructor $reconstructor): int
    {
        $apply = (bool) $this->option('apply');
        $saleId = $this->option('sale');

        if ($saleId !== null && trim((string) $saleId) === '') {
            $this->error('The --sale option requires a sale ID.');

            return self::FAILURE;
        }

        $lock = null;

        if ($apply) {
            $lock = Cache::lock('athrift:reconstruct-credit-sale-receivables', 900);

            if (! $lock->get()) {
                $this->error('Another receivable reconstruction is already running.');

                return self::FAILURE;
            }
        }

        try {
            $query = Sale::query()
                ->where('sale_type', 'CREDIT')
                ->whereNotNull('member_id')
                ->whereDoesntHave('creditSaleReceivable')
                ->orderBy('id');

            if ($saleId !== null) {
                $query->whereKey((string) $saleId);
            }

            $plans = [];

            $query->chunkById(200, function ($sales) use ($reconstructor, &$plans): void {
                foreach ($sales as $sale) {
                    $plans[] = $reconstructor->inspect($sale);
                }
            });

            if ($apply) {
                $conflicts = array_filter($plans, fn (array $plan): bool => $plan['status'] === 'conflict');

                if ($conflicts !== []) {
                    foreach ($conflicts as $plan) {
                        $this->error($plan['sale_id'].': '.$plan['message']);
                    }

                    $this->error('Preflight found conflicts. No sales were changed.');

                    return self::FAILURE;
                }
            }

            $ready = 0;
            $applied = 0;
            $skipped = 0;
            $conflicts = 0;

            foreach ($plans as $plan) {
                if ($apply && $plan['status'] === 'ready') {
                    $sale = Sale::query()->findOrFail($plan['sale_id']);
                    $plan = $reconstructor->reconstruct($sale);
                }

                if ($plan['status'] === 'conflict') {
                    $conflicts++;
                    $this->error($plan['sale_id'].': '.$plan['message']);

                    continue;
                }

                if ($plan['status'] === 'skipped') {
                    $skipped++;
                    $this->line('Skipped '.$plan['sale_id'].': '.$plan['message']);

                    continue;
                }

                if ($plan['status'] === 'ready') {
                    $ready++;
                    $this->line(sprintf(
                        'Ready %s — charge %s, settled %s, outstanding %s, reclassify %s',
                        $plan['sale_id'],
                        $this->money($plan['charge_kobo']),
                        $this->money($plan['settled_kobo']),
                        $this->money($plan['outstanding_kobo']),
                        $this->money($plan['reclassify_kobo']),
                    ));

                    continue;
                }

                $applied++;
                $this->info(sprintf(
                    'Applied %s — outstanding %s, opening reduced %s, control gap consumed %s',
                    $plan['sale_id'],
                    $this->money($plan['outstanding_kobo']),
                    $this->money($plan['opening_reduced_kobo']),
                    $this->money($plan['gap_consumed_kobo']),
                ));
            }

            if ($plans === []) {
                $this->info('No missing sale-level receivables were found.');
            } elseif ($apply) {
                $this->info(sprintf('Reconstruction complete: %d applied, %d skipped, %d conflicts.', $applied, $skipped, $conflicts));
            } else {
                $this->info(sprintf('Dry run complete: %d ready, %d skipped, %d conflicts. No records were written.', $ready, $skipped, $conflicts));
                $this->line('Run again with --apply to write these reconstructions.');
            }

            return $conflicts > 0 ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock?->release();
        }
    }

    private function money(int $kobo): string
    {
        return Money::ofKobo($kobo)->toDisplay();
    }
}
