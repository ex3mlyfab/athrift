<?php

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountingReportService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc11Post(string $key, array $lines, mixed $date = null): JournalEntry
{
    return app(LedgerService::class)->post(new JournalPayload(
        date: $date ?? now(),
        memo: 'Test entry '.$key,
        lines: $lines,
        idempotencyKey: $key,
    ));
}

function acc11CashSale(string $key, float $amount, ?string $memberId = null, mixed $date = null): JournalEntry
{
    $value = (string) $amount;

    return acc11Post($key, [
        JournalLine::debit('cash.bank', $value, $memberId),
        JournalLine::credit('revenue.sales', $value, $memberId),
    ], $date);
}

function acc11PreviousPeriod(): FiscalPeriod
{
    return FiscalPeriod::create([
        'name' => now()->subMonth()->format('Y-m'),
        'starts_on' => now()->subMonth()->startOfMonth(),
        'ends_on' => now()->subMonth()->endOfMonth(),
        'status' => 'open',
    ]);
}

function acc11AdminWithRole(string $role): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $admin;
}

it('excludes draft journals from every report', function () {
    acc11CashSale('sale-posted', 4000);
    $draft = acc11Post('sale-draft', [
        JournalLine::debit('expense.cogs', '3000'),
        JournalLine::credit('inventory', '3000'),
    ]);
    $draft->update(['status' => 'draft']);

    $report = app(AccountingReportService::class);

    $trial = $report->trialBalance(now()->startOfMonth()->toDateString(), now()->toDateString());

    expect($trial['accounts'])->toHaveCount(2)
        ->and(collect($trial['accounts'])->pluck('code')->sort()->values()->all())->toBe(['1000', '4300'])
        ->and($trial['totals']['debit'])->toBe('4000.00')
        ->and($trial['totals']['credit'])->toBe('4000.00');

    $income = $report->incomeStatement(now()->startOfMonth()->toDateString(), now()->toDateString());

    expect($income['total_revenue'])->toBe('4000.00')
        ->and($income['total_expense'])->toBe('0.00')
        ->and($income['net_income'])->toBe('4000.00');
});

it('carries opening balances and balances the trial balance totals', function () {
    acc11PreviousPeriod();

    acc11Post('capital-opening', [
        JournalLine::debit('cash.bank', '1000'),
        JournalLine::credit('equity.share_capital', '1000'),
    ], now()->subMonth()->startOfMonth()->addDays(2));

    acc11Post('admin-expense', [
        JournalLine::debit('expense.admin', '200'),
        JournalLine::credit('cash.bank', '200'),
    ]);

    $report = app(AccountingReportService::class)->trialBalance(
        now()->startOfMonth()->toDateString(),
        now()->toDateString(),
    );

    $rows = collect($report['accounts'])->keyBy('code');

    expect($rows['1000']['opening'])->toBe('1000.00')
        ->and($rows['1000']['credit'])->toBe('200.00')
        ->and($rows['1000']['closing'])->toBe('800.00')
        ->and($rows['3000']['opening'])->toBe('1000.00')
        ->and($rows['5000']['debit'])->toBe('200.00')
        ->and($report['totals']['opening'])->toBe('0.00')
        ->and($report['totals']['debit'])->toBe($report['totals']['credit'])
        ->and($report['totals']['closing'])->toBe('0.00');
});

it('produces an income statement with a comparative previous period', function () {
    acc11PreviousPeriod();
    acc11CashSale('prior-revenue', 5000, null, now()->startOfMonth()->subDay());

    acc11CashSale('current-revenue', 4000);
    acc11Post('current-expense', [
        JournalLine::debit('expense.admin', '1000'),
        JournalLine::credit('cash.bank', '1000'),
    ]);

    $report = app(AccountingReportService::class)->incomeStatement(
        now()->startOfMonth()->toDateString(),
        now()->toDateString(),
    );

    expect($report['total_revenue'])->toBe('4000.00')
        ->and($report['total_expense'])->toBe('1000.00')
        ->and($report['net_income'])->toBe('3000.00')
        ->and($report['comparative']['total_revenue'])->toBe('5000.00')
        ->and($report['comparative']['net_income'])->toBe('5000.00');
});

it('balances the balance sheet including current net income', function () {
    acc11Post('share-capital', [
        JournalLine::debit('cash.bank', '10000'),
        JournalLine::credit('equity.share_capital', '10000'),
    ]);
    acc11CashSale('balance-sale', 4000);
    acc11Post('balance-expense', [
        JournalLine::debit('expense.admin', '1000'),
        JournalLine::credit('cash.bank', '1000'),
    ]);

    $report = app(AccountingReportService::class)->balanceSheet(now()->toDateString());

    expect($report['balanced'])->toBeTrue()
        ->and($report['total_assets'])->toBe('13000.00')
        ->and($report['total_equity'])->toBe('13000.00')
        ->and(collect($report['equity'])->pluck('name'))->toContain('Current Period Net Income');
});

it('filters the ledger by account and member', function () {
    $first = User::factory()->create(['first_name' => 'Ada', 'last_name' => 'Obi']);
    $second = User::factory()->create();

    acc11CashSale('member-a', 1000, $first->id);
    acc11CashSale('member-b', 2000, $second->id);

    $revenue = Account::where('code', '4300')->firstOrFail();

    $lines = app(AccountingReportService::class)->ledger([
        'account_id' => $revenue->id,
        'member_id' => $first->id,
    ]);

    expect($lines)->toHaveCount(1)
        ->and($lines[0]['member'])->toBe('Ada Obi')
        ->and($lines[0]['amount'])->toBe('1000.00')
        ->and($lines[0]['type'])->toBe('credit');
});

it('invalidates cached reports after a posting and a reversal', function () {
    $service = app(AccountingReportService::class);

    acc11CashSale('cached-one', 1000);

    $before = $service->trialBalance(now()->startOfMonth()->toDateString(), now()->toDateString());
    expect($before['totals']['debit'])->toBe('1000.00');

    $journal = acc11CashSale('cached-two', 500);

    $after = $service->trialBalance(now()->startOfMonth()->toDateString(), now()->toDateString());
    expect($after['totals']['debit'])->toBe('1500.00');

    app(LedgerService::class)->reverse($journal, 'Cancelled sale');

    $reversed = $service->trialBalance(now()->startOfMonth()->toDateString(), now()->toDateString());
    $revenue = collect($reversed['accounts'])->firstWhere('code', '4300');

    expect($reversed['totals']['debit'])->toBe($reversed['totals']['credit'])
        ->and($revenue['credit'])->toBe('1500.00')
        ->and($revenue['debit'])->toBe('500.00')
        ->and($revenue['closing'])->toBe('1000.00');
});

it('exports report CSVs for users with the export permission', function () {
    acc11CashSale('export-sale', 1200);

    $auditor = acc11AdminWithRole('auditor');

    $response = $this->actingAs($auditor, 'admin')->get('/admin/reports/trial-balance/export');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $csv = $response->streamedContent();

    expect($csv)->toContain('Code,Account,Type,Opening,Debit,Credit,Closing')
        ->and($csv)->toContain('4300')
        ->and($csv)->toContain('Totals');
});

it('blocks report exports without the export permission', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get('/admin/reports/trial-balance/export')
        ->assertForbidden();
});
