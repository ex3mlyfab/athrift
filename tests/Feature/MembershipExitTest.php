<?php

use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\CooperativeSetting;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\MembershipExitRequest;
use App\Models\Role;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\ShareTransaction;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\MembershipExitService;
use App\Services\ReconciliationService;
use App\Services\ShareService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function exitTestMember(): User
{
    return User::factory()->create([
        'type' => 'member',
        'status' => 'active',
    ]);
}

function exitTestAccount(User $member, float $balance, string $planName = 'Exit Plan'): UserSavingsAccount
{
    $plan = SavingsPlan::create([
        'name' => $planName.' '.uniqid(),
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    return UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => $balance,
    ]);
}

function exitTestLoan(User $member, string $status = 'active'): Loan
{
    $product = LoanProduct::factory()->create();

    return Loan::create([
        'user_id' => $member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'principal_amount' => 1000,
        'interest_rate' => 0,
        'tenure_months' => 6,
        'total_interest' => 0,
        'total_payable' => 1000,
        'balance' => 1000,
        'status' => $status,
        'applied_at' => now(),
    ]);
}

function exitTestAdmin(): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::where('name', 'super_admin')->firstOrFail();
    $admin->roles()->attach($role);

    return $admin;
}

function exitTestAdminWithRole(string $role): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $admin;
}

function exitTestFeeSetting(float $percentage): void
{
    CooperativeSetting::updateOrCreate(
        ['key' => MembershipExitService::FEE_SETTING_KEY],
        ['value' => (string) $percentage],
    );
}

/**
 * @return array{bank_name: string, account_name: string, account_number: string}
 */
function exitTestPayout(): array
{
    return [
        'bank_name' => 'GTBank',
        'account_name' => 'Test Member',
        'account_number' => '0123456789',
    ];
}

it('blocks an exit application while a loan is still outstanding', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    exitTestLoan($member, 'active');

    $this->actingAs($member)
        ->post('/portal/membership/exit', [
            'payout_bank_name' => 'GTBank',
            'payout_account_name' => 'Test Member',
            'payout_account_number' => '0123456789',
            'reason' => 'Relocating',
        ])
        ->assertSessionHasErrors('reason');

    expect(MembershipExitRequest::count())->toBe(0)
        ->and($member->fresh()->status)->toBe('active');
});

it('requires valid payout bank details when a member applies', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    $this->actingAs($member)
        ->post('/portal/membership/exit', ['reason' => 'Relocating'])
        ->assertSessionHasErrors([
            'payout_bank_name',
            'payout_account_name',
            'payout_account_number',
        ]);

    $this->actingAs($member)
        ->post('/portal/membership/exit', [
            'payout_bank_name' => 'GTBank',
            'payout_account_name' => 'Test Member',
            'payout_account_number' => '12345',
        ])
        ->assertSessionHasErrors('payout_account_number');

    expect(MembershipExitRequest::count())->toBe(0);
});

it('snapshots the fee percentage and totals when a member applies', function () {
    exitTestFeeSetting(5);

    $member = exitTestMember();
    exitTestAccount($member, 1000, 'Regular');
    exitTestAccount($member, 500, 'Target');

    $this->actingAs($member)
        ->post('/portal/membership/exit', [
            'payout_bank_name' => 'GTBank',
            'payout_account_name' => 'Test Member',
            'payout_account_number' => '0123456789',
            'reason' => 'Relocating',
        ])
        ->assertRedirect();

    $exitRequest = MembershipExitRequest::sole();

    expect($exitRequest->status)->toBe('pending')
        ->and($exitRequest->payout_bank_name)->toBe('GTBank')
        ->and($exitRequest->payout_account_name)->toBe('Test Member')
        ->and($exitRequest->payout_account_number)->toBe('0123456789')
        ->and((float) $exitRequest->total_savings)->toBe(1500.0)
        ->and((float) $exitRequest->fee_percentage)->toBe(5.0)
        ->and((float) $exitRequest->fee_amount)->toBe(75.0)
        ->and((float) $exitRequest->net_payout)->toBe(1425.0);
});

it('rounds the fee per account so fee plus payout equals the balance', function () {
    exitTestFeeSetting(5);

    $member = exitTestMember();
    exitTestAccount($member, 333.33);

    app(MembershipExitService::class)->submit($member, exitTestPayout());

    $exitRequest = MembershipExitRequest::sole();

    expect((float) $exitRequest->fee_amount)->toBe(16.67)
        ->and((float) $exitRequest->net_payout)->toBe(316.66)
        ->and((float) $exitRequest->fee_amount + (float) $exitRequest->net_payout)
        ->toEqualWithDelta(333.33, 0.0001);
});

