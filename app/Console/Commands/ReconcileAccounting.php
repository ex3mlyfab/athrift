<?php

namespace App\Console\Commands;

use App\Services\ReconciliationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('athrift:reconcile {module? : savings, loans, inventory, dividends or shares}')]
#[Description('Compare accounting control accounts against their subledgers')]
class ReconcileAccounting extends Command
{
    public function handle(ReconciliationService $reconciliation): int
    {
        $module = $this->argument('module');

        if ($module !== null && ! in_array($module, ReconciliationService::MODULES, true)) {
            $this->error('Unknown module ['.$module.']. Expected one of: '.implode(', ', ReconciliationService::MODULES).'.');

            return self::FAILURE;
        }

        $mismatches = $reconciliation->check($module);

        if ($mismatches === []) {
            $this->info('All control accounts reconcile.');

            return self::SUCCESS;
        }

        $this->table(
            ['Module', 'Subject', 'Expected', 'Actual', 'Difference'],
            array_map(fn (array $row): array => [
                $row['module'],
                $row['subject'],
                $row['expected'],
                $row['actual'],
                $row['difference'],
            ], $mismatches),
        );

        $reconciliation->record($mismatches);

        $this->error(count($mismatches).' reconciliation mismatch(es) found.');

        return self::FAILURE;
    }
}
