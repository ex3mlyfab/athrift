<?php

namespace App\Jobs;

use App\Models\RecurringDebit;
use App\Models\SavingsContribution;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class ProcessRecurringDebits implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        $debits = RecurringDebit::with('userSavingsAccount')
            ->where('status', 'active')
            ->whereDate('next_run_date', '<=', today())
            ->get();

        foreach ($debits as $debit) {
            $account = $debit->userSavingsAccount;

            if ($account->status !== 'active') {
                continue;
            }

            // Simulate wallet deduction / direct deposit
            SavingsContribution::create([
                'user_savings_account_id' => $account->id,
                'amount' => $debit->amount,
                'type' => 'deposit',
                'status' => 'completed',
                'reference' => 'REC-'.strtoupper(Str::random(8)),
            ]);

            $account->increment('balance', $debit->amount);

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