it('approves an exit, closes accounts, records the payout payable, and marks the member exited', function () {
    exitTestFeeSetting(5);

    $member = exitTestMember();
    $first = exitTestAccount($member, 1000, 'Regular');
    $second = exitTestAccount($member, 500, 'Target');

    $recurring = $first->recurringDebits()->create([
        'amount' => 100,
        'frequency' => 'monthly',
        'next_run_date' => now()->addMonth(),
        'status' => 'active',
    ]);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    $admin = exitTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest))
        ->assertRedirect()
        ->assertSessionHas('success');

    $exitRequest->refresh();
    $member->refresh();

    expect($exitRequest->status)->toBe('approved')
        ->and((float) $exitRequest->fee_amount)->toBe(75.0)
        ->and((float) $exitRequest->net_payout)->toBe(1425.0)
        ->and($exitRequest->journal_entry_id)->not->toBeNull()
        ->and($member->status)->toBe('exited')
        ->and($member->exited_at)->not->toBeNull();

    expect($first->fresh()->status)->toBe('closed')
        ->and((float) $first->fresh()->balance)->toBe(0.0)
        ->and($second->fresh()->status)->toBe('closed')
        ->and((float) $second->fresh()->balance)->toBe(0.0)
        ->and($recurring->fresh()->status)->toBe('paused');

    expect(SavingsContribution::where('type', 'withdrawal')->count())->toBe(2)
        ->and(SavingsContribution::where('type', 'fee')->count())->toBe(2);

    $journal = JournalEntry::where('idempotency_key', 'membership.exit:'.$exitRequest->id)->sole();

    $lines = $journal->lines()->with('account')->get();

    $debit = $lines->where('type', 'debit')->sole();
    $feeCredit = $lines->first(fn ($line) => $line->account->code === '4100');
    $payoutCredit = $lines->first(fn ($line) => $line->account->code === '2400');

    expect((float) $debit->amount)->toBe(1500.0)
        ->and($debit->account->code)->toBe('2100')
        ->and((float) $feeCredit->amount)->toBe(75.0)
        ->and((float) $payoutCredit->amount)->toBe(1425.0)
        ->and($payoutCredit->member_id)->toBe($member->id)
        ->and($journal->status)->toBe('posted')
        ->and(JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->exists())->toBeFalse();
});

it('is idempotent when an approved exit is approved again', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    $admin = exitTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest));

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest->fresh()));

    expect(JournalEntry::where('idempotency_key', 'like', 'membership.exit:%')->count())->toBe(1)
        ->and(SavingsContribution::count())->toBe(1)
        ->and((float) $member->fresh()->savingsAccounts()->sum('balance'))->toBe(0.0);
});

it('rejects an exit without moving money or ending membership', function () {
    $member = exitTestMember();
    $account = exitTestAccount($member, 1000);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    $admin = exitTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.reject', $exitRequest), [
            'reason' => 'Outstanding guarantor obligation',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($exitRequest->fresh()->status)->toBe('rejected')
        ->and($exitRequest->fresh()->rejection_reason)->toBe('Outstanding guarantor obligation')
        ->and($member->fresh()->status)->toBe('active')
        ->and((float) $account->fresh()->balance)->toBe(1000.0)
        ->and(SavingsContribution::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('blocks approval when a loan was taken after the application', function () {
    $member = exitTestMember();
    $account = exitTestAccount($member, 1000);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    exitTestLoan($member);

    $admin = exitTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($exitRequest->fresh()->status)->toBe('pending')
        ->and($member->fresh()->status)->toBe('active')
        ->and((float) $account->fresh()->balance)->toBe(1000.0)
        ->and(JournalEntry::count())->toBe(0);
});

it('pays out the full balance when the fee is zero and nothing when the fee is one hundred percent', function (float $percentage, float $expectedFee, float $expectedPayout) {
    exitTestFeeSetting($percentage);

    $member = exitTestMember();
    exitTestAccount($member, 1000);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    $admin = exitTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest));

    $exitRequest->refresh();

    expect((float) $exitRequest->fee_amount)->toBe($expectedFee)
        ->and((float) $exitRequest->net_payout)->toBe($expectedPayout)
        ->and($member->fresh()->status)->toBe('exited');

    $journal = JournalEntry::where('idempotency_key', 'membership.exit:'.$exitRequest->id)->sole();

    $debitTotal = $journal->lines()->where('type', 'debit')->sum('amount');
    $creditTotal = $journal->lines()->where('type', 'credit')->sum('amount');

    expect((float) $debitTotal)->toBe(1000.0)
        ->and((float) $creditTotal)->toBe(1000.0);
})->with([
    'no fee' => [0, 0.0, 1000.0],
    'full fee' => [100, 1000.0, 0.0],
]);

it('lets a member cancel a pending exit application', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    app(MembershipExitService::class)->submit($member, exitTestPayout());

    $this->actingAs($member)
        ->delete('/portal/membership/exit')
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(MembershipExitRequest::sole()->status)->toBe('cancelled');
});

