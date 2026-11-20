<?php

declare(strict_types=1);

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\MemberProfile;
use App\Models\Sale;
use App\Models\SavingsPlan;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Reporting\DashboardMetrics;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Dashboard figures must render zeros when nothing has happened yet, even if the
 * accounting configuration has not been seeded.
 */
it('returns zeros on an empty database instead of failing', function () {
    $metrics = app(DashboardMetrics::class)->forAdmin();

    expect($metrics['total_members'])->toBe(0)
        ->and($metrics['total_contributions'])->toBe('₦0.00')
        ->and($metrics['active_loans'])->toBe(0)
        ->and($metrics['overdue_repayments'])->toBe(0)
        ->and($metrics['total_savings'])->toBe('0.00')
        ->and($metrics['loans_outstanding'])->toBe('0.00')
        ->and($metrics['cash_position'])->toBe('0.00')
        ->and($metrics['income_month'])->toBe('₦0.00')
        ->and($metrics['income_ytd'])->toBe('₦0.00')
        ->and($metrics['pending_approvals'])->toBe([
            'loans' => 0,
            'kyc' => 0,
            'grns' => 0,
            'orders' => 0,
        ])
        ->and($metrics['recent_activity'])->toBe([])
        ->and($metrics['revenue_over_time'])->toHaveCount(6);
});

it('derives every admin figure from the ledger and domain tables', function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $alice = User::factory()->create(['type' => 'member', 'first_name' => 'Alice', 'last_name' => 'Okafor']);
    $bob = User::factory()->create(['type' => 'member', 'first_name' => 'Bob', 'last_name' => 'Ade']);

    $ledger = app(LedgerService::class);

    $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Savings deposit',
        lines: [
            JournalLine::debit('cash.bank', 1_000_000),
            JournalLine::credit('savings.control', 1_000_000, $alice->id),
        ],
        idempotencyKey: 'dash01:savings',
    ));

    $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Counter sale',
        lines: [
            JournalLine::debit('cash.bank', 500_000),
            JournalLine::credit('revenue.sales', 500_000),
        ],
        idempotencyKey: 'dash01:sale',
    ));

    $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Loan disbursement',
        lines: [
            JournalLine::debit('loan.receivable', 700_000),
            JournalLine::credit('cash.bank', 700_000),
        ],
        idempotencyKey: 'dash01:loan',
    ));

    $activeLoan = Loan::factory()->create([
        'user_id' => $alice->id,
        'status' => 'active',
        'balance' => 7_000,
    ]);

    Loan::factory()->create([
        'user_id' => $bob->id,
        'status' => 'pending',
        'balance' => 5_000,
    ]);

    LoanRepayment::factory()->create([
        'loan_id' => $activeLoan->id,
        'status' => 'pending',
        'due_date' => now()->subDays(3)->toDateString(),
    ]);

    LoanRepayment::factory()->create([
        'loan_id' => $activeLoan->id,
        'status' => 'paid',
        'paid_at' => now()->subDays(4),
        'due_date' => now()->subDays(5)->toDateString(),
    ]);

    LoanRepayment::factory()->create([
        'loan_id' => $activeLoan->id,
        'status' => 'pending',
        'due_date' => now()->addDays(10)->toDateString(),
    ]);

    MemberProfile::create([
        'user_id' => $bob->id,
        'kyc_status' => 'submitted',
    ]);

    GoodsReceivedNote::create([
        'supplier_id' => Supplier::create(['name' => 'Acme Supplies', 'status' => 'active'])->id,
        'store_id' => Store::create(['name' => 'Main Store', 'is_active' => true])->id,
        'status' => 'received',
        'received_by_id' => $alice->id,
        'received_date' => now()->toDateString(),
    ]);

    Sale::create([
        'member_id' => $alice->id,
        'sale_type' => 'CASH',
        'total_amount' => 2_000,
        'status' => 'pending_payment',
        'sale_date' => now(),
    ]);

    ActivityLog::create([
        'actor_id' => $alice->id,
        'actor_type' => 'member',
        'action' => 'savings.deposited',
        'occurred_at' => now()->subHour(),
    ]);

    ActivityLog::create([
        'actor_type' => 'system',
        'action' => 'period.closed',
        'occurred_at' => now(),
    ]);

    $metrics = app(DashboardMetrics::class)->forAdmin();
    $currentMonth = now()->format('M');

    expect($metrics['total_members'])->toBe(2)
        ->and($metrics['total_contributions'])->toBe('₦10,000.00')
        ->and($metrics['active_loans'])->toBe(1)
        ->and($metrics['overdue_repayments'])->toBe(1)
        ->and($metrics['total_savings'])->toBe('10000.00')
        ->and($metrics['loans_outstanding'])->toBe('7000.00')
        ->and($metrics['cash_position'])->toBe('8000.00')
        ->and($metrics['income_month'])->toBe('₦5,000.00')
        ->and($metrics['income_ytd'])->toBe('₦5,000.00')
        ->and($metrics['pending_approvals'])->toBe([
            'loans' => 1,
            'kyc' => 1,
            'grns' => 1,
            'orders' => 1,
        ])
        ->and($metrics['revenue_over_time'])->toHaveCount(6)
        ->and($metrics['revenue_over_time'][5]['name'])->toBe($currentMonth)
        ->and($metrics['revenue_over_time'][5]['revenue'])->toBe(5000.0)
        ->and(array_sum(array_column(array_slice($metrics['revenue_over_time'], 0, 5), 'revenue')))->toBe(0.0)
        ->and($metrics['recent_activity'])->toHaveCount(2)
        ->and($metrics['recent_activity'][0]['action'])->toBe('period.closed')
        ->and($metrics['recent_activity'][0]['actor'])->toBe('system')
        ->and($metrics['recent_activity'][1]['action'])->toBe('savings.deposited');
});

it('derives member figures from the member subledger', function () {
    $member = User::factory()->create(['type' => 'member']);

    $plan = SavingsPlan::create([
        'name' => 'Regular Savings',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 3_000,
    ]);

    Loan::factory()->create([
        'user_id' => $member->id,
        'status' => 'active',
        'balance' => 7_000,
    ]);

    expect(app(DashboardMetrics::class)->forMember($member))->toBe([
        'total_savings' => 3000.0,
        'active_loans' => 7000.0,
        'wallet_balance' => 0.0,
    ]);
});

it('renders the admin dashboard with traceable metrics', function () {
    $this->seed([RbacSeeder::class, ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $ledger = app(LedgerService::class);

    $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Counter sale',
        lines: [
            JournalLine::debit('cash.bank', 500_000),
            JournalLine::credit('revenue.sales', 500_000),
        ],
        idempotencyKey: 'dash01:route:sale',
    ));

    $admin = User::where('email', 'admin@athrift.local')->firstOrFail();
    app('auth')->guard('admin')->setUser($admin);

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/dashboard')
            ->where('metrics.cash_position', '5000.00')
            ->where('metrics.income_month', '₦5,000.00')
            ->where('metrics.revenue_over_time.5.revenue', 5000)
            ->where('metrics.total_contributions', '₦0.00'));
});
