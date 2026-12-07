<?php

use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\Role;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(Authorize::class);
    Notification::fake();

    // Setup Admin
    $this->admin = User::factory()->create([
        'type' => 'admin',
        'status' => 'active',
    ]);

    // Assign Role so admin routes work
    $role = Role::firstOrCreate(['name' => 'admin'], [
        'module' => 'system',
        'label' => 'Admin',
    ]);
    $this->admin->roles()->attach($role, [
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
    ]);

    // Gate mocks for admin authorization
    Gate::define('loans.view', fn () => true);
    Gate::define('loans.apply', fn () => true);
    Gate::define('loans.approve', fn () => true);
    Gate::define('loans.reject', fn () => true);
    Gate::define('loans.disburse', fn () => true);

    // Setup Member
    $this->member = User::factory()->create([
        'type' => 'member',
        'status' => 'active',
    ]);
    $this->guarantorIds = User::factory()->count(2)->create([
        'type' => 'member',
        'status' => 'active',
    ])->modelKeys();
});

it('allows admin to create loan products', function () {
    $response = $this->actingAs($this->admin, 'admin')->post('/admin/loans/products', [
        'name' => 'Business Loan',
        'type' => 'cash',
        'interest_rate' => '5.50',
        'max_tenure_months' => 12,
        'max_amount' => 500000,
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertDatabaseHas('loan_products', [
        'name' => 'Business Loan',
        'type' => 'cash',
        'interest_rate' => 5.50,
        'max_tenure_months' => 12,
        'max_amount' => 500000,
    ]);
});

it('prevents member from applying if they have no savings', function () {
    $product = LoanProduct::factory()->create();

    $response = $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 10000,
        'tenure_months' => 6,
        'guarantor_ids' => $this->guarantorIds,
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
    ]);

    $response->assertSessionHasErrors(['error']);
});

it('requires two distinct active members other than the applicant as cash guarantors', function () {
    $product = LoanProduct::factory()->create(['type' => 'cash']);
    $inactiveMember = User::factory()->create([
        'type' => 'member',
        'status' => 'inactive',
    ]);

    $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 10000,
        'tenure_months' => 6,
        'guarantor_ids' => [$this->member->id, $inactiveMember->id],
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
    ])->assertSessionHasErrors(['guarantor_ids.0', 'guarantor_ids.1']);

    $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 10000,
        'tenure_months' => 6,
        'guarantor_ids' => [$this->guarantorIds[0], $this->guarantorIds[0]],
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
    ])->assertSessionHasErrors(['guarantor_ids.1']);

    expect(Loan::count())->toBe(0);
});

it('searches active members for guarantors without returning the applicant', function () {
    $guarantor = User::factory()->create([
        'type' => 'member',
        'status' => 'active',
        'first_name' => 'Ada',
        'last_name' => 'Cooper',
        'ippis_no' => 'IPPIS-42',
    ]);
    User::factory()->create([
        'type' => 'member',
        'status' => 'inactive',
        'first_name' => 'Ada',
        'last_name' => 'Inactive',
    ]);

    $this->actingAs($this->member)
        ->getJson(route('portal.loans.guarantors.search', ['q' => 'Ada']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonFragment([
            'id' => $guarantor->id,
            'name' => 'Ada Cooper',
            'ippis_no' => 'IPPIS-42',
        ]);
});

it('allows member to apply for loan within 200% savings limit', function () {
    $product = LoanProduct::factory()->create([
        'interest_rate' => 10,
        'max_tenure_months' => 12,
    ]);

    // Give member 50,000 savings
    $plan = SavingsPlan::create([
        'name' => 'General Savings',
        'interest_rate' => 5.0,
        'minimum_balance' => 0,
        'type' => 'regular',
    ]);
    UserSavingsAccount::create([
        'user_id' => $this->member->id,
        'savings_plan_id' => $plan->id,
        'balance' => 50000,
        'status' => 'active',
    ]);

    // Max eligible is 100,000
    $response = $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 80000, // Valid
        'tenure_months' => 6,
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
        'guarantor_ids' => $this->guarantorIds,
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertDatabaseHas('loans', [
        'user_id' => $this->member->id,
        'principal_amount' => 80000,
        'status' => 'pending',
        'interest_upfront' => false,
    ]);
    $this->assertDatabaseCount('loan_guarantors', 2);
});

it('handles full loan disbursement and generates repayment schedule', function () {
    $product = LoanProduct::factory()->create([
        'interest_rate' => 10,
        'max_tenure_months' => 12,
    ]);

    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'principal_amount' => 12000,
        'tenure_months' => 12,
        'total_interest' => 1200,
        'total_payable' => 13200,
        'balance' => 13200,
        'status' => 'approved',
    ]);

    // Seed the accounting chart and purpose mappings so the ledger can post
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $this->withoutExceptionHandling();
    $response = $this->actingAs($this->admin, 'admin')->post("/admin/loans/{$loan->id}/disburse");

    $response->assertSessionHasNoErrors();

    // Check loan status
    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'active',
    ]);

    // Check repayment schedule generation (12 months = 12 records)
    $this->assertDatabaseCount('loan_repayments', 12);

    // Check first repayment amount (13200 / 12 = 1100)
    $this->assertDatabaseHas('loan_repayments', [
        'loan_id' => $loan->id,
        'amount' => 1100,
    ]);

    // Check accounting ledger
    $this->assertDatabaseHas('ledger_lines', [
        'account_id' => Account::where('code', '1300')->first()->id,
        'type' => 'debit',
        'amount' => 12000,
    ]);

    $this->assertDatabaseHas('ledger_lines', [
        'account_id' => Account::where('code', '1000')->first()->id,
        'type' => 'credit',
        'amount' => 12000,
    ]);
});

it('refuses to approve a sale-linked loan from the loan queue', function () {
    $product = LoanProduct::factory()->create(['type' => 'itemized']);
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'itemized',
        'principal_amount' => 4000,
        'tenure_months' => 6,
        'balance' => 4000,
        'status' => 'pending',
    ]);
    $loan->items()->create([
        'product_id' => Product::factory()->create()->id,
        'quantity' => 2,
        'unit_price' => 2000,
        'total_price' => 4000,
    ]);

    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/approve")
        ->assertSessionHasErrors('error');

    expect($loan->fresh()->status)->toBe('pending');
});

it('refuses to disburse a sale-linked loan as cash', function () {
    $product = LoanProduct::factory()->create(['type' => 'itemized']);
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'itemized',
        'principal_amount' => 4000,
        'tenure_months' => 6,
        'balance' => 4000,
        'status' => 'approved',
    ]);
    $loan->items()->create([
        'product_id' => Product::factory()->create()->id,
        'quantity' => 2,
        'unit_price' => 2000,
        'total_price' => 4000,
    ]);

    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/disburse")
        ->assertSessionHasErrors('error');

    expect($loan->fresh()->status)->toBe('approved');
});