it('shows the exit preview with fee and payout figures', function () {
    exitTestFeeSetting(10);

    $member = exitTestMember();
    exitTestAccount($member, 1000);

    $this->actingAs($member)
        ->get('/portal/membership/exit')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/membership/exit')
            ->where('total_savings', 1000)
            ->where('fee_amount', 100)
            ->where('net_payout', 900));
});

it('blocks an exited member from signing in or using the portal', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    app(MembershipExitService::class)->approve(
        app(MembershipExitService::class)->submit($member, exitTestPayout()),
        exitTestAdmin(),
    );

    $this->post('/portal/login', [
        'email' => $member->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();

    $this->actingAs($member->fresh())
        ->get('/portal/dashboard')
        ->assertRedirect(route('portal.login'));
});

it('validates the withdrawal fee setting range and persists it', function () {
    $admin = exitTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post('/admin/settings', ['withdrawal_fee_percentage' => 150])
        ->assertSessionHasErrors('withdrawal_fee_percentage');

    $this->actingAs($admin, 'admin')
        ->post('/admin/settings', ['withdrawal_fee_percentage' => 7.5])
        ->assertSessionHasNoErrors();

    expect((float) app(MembershipExitService::class)->feePercentage())->toBe(7.5);
});

it('shows the payout account on the portal pending request and admin queue', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    app(MembershipExitService::class)->submit($member, exitTestPayout());

    $this->actingAs($member)
        ->get('/portal/membership/exit')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/membership/exit')
            ->where('pending_request.payout_bank_name', 'GTBank')
            ->where('pending_request.payout_account_name', 'Test Member')
            ->where('pending_request.payout_account_number', '0123456789'));

    $this->actingAs(exitTestAdmin(), 'admin')
        ->get('/admin/membership-exits')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/membership-exits/index')
            ->where('requests.data.0.payout_bank_name', 'GTBank')
            ->where('requests.data.0.payout_account_name', 'Test Member')
            ->where('requests.data.0.payout_account_number', '0123456789'));
});

it('refunds share capital at cost basis on approval with a separate journal', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    $admin = exitTestAdmin();
    app(ShareService::class)->purchase($member, 5, $admin);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());

    expect($exitRequest->share_quantity)->toBe(5)
        ->and((float) $exitRequest->share_refund)->toBe(500.0);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest))
        ->assertRedirect()
        ->assertSessionHas('success');

    $exitRequest->refresh();

    expect($exitRequest->status)->toBe('approved')
        ->and($exitRequest->share_quantity)->toBe(5)
        ->and((float) $exitRequest->share_refund)->toBe(500.0)
        ->and($exitRequest->share_transaction_id)->not->toBeNull();

    $refund = ShareTransaction::where('idempotency_key', 'share.refund:'.$exitRequest->id)->sole();

    expect($refund->type)->toBe('refund')
        ->and($refund->quantity)->toBe(-5)
        ->and((float) $refund->amount)->toBe(500.0)
        ->and($refund->journal_entry_id)->not->toBeNull();

    $journal = JournalEntry::where('idempotency_key', 'share.refund:'.$exitRequest->id)->sole();
    $lines = $journal->lines()->with('account')->get();

    $debit = $lines->where('type', 'debit')->sole();
    $credit = $lines->where('type', 'credit')->sole();

    expect((float) $debit->amount)->toBe(500.0)
        ->and($debit->account->code)->toBe('3000')
        ->and((float) $credit->amount)->toBe(500.0)
        ->and($credit->account->code)->toBe('2400');

    expect(app(ShareService::class)->holdings($member))->toBe(0)
        ->and(app(ShareService::class)->refundable($member))->toBe(['shares' => 0, 'kobo' => 0])
        ->and(app(ReconciliationService::class)->check('shares'))->toBe([]);
});

