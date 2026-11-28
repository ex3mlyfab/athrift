<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Dividend;
use App\Models\ShareTransaction;
use App\Models\User;
use App\Services\DividendService;
use App\Services\ReconciliationService;
use App\Services\ShareService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

it('reports clean shares and dividends with no activity', function () {
    $service = app(ReconciliationService::class);

    expect($service->check('shares'))->toBe([])
        ->and($service->check('dividends'))->toBe([]);
});

it('covers shares and dividends in the module registry', function () {
    expect(ReconciliationService::MODULES)->toContain('shares', 'dividends');
});

it('reconciles share capital against the register', function () {
    $transaction = app(ShareService::class)->purchase(
        User::factory()->create(),
        10,
        User::factory()->admin()->create(),
    );

    $service = app(ReconciliationService::class);

    expect($service->check('shares'))->toBe([]);

    $transaction->update(['amount' => '900.00']);

    $rows = $service->check('shares');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['module'])->toBe('shares')
        ->and($rows[0]['expected'])->toBe('900.00')
        ->and($rows[0]['actual'])->toBe('1000.00')
        ->and($rows[0]['difference'])->toBe('100.00');
});

it('reconciles pending dividend allocations against the payable control', function () {
    $member = User::factory()->create();
    $admin = User::factory()->admin()->create();

    app(ShareService::class)->purchase($member, 2, $admin);
    $dividend = app(DividendService::class)->declare('2026', today(), 500.0, $admin);

    $service = app(ReconciliationService::class);

    expect($service->check('dividends'))->toBe([]);

    $dividend->allocations()->sole()->update(['amount' => '400.00']);

    $rows = $service->check('dividends');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['expected'])->toBe('400.00')
        ->and($rows[0]['actual'])->toBe('500.00');

    $dividend->allocations()->sole()->update(['amount' => '500.00']);

    app(DividendService::class)->payPending($dividend->fresh(), $admin);

    expect($service->check('dividends'))->toBe([])
        ->and(Dividend::sole()->status)->toBe(Dividend::STATUS_COMPLETED);
});

it('fails the command and audits a share register divergence', function () {
    app(ShareService::class)->purchase(
        User::factory()->create(),
        5,
        User::factory()->admin()->create(),
    );

    $this->artisan('athrift:reconcile', ['module' => 'shares'])
        ->expectsOutput('All control accounts reconcile.')
        ->assertExitCode(0);

    ShareTransaction::sole()->update(['quantity' => 6, 'amount' => '600.00']);

    $this->artisan('athrift:reconcile', ['module' => 'shares'])
        ->assertExitCode(1);

    $log = ActivityLog::where('action', 'reconciliation.mismatch')->sole();

    expect($log->new_values['module'])->toBe('shares')
        ->and($log->new_values['expected'])->toBe('600.00')
        ->and($log->new_values['actual'])->toBe('500.00');
});
