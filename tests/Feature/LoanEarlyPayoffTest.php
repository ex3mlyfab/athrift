<?php

declare(strict_types=1);

use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Role;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\LoanDisbursementService;
use App\Services\LoanIssuanceService;
use App\Services\LoanRepaymentService;
use App\Services\SavingsService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function ep13Member(): User
{
    return User::factory()->create(['type' => 'member']);
}

/**
 * An active loan with a 12-month flat schedule: 12 × 1100 (1000 principal, 100 interest).
 */
function ep13ScheduledLoan(User $member, array $attributes = []): Loan
{
    $product = LoanProduct::factory()->create(['processing_fee' => 0, 'max_tenure_months' => 12]);

    $loan = Loan::factory()->create(array_merge([
        'user_id' => $member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => false,
        'interest_rate_category' => 'member',
        'principal_amount' => 12000,
        'interest_rate' => 10,
        'tenure_months' => 12,
        'total_interest' => 1200,
        'total_payable' => 13200,
        'balance' => 13200,
        'status' => 'active',
        'disbursed_at' => now(),
    ], $attributes));

    app(LoanIssuanceService::class)->generateRepaymentSchedule($loan);

    return $loan;
}

function ep13Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

function ep13LoginAdminWithRole(string $role): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

it('only records an intent when a member requests an early payoff', function () {
    $member = ep13Member();
    $loan = ep13ScheduledLoan($member);

    $this->actingAs($member)
        ->post(route('portal.loans.payoff', $loan->id))
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'No early-settlement rebate applies.'));

    expect($loan->fresh()->balance)->toBe('13200.00')
        ->and($loan->fresh()->status)->toBe('active')
        ->and($loan->fresh()->repayments()->where('status', 'paid')->count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);

    $intent = ActivityLog::where('action', 'loan.payoff.intent')->firstOrFail();

    expect($intent->actor_id)->toBe($member->id)
        ->and($intent->actor_type)->toBe('member')
        ->and($intent->subject_type)->toBe(Loan::class)
        ->and($intent->subject_id)->toBe($loan->id)
        ->and($intent->new_values['amount'])->toEqual(13200)
        ->and($intent->new_values['pending_instalments'])->toBe(12);
});

it('hides other members loans and closed loans from the payoff request', function () {
    $loan = ep13ScheduledLoan(ep13Member());

    $this->actingAs(ep13Member())
        ->post(route('portal.loans.payoff', $loan->id))
        ->assertNotFound();

    $owner = $loan->user;
    $loan->update(['status' => 'completed', 'balance' => 0]);

    $this->actingAs($owner)
        ->post(route('portal.loans.payoff', $loan->id))
        ->assertRedirect()
        ->assertSessionHasErrors('error');

    expect(ActivityLog::where('action', 'loan.payoff.intent')->count())->toBe(0);
});

it('settles the whole balance without an early-payment rebate and closes the schedule', function () {
    $member = ep13Member();

    $product = LoanProduct::factory()->create([
        'processing_fee' => 0,
        'max_tenure_months' => 12,
        'type' => 'cash',
    ]);

    $loan = Loan::factory()->create([
        'user_id' => $member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => false,
        'principal_amount' => 12000,
        'interest_rate' => 10,
        'tenure_months' => 12,
        'total_interest' => 1200,
        'total_payable' => 13200,
        'balance' => 13200,
        'status' => 'approved',
    ]);

    $admin = User::factory()->admin()->create();

    app(LoanDisbursementService::class)->disburse($loan, $admin);
    app(LoanRepaymentService::class)->payOff($loan->fresh(), $admin, 'bank_transfer');

    $loan->refresh();
    $payoff = $loan->repayments()->where('idempotency_key', 'loan.payoff:'.$loan->id)->firstOrFail();
    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$payoff->id)->firstOrFail();

    expect($loan->status)->toBe('completed')
        ->and($loan->balance)->toBe('0.00')
        ->and($loan->repayments()->count())->toBe(1)
        ->and($payoff->status)->toBe('paid')
        ->and($payoff->payment_method)->toBe('bank_transfer')
        ->and((string) $payoff->amount)->toBe('13200.00')
        ->and((string) $payoff->principal_portion)->toBe('12000.00')
        ->and((string) $payoff->interest_portion)->toBe('1200.00')
        ->and((string) ep13Line($journal, '1000')->amount)->toBe('13200.0000')
        ->and((string) ep13Line($journal, '1300')->amount)->toBe('12000.0000')
        ->and((string) ep13Line($journal, '4000')->amount)->toBe('1200.0000')
        ->and(app(LedgerService::class)->memberBalance($member->id, 'loan.receivable'))->toBe('0.00');
});