it('refunds the contributed amount even after the par value rises', function () {
    $member = exitTestMember();
    app(ShareService::class)->purchase($member, 4, exitTestAdmin());

    CooperativeSetting::updateOrCreate(
        ['key' => ShareService::PAR_VALUE_KEY],
        ['value' => '250'],
    );

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());

    expect($exitRequest->share_quantity)->toBe(4)
        ->and((float) $exitRequest->share_refund)->toBe(400.0);
});

it('lets a member with only share capital exit without any savings', function () {
    $member = exitTestMember();
    $admin = exitTestAdmin();
    app(ShareService::class)->purchase($member, 3, $admin);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());

    expect((float) $exitRequest->total_savings)->toBe(0.0)
        ->and((float) $exitRequest->net_payout)->toBe(0.0)
        ->and((float) $exitRequest->share_refund)->toBe(300.0);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest))
        ->assertSessionHas('success');

    $exitRequest->refresh();

    expect($exitRequest->status)->toBe('approved')
        ->and($exitRequest->journal_entry_id)->toBeNull()
        ->and($exitRequest->share_transaction_id)->not->toBeNull()
        ->and($member->fresh()->status)->toBe('exited')
        ->and(JournalEntry::where('idempotency_key', 'membership.exit:'.$exitRequest->id)->exists())->toBeFalse()
        ->and(JournalEntry::where('idempotency_key', 'share.refund:'.$exitRequest->id)->exists())->toBeTrue();
});

it('refunds shares only once when an approved exit is approved again', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);

    $admin = exitTestAdmin();
    app(ShareService::class)->purchase($member, 2, $admin);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest));

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.approve', $exitRequest->fresh()));

    expect(ShareTransaction::where('type', 'refund')->count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'like', 'share.refund:%')->count())->toBe(1);
});

it('blocks an exit application when there is nothing to pay out', function () {
    $member = exitTestMember();

    app(MembershipExitService::class)->submit($member, exitTestPayout());
})->throws(DomainException::class, 'You have no savings balance or share capital to withdraw.');

it('shows share refund and total payout on the exit preview', function () {
    exitTestFeeSetting(10);

    $member = exitTestMember();
    exitTestAccount($member, 1000);
    app(ShareService::class)->purchase($member, 3, exitTestAdmin());

    $this->actingAs($member)
        ->get('/portal/membership/exit')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/membership/exit')
            ->where('total_savings', 1000)
            ->where('fee_amount', 100)
            ->where('net_payout', 900)
            ->where('share_quantity', 3)
            ->where('share_refund', 300)
            ->where('total_payout', 1200));
});

it('shows the share refund on the admin exit queue', function () {
    $member = exitTestMember();
    app(ShareService::class)->purchase($member, 2, exitTestAdmin());

    app(MembershipExitService::class)->submit($member, exitTestPayout());

    $this->actingAs(exitTestAdmin(), 'admin')
        ->get('/admin/membership-exits')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/membership-exits/index')
            ->where('requests.data.0.share_quantity', 2)
            ->where('requests.data.0.share_refund', '200.00'));
});

it('posts the cash payout only when the payout is confirmed', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();
    app(ShareService::class)->purchase($member, 2, $admin);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);

    expect(JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->exists())->toBeFalse()
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.pay', $exitRequest), ['payout_reference' => 'TRF-5566'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $exitRequest->refresh();

    $payout = JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->sole();
    $lines = $payout->lines()->with('account')->get();
    $debit = $lines->where('type', 'debit')->sole();
    $credit = $lines->where('type', 'credit')->sole();

    expect($exitRequest->status)->toBe('paid')
        ->and($exitRequest->payout_reference)->toBe('TRF-5566')
        ->and($exitRequest->paid_by_id)->toBe($admin->id)
        ->and($exitRequest->paid_at)->not->toBeNull()
        ->and((float) $debit->amount)->toBe(1200.0)
        ->and($debit->account->code)->toBe('2400')
        ->and($debit->member_id)->toBe($member->id)
        ->and((float) $credit->amount)->toBe(1200.0)
        ->and($credit->account->code)->toBe('1000')
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([]);
});

