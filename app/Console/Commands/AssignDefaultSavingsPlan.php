<?php

namespace App\Console\Commands;

use App\Models\SavingsPlan;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:assign-default-savings-plan')]
#[Description('Assigns the default savings plan to existing members who do not have it')]
class AssignDefaultSavingsPlan extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $defaultPlan = SavingsPlan::where('is_default', true)->first();

        if (! $defaultPlan) {
            $this->error('No default savings plan found.');

            return self::FAILURE;
        }

        $members = User::where('type', 'member')
            ->whereDoesntHave('savingsAccounts', function ($query) use ($defaultPlan) {
                $query->where('savings_plan_id', $defaultPlan->id);
            })
            ->get();

        $count = 0;
        foreach ($members as $member) {
            $account = $member->savingsAccounts()->create([
                'savings_plan_id' => $defaultPlan->id,
                'balance' => 0,
                'status' => 'active',
                'maturity_date' => null,
            ]);

            $account->recurringDebits()->create([
                'amount' => 0,
                'frequency' => 'monthly',
                'next_run_date' => now()->addMonth(),
                'status' => 'active',
            ]);

            $count++;
        }

        $this->info("Assigned default savings plan to {$count} members.");

        return self::SUCCESS;
    }
}
