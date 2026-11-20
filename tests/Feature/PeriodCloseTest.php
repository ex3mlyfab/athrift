<?php

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Role;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc12ClosePost(string $key, array $lines, mixed $date = null): JournalEntry
{
    return app(LedgerService::class)->post(new JournalPayload(
        date: $date ?? now(),
        memo: 'Close test '.$key,
        lines: $lines,
        idempotencyKey: $key,
    ));
}

function acc12CloseLine(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

function acc12OpenPeriod(): FiscalPeriod
{
    return FiscalPeriod::query()->where('status', 'open')->orderByDesc('starts_on')->firstOrFail();
}

function acc12SuperAdmin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'super_admin')->firstOrFail());

    return $admin;
}

it('closes a balanced period, audits it, and opens the next period', function () {
    $period = acc12OpenPeriod();

    acc12ClosePost('closing-capital', [
        JournalLine::debit('cash.bank', '1000'),
        JournalLine::credit('equity.share_capital', '1000'),
    ]);

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(0);

    $period->refresh();

    expect($period->status)->toBe('closed')
        ->and($period->closed_at)->not->toBeNull()
        ->and(ActivityLog::where('action', 'accounting.period.closed')->count())->toBe(1)
        ->and(FiscalPeriod::where('name', $period->ends_on->copy()->addDay()->format('Y-m'))->where('status', 'open')->exists())->toBeTrue();
});

it('refuses to close a period that contains drafts', function () {
    $period = acc12OpenPeriod();

    JournalEntry::create([
        'reference' => 'JE-DRAFT-12',
        'description' => 'Unposted draft',
        'transaction_date' => now()->toDateString(),
        'status' => 'draft',
        'fiscal_period_id' => $period->id,
    ]);

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(1);

    expect($period->refresh()->status)->toBe('open')
        ->and(ActivityLog::where('action', 'accounting.period.closed')->count())->toBe(0);
});

it('refuses to close when reconciliation fails and changes nothing', function () {
    $period = acc12OpenPeriod();

    $plan = SavingsPlan::create([
        'name' => 'Close Mismatch Plan',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    UserSavingsAccount::create([
        'user_id' => User::factory()->create()->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 5000,
    ]);

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(1);

    expect($period->refresh()->status)->toBe('open')
        ->and($period->closed_at)->toBeNull()
        ->and(ActivityLog::where('action', 'accounting.period.closed')->count())->toBe(0)
        ->and(ActivityLog::where('action', 'reconciliation.mismatch')->count())->toBe(1)
        ->and(FiscalPeriod::where('name', $period->ends_on->copy()->addDay()->format('Y-m'))->exists())->toBeFalse();
});

it('posts a year-end closing entry that clears profit and loss into retained earnings', function () {
    $start = now()->startOfYear()->addMonths(11);
    $period = FiscalPeriod::where('name', $start->format('Y-m'))->first()
        ?? FiscalPeriod::create([
            'name' => $start->format('Y-m'),
            'starts_on' => $start,
            'ends_on' => $start->copy()->endOfMonth(),
            'status' => 'open',
        ]);

    $date = $start->copy()->addDays(14);

    acc12ClosePost('year-revenue', [
        JournalLine::debit('cash.bank', '10000'),
        JournalLine::credit('revenue.sales', '10000'),
    ], $date);

    acc12ClosePost('year-expense', [
        JournalLine::debit('expense.admin', '4000'),
        JournalLine::credit('cash.bank', '4000'),
    ], $date);

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(0);

    $journal = JournalEntry::where('idempotency_key', 'year_end.close:'.$period->id)->firstOrFail();

    expect(acc12CloseLine($journal, '4300')->type)->toBe('debit')
        ->and((string) acc12CloseLine($journal, '4300')->amount)->toBe('10000.0000')
        ->and(acc12CloseLine($journal, '5000')->type)->toBe('credit')
        ->and(acc12CloseLine($journal, '3100')->type)->toBe('credit')
        ->and((string) acc12CloseLine($journal, '3100')->amount)->toBe('6000.0000')
        ->and(app(LedgerService::class)->balance('revenue.sales'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('expense.admin'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('equity.retained'))->toBe('6000.00');

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(0);

    expect(JournalEntry::where('idempotency_key', 'year_end.close:'.$period->id)->count())->toBe(1);
});

it('reopens a closed period for a super admin and audits the action', function () {
    $period = acc12OpenPeriod();

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(0);

    $admin = acc12SuperAdmin();

    $this->artisan('athrift:accounting:open', [
        'period' => $period->name,
        '--user' => $admin->id,
    ])->assertExitCode(0);

    expect($period->refresh()->status)->toBe('open')
        ->and($period->closed_at)->toBeNull()
        ->and(ActivityLog::where('action', 'accounting.period.reopened')->count())->toBe(1);
});

it('blocks reopening for a user who is not a super admin', function () {
    $period = acc12OpenPeriod();

    $this->artisan('athrift:accounting:close', ['period' => $period->name])
        ->assertExitCode(0);

    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());

    $this->artisan('athrift:accounting:open', [
        'period' => $period->name,
        '--user' => $admin->id,
    ])->assertExitCode(1);

    expect($period->refresh()->status)->toBe('closed')
        ->and(ActivityLog::where('action', 'accounting.period.reopened')->count())->toBe(0);
});
