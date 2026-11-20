<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\FiscalPeriod;
use Illuminate\Database\Seeder;

/**
 * Ensures an open fiscal period exists for the current and next month.
 *
 * Idempotent: existing periods are left untouched.
 */
final class FiscalPeriodSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([0, 1] as $offset) {
            $start = now()->startOfMonth()->addMonthsNoOverflow($offset);

            FiscalPeriod::firstOrCreate(
                ['name' => $start->format('Y-m')],
                [
                    'starts_on' => $start->copy()->startOfMonth()->toDateString(),
                    'ends_on' => $start->copy()->endOfMonth()->toDateString(),
                    'status' => 'open',
                ],
            );
        }

        $this->command?->info('Fiscal periods seeded for the current and next month.');
    }
}