it('settles the remainder without rebating interest after an instalment was paid out of order', function () {
    $member = ep13Member();
    $loan = ep13ScheduledLoan($member);
    $admin = User::factory()->admin()->create();

    $third = $loan->repayments()->orderBy('due_date')->get()->get(2);

    app(LoanRepaymentService::class)->repay($third, $admin, 'bank_transfer');
    app(LoanRepaymentService::class)->payOff($loan->fresh(), $admin);

    $loan->refresh();
    $payoff = $loan->repayments()->where('idempotency_key', 'loan.payoff:'.$loan->id)->firstOrFail();

    expect($loan->status)->toBe('completed')
        ->and($loan->balance)->toBe('0.00')
        ->and($loan->repayments()->where('status', '!=', 'paid')->count())->toBe(0)
        ->and($loan->repayments()->where('status', 'paid')->count())->toBe(2)
        ->and((string) $payoff->amount)->toBe('12100.00')
        ->and((string) $payoff->principal_portion)->toBe('11000.00')
        ->and((string) $payoff->interest_portion)->toBe('1100.00');
});

it('re-spreads unpaid instalments after an unmatched partial receipt', function () {
    $member = ep13Member();
    $loan = ep13ScheduledLoan($member);
    $admin = User::factory()->admin()->create();

    $early = LoanRepayment::create([
        'loan_id' => $loan->id,
        'amount' => 2100,
        'principal_portion' => 2100,
        'interest_portion' => 0,
        'due_date' => now(),
        'status' => 'paid',
        'paid_at' => now(),
        'payment_method' => 'TSCC Upload',
        'idempotency_key' => 'tscc:test:1',
    ]);

    app(LoanRepaymentService::class)->settle($early, 'tscc', $admin->id);

    $loan->refresh();
    $pending = $loan->repayments()->where('status', '!=', 'paid')->orderBy('due_date')->get();

    expect((float) $loan->balance)->toBe(11100.0)
        ->and($pending)->toHaveCount(12)
        ->and((float) $pending->sum(fn (LoanRepayment $row): float => (float) $row->amount))->toBe(11100.0)
        ->and((string) $pending->first()->principal_portion)->toBe('825.00')
        ->and((string) $pending->first()->interest_portion)->toBe('100.00')
        ->and((string) $pending->first()->amount)->toBe('925.00');

    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$early->id)->firstOrFail();

    expect((string) ep13Line($journal, '1300')->amount)->toBe('2100.0000')
        ->and(ep13Line($journal, '4000'))->toBeNull();
});

it('withdraws the savings subledger before a savings-funded payoff', function () {
    $member = ep13Member();
    $loan = ep13ScheduledLoan($member);
    $admin = User::factory()->admin()->create();

    $plan = SavingsPlan::create([
        'name' => 'Regular',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => 0,
        'status' => 'active',
    ]);

    app(SavingsService::class)->deposit($account, 20000, 'seed:payoff');

    app(LoanRepaymentService::class)->payOff($loan, $admin, 'savings');

    $payoff = $loan->fresh()->repayments()->where('idempotency_key', 'loan.payoff:'.$loan->id)->firstOrFail();
    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$payoff->id)->firstOrFail();

    expect((float) $account->fresh()->balance)->toBe(6800.0)
        ->and(app(LedgerService::class)->memberBalance($member->id, 'savings.control'))->toBe('6800.00')
        ->and(JournalEntry::where('idempotency_key', 'like', 'savings.withdrawal:%')->exists())->toBeTrue()
        ->and((string) ep13Line($journal, '1000')->amount)->toBe('13200.0000');
});

