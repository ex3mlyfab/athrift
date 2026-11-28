<?php

namespace App\Jobs;

use App\Models\RecurringDebit;
use App\Services\SavingsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessRecurringDebits implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        $savings = app(SavingsService::class);

        $debits = RecurringDebit::with('userSavingsAccount')
            ->where('status', 'active')
            ->whereDate('next_run_date', '<=', today())
            ->get();

        foreach ($debits as $debit) {
            $account = $debit->userSavingsAccount;

            if ($account->status !== 'active') {
                continue;
            }

            $runDate = $debit->next_run_date->toDateString();

            $savings->deposit(
                $account,
                (float) $debit->amount,
                'recurring:'.$debit->id.':'.$runDate,
                null,
                'recurring_debit',
            );

            // Calculate next run date
            $nextDate = match ($debit->frequency) {
                'daily' => $debit->next_run_date->addDay(),
                'weekly' => $debit->next_run_date->addWeek(),
                'monthly' => $debit->next_run_date->addMonth(),
                default => $debit->next_run_date->addMonth()
            };

            $debit->update(['next_run_date' => $nextDate]);
        }
    }
}
