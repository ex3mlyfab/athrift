<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExecutiveService;
use Illuminate\Console\Command;

class ExecutivesSyncStatus extends Command
{
    protected $signature = 'executives:sync-status';

    protected $description = 'Mark active executive terms whose end date has passed as finished';

    public function handle(ExecutiveService $service): int
    {
        $finished = $service->syncExpired();

        $this->info("Marked {$finished} executive term(s) as finished.");

        return self::SUCCESS;
    }
}