it('credits only principal when paying off an upfront-interest loan', function () {
    $member = ep13Member();
    $loan = ep13ScheduledLoan($member, [
        'interest_upfront' => true,
        'total_payable' => 12000,
        'balance' => 12000,
    ]);
    $admin = User::factory()->admin()->create();

    app(LoanRepaymentService::class)->payOff($loan, $admin);

    $loan->refresh();
    $payoff = $loan->repayments()->where('idempotency_key', 'loan.payoff:'.$loan->id)->firstOrFail();
    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$payoff->id)->firstOrFail();

    expect($loan->status)->toBe('completed')
        ->and((string) $payoff->amount)->toBe('12000.00')
        ->and((string) $payoff->interest_portion)->toBe('0.00')
        ->and((string) ep13Line($journal, '1300')->amount)->toBe('12000.0000')
        ->and(ep13Line($journal, '4000'))->toBeNull();
});

it('treats a repeated payoff as a no-op', function () {
    $loan = ep13ScheduledLoan(ep13Member());
    $admin = User::factory()->admin()->create();
    $service = app(LoanRepaymentService::class);

    $service->payOff($loan, $admin);
    $service->payOff($loan->fresh(), $admin);

    $loan->refresh();

    expect($loan->repayments()->where('idempotency_key', 'loan.payoff:'.$loan->id)->count())->toBe(1)
        ->and($loan->balance)->toBe('0.00')
        ->and(JournalEntry::where('idempotency_key', 'like', 'loan.repayment:%')->count())->toBe(1)
        ->and($loan->status)->toBe('completed');
});

it('exposes the payoff action to loan officers on the admin index', function () {
    $loan = ep13ScheduledLoan(ep13Member());
    $admin = ep13LoginAdminWithRole('loan_officer');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.loans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/loans/index')
            ->where('can.payoff', true)
            ->has('loans.data', 1)
            ->where('loans.data.0.id', $loan->id)
        );
});

it('hides the payoff action from admins without loans.repayments.record', function () {
    ep13ScheduledLoan(ep13Member());
    $admin = ep13LoginAdminWithRole('auditor');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.loans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/loans/index')
            ->where('can.payoff', false)
        );
});

it('lets an admin holding loans.repayments.record confirm a payoff', function () {
    $loan = ep13ScheduledLoan(ep13Member());
    $admin = ep13LoginAdminWithRole('loan_officer');

    $this->post(route('admin.loans.payoff', $loan->id), [
        'payment_method' => 'cash',
    ])->assertRedirect();

    $loan->refresh();

    expect($loan->status)->toBe('completed')
        ->and($loan->balance)->toBe('0.00')
        ->and($loan->repayments()->where('idempotency_key', 'loan.payoff:'.$loan->id)->value('payment_method'))->toBe('cash');

    expect(JournalEntry::where('idempotency_key', 'like', 'loan.repayment:%')->firstOrFail()->created_by)
        ->toBe($admin->id);
});

it('forbids admins without loans.repayments.record from confirming a payoff', function () {
    $loan = ep13ScheduledLoan(ep13Member());
    ep13LoginAdminWithRole('auditor');

    $this->post(route('admin.loans.payoff', $loan->id), [
        'payment_method' => 'cash',
    ])->assertForbidden();

    expect($loan->fresh()->status)->toBe('active')
        ->and($loan->fresh()->balance)->toBe('13200.00')
        ->and(JournalEntry::count())->toBe(0);
});
