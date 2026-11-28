<?php

use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc12ReconSavingsAccount(float $balance = 0): UserSavingsAccount
{
    $plan = SavingsPlan::create([
        'name' => 'Reconcile Plan',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    return UserSavingsAccount::create([
        'user_id' => User::factory()->create()->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => $balance,
    ]);
}

it('reports clean when subledgers match their control accounts', function () {
    $account = acc12ReconSavingsAccount();

    app(SavingsService::class)->deposit($account, 5000);

    $this->artisan('athrift:reconcile')
        ->expectsOutput('All control accounts reconcile.')
        ->assertExitCode(0);

    expect(ActivityLog::where('action', 'reconciliation.mismatch')->count())->toBe(0);
});

it('fails and audits when a savings balance diverges from the ledger', function () {
    $account = acc12ReconSavingsAccount();

    app(SavingsService::class)->deposit($account, 5000);
    $account->update(['balance' => 4000]);

    $this->artisan('athrift:reconcile')
        ->assertExitCode(1);

    $log = ActivityLog::where('action', 'reconciliation.mismatch')->sole();

    expect($log->new_values['module'])->toBe('savings')
        ->and($log->new_values['expected'])->toBe('4000.00')
        ->and($log->new_values['actual'])->toBe('5000.00');
});

it('fails when outstanding loan principal has no receivable balance', function () {
    Loan::factory()->create([
        'status' => 'active',
        'principal_amount' => 10000,
        'total_payable' => 10000,
        'balance' => 10000,
    ]);

    $this->artisan('athrift:reconcile', ['module' => 'loans'])
        ->assertExitCode(1);

    expect(ActivityLog::where('action', 'reconciliation.mismatch')->sole()->new_values['module'])->toBe('loans');
});

it('limits the check to the requested module', function () {
    $account = acc12ReconSavingsAccount();

    app(SavingsService::class)->deposit($account, 5000);
    $account->update(['balance' => 4000]);

    $this->artisan('athrift:reconcile', ['module' => 'inventory'])
        ->expectsOutput('All control accounts reconcile.')
        ->assertExitCode(0);

    expect(ActivityLog::count())->toBe(0);
});

it('rejects an unknown reconciliation module', function () {
    $this->artisan('athrift:reconcile', ['module' => 'crypto'])
        ->assertExitCode(1);
});
