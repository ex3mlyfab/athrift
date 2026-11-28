<?php

use App\Accounting\LedgerService;
use App\Jobs\ProcessRecurringDebits;
use App\Models\JournalEntry;
use App\Models\RecurringDebit;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc06RecurringFixture(): array
{
    $member = User::factory()->create(['type' => 'member']);

    $plan = SavingsPlan::create([
        'name' => 'Recurring Plan',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 0,
    ]);

    $debit = RecurringDebit::create([
        'user_savings_account_id' => $account->id,
        'amount' => 1000,
        'frequency' => 'daily',
        'next_run_date' => today(),
        'status' => 'active',
    ]);

    return [$member, $account, $debit];
}

it('processes due recurring debits and posts the recurring event', function () {
    [$member, $account, $debit] = acc06RecurringFixture();

    (new ProcessRecurringDebits)->handle();

    $contribution = SavingsContribution::sole();

    expect($contribution->type)->toBe('deposit')
        ->and((float) $account->fresh()->balance)->toBe(1000.0)
        ->and($debit->fresh()->next_run_date->isTomorrow())->toBeTrue()
        ->and(JournalEntry::where('idempotency_key', 'savings.recurring_debit:'.$contribution->id)->exists())->toBeTrue()
        ->and(app(LedgerService::class)->memberBalance($member->id, 'savings.control'))->toBe('1000.00');
});

it('does not duplicate a recurring debit when the job is replayed', function () {
    [, $account, $debit] = acc06RecurringFixture();

    (new ProcessRecurringDebits)->handle();

    $debit->update(['next_run_date' => today()]);

    (new ProcessRecurringDebits)->handle();

    expect(SavingsContribution::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1)
        ->and((float) $account->fresh()->balance)->toBe(1000.0);
});

it('skips recurring debits for accounts that are not active', function () {
    [, $account, $debit] = acc06RecurringFixture();

    $account->update(['status' => 'closed']);

    (new ProcessRecurringDebits)->handle();

    expect(SavingsContribution::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and($debit->fresh()->next_run_date->isToday())->toBeTrue();
});