it('confirms a payout once and ignores repeats', function () {
    $member = exitTestMember();
    exitTestAccount($member, 500);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);

    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-1');
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-2');

    expect(JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->count())->toBe(1)
        ->and($exitRequest->fresh()->status)->toBe('paid')
        ->and($exitRequest->fresh()->payout_reference)->toBe('TRF-1');
});

it('refuses to confirm a payout that was not approved', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.pay', $exitRequest))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($exitRequest->fresh()->status)->toBe('pending')
        ->and(JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->exists())->toBeFalse();
});

it('confirms a share-only payout against the payable', function () {
    $member = exitTestMember();
    $admin = exitTestAdmin();
    app(ShareService::class)->purchase($member, 3, $admin);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-3');

    $payout = JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->sole();

    expect((float) $payout->lines()->where('type', 'debit')->sum('amount'))->toBe(300.0)
        ->and($payout->lines()->where('type', 'credit')->value('account_id'))
        ->toBe(Account::where('code', '1000')->value('id'))
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([])
        ->and(app(ReconciliationService::class)->check('shares'))->toBe([]);
});

it('confirms a zero-value payout without posting a cash journal', function () {
    exitTestFeeSetting(100);

    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.pay', $exitRequest), ['payout_reference' => 'ZERO-1'])
        ->assertRedirect()
        ->assertSessionHas('success', 'Zero-value payout confirmed. No cash journal was required.');

    $exitRequest->refresh();

    expect($exitRequest->status)->toBe('paid')
        ->and($exitRequest->payout_reference)->toBe('ZERO-1')
        ->and($exitRequest->paid_by_id)->toBe($admin->id)
        ->and($exitRequest->paid_at)->not->toBeNull()
        ->and($exitRequest->payout_attempts)->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout:%')->exists())->toBeFalse()
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([]);
});

it('refuses to reverse a zero-value payout and preserves the paid confirmation', function () {
    exitTestFeeSetting(100);

    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'ZERO-1');

    $paidAt = $exitRequest->fresh()->paid_at;

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.reverse-payout', $exitRequest), [
            'reason' => 'There was no transfer to reverse',
        ])
        ->assertRedirect()
        ->assertSessionHas('error', 'A zero-value payout has no cash movement to reverse.');

    $exitRequest->refresh();

    expect($exitRequest->status)->toBe('paid')
        ->and($exitRequest->payout_reference)->toBe('ZERO-1')
        ->and($exitRequest->paid_by_id)->toBe($admin->id)
        ->and($exitRequest->paid_at?->toIso8601String())->toBe($paidAt?->toIso8601String())
        ->and($exitRequest->payout_attempts)->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout:%')->exists())->toBeFalse()
        ->and(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout_reversal:%')->exists())->toBeFalse()
        ->and(ActivityLog::where('action', 'membership.exit.payout_reversed')->exists())->toBeFalse()
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([]);
});

it('flags an exit payable mismatch when an approved payout is not on the ledger', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);

    MembershipExitRequest::whereKey($exitRequest->id)->update(['status' => 'paid']);

    $rows = app(ReconciliationService::class)->check('exits');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['module'])->toBe('exits')
        ->and($rows[0]['expected'])->toBe('0.00')
        ->and($rows[0]['actual'])->toBe('1000.00');
});

it('reverses a failed payout, restoring the payable and returning the exit to awaiting payout', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-1');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.reverse-payout', $exitRequest), [
            'reason' => 'Bank rejected the transfer',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $exitRequest->refresh();

    $reversal = JournalEntry::where('idempotency_key', 'membership.exit.payout_reversal:'.$exitRequest->id)->sole();
    $lines = $reversal->lines()->with('account')->get();
    $debit = $lines->where('type', 'debit')->sole();
    $credit = $lines->where('type', 'credit')->sole();

    expect($exitRequest->status)->toBe('approved')
        ->and($exitRequest->payout_attempts)->toBe(1)
        ->and($exitRequest->payout_reference)->toBeNull()
        ->and($exitRequest->paid_by_id)->toBeNull()
        ->and($exitRequest->paid_at)->toBeNull()
        ->and((float) $debit->amount)->toBe(1000.0)
        ->and($debit->account->code)->toBe('1000')
        ->and((float) $credit->amount)->toBe(1000.0)
        ->and($credit->account->code)->toBe('2400')
        ->and($credit->member_id)->toBe($member->id)
        ->and((float) app(LedgerService::class)->balance('cash.bank'))->toBe(0.0)
        ->and((float) app(LedgerService::class)->balance('payable.members'))->toBe(1000.0)
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([])
        ->and($member->fresh()->status)->toBe('exited');

    $log = ActivityLog::where('action', 'membership.exit.payout_reversed')->sole();

    expect($log->new_values['reason'])->toBe('Bank rejected the transfer')
        ->and($log->new_values['previous_payout_reference'])->toBe('TRF-1');
});

it('posts a fresh cash journal when a reversed payout is confirmed again', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-1');
    app(MembershipExitService::class)->reversePayout($exitRequest->fresh(), $admin, 'Returned by bank');
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-2');

    $exitRequest->refresh();

    expect($exitRequest->status)->toBe('paid')
        ->and($exitRequest->payout_attempts)->toBe(2)
        ->and($exitRequest->payout_reference)->toBe('TRF-2')
        ->and(JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id)->count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'membership.exit.payout:'.$exitRequest->id.':2')->count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'membership.exit.payout_reversal:'.$exitRequest->id)->count())->toBe(1)
        ->and((float) app(LedgerService::class)->balance('cash.bank'))->toBe(-1000.0)
        ->and((float) app(LedgerService::class)->balance('payable.members'))->toBe(0.0)
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([]);
});

it('reverses a share-only payout against the payable', function () {
    $member = exitTestMember();
    $admin = exitTestAdmin();
    app(ShareService::class)->purchase($member, 3, $admin);

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-9');
    app(MembershipExitService::class)->reversePayout($exitRequest->fresh(), $admin, 'Recalled by bank');

    $reversal = JournalEntry::where('idempotency_key', 'membership.exit.payout_reversal:'.$exitRequest->id)->sole();

    expect((float) $reversal->lines()->where('type', 'debit')->sum('amount'))->toBe(300.0)
        ->and($reversal->lines()->where('type', 'debit')->value('account_id'))
        ->toBe(Account::where('code', '1000')->value('id'))
        ->and((float) app(LedgerService::class)->balance('payable.members'))->toBe(300.0)
        ->and(app(ReconciliationService::class)->check('exits'))->toBe([])
        ->and(app(ReconciliationService::class)->check('shares'))->toBe([]);
});

it('refuses to reverse a payout that was never paid', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.reverse-payout', $exitRequest), [
            'reason' => 'Should not post',
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($exitRequest->fresh()->status)->toBe('approved')
        ->and($exitRequest->fresh()->payout_attempts)->toBe(0)
        ->and(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout_reversal:%')->exists())->toBeFalse();
});

it('treats a repeated reversal as a no-op', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-1');

    app(MembershipExitService::class)->reversePayout($exitRequest->fresh(), $admin, 'First reversal');
    app(MembershipExitService::class)->reversePayout($exitRequest->fresh(), $admin, 'Retry after timeout');

    expect(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout_reversal:%')->count())->toBe(1)
        ->and($exitRequest->fresh()->status)->toBe('approved')
        ->and($exitRequest->fresh()->payout_attempts)->toBe(1);
});

it('requires a reason and permission to reverse a payout', function () {
    $member = exitTestMember();
    exitTestAccount($member, 1000);
    $admin = exitTestAdmin();

    $exitRequest = app(MembershipExitService::class)->submit($member, exitTestPayout());
    app(MembershipExitService::class)->approve($exitRequest, $admin);
    app(MembershipExitService::class)->confirmPayout($exitRequest->fresh(), $admin, 'TRF-1');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.membership-exits.reverse-payout', $exitRequest))
        ->assertSessionHasErrors('reason');

    expect($exitRequest->fresh()->status)->toBe('paid')
        ->and(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout_reversal:%')->exists())->toBeFalse();

    $auditor = exitTestAdminWithRole('auditor');

    $this->actingAs($auditor, 'admin')
        ->post(route('admin.membership-exits.reverse-payout', $exitRequest), [
            'reason' => 'Should be forbidden',
        ])
        ->assertForbidden();

    expect($exitRequest->fresh()->status)->toBe('paid')
        ->and(JournalEntry::where('idempotency_key', 'like', 'membership.exit.payout_reversal:%')->exists())->toBeFalse();
});
