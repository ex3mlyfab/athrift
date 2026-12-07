<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanDisbursement;
use App\Models\LoanProduct;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\LoanDisbursementService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function ldCashProduct(array $attributes = []): LoanProduct
{
    return LoanProduct::factory()->create(array_merge([
        'type' => 'cash',
        'interest_rate' => 2,
        'processing_fee' => 500,
        'max_tenure_months' => 12,
        'max_amount' => null,
        'is_active' => true,
    ], $attributes));
}

function ldGiveSavings(User $user, float $balance = 1000000): void
{
    $plan = SavingsPlan::firstOrCreate(
        ['name' => 'Test Savings Plan'],
        ['interest_rate' => 5.0, 'minimum_balance' => 0, 'type' => 'regular'],
    );

    UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'balance' => $balance,
        'status' => 'active',
    ]);
}

beforeEach(function () {
    $this->withoutMiddleware(Authorize::class);
    Notification::fake();

    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->member = User::factory()->create(['type' => 'member', 'status' => 'active']);
    $this->guarantorIds = User::factory()->count(2)->create([
        'type' => 'member',
        'status' => 'active',
    ])->modelKeys();
    ldGiveSavings($this->member);
});

it('stores a one-time interest cash application with equal monthly repayments', function () {
    $product = ldCashProduct();

    $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 12000,
        'tenure_months' => 12,
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
        'guarantor_ids' => $this->guarantorIds,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $loan = Loan::where('user_id', $this->member->id)->firstOrFail();

    expect((float) $loan->principal_amount)->toBe(12000.0)
        ->and((float) $loan->total_interest)->toBe(240.0)
        ->and((float) $loan->total_payable)->toBe(12240.0)
        ->and((float) $loan->balance)->toBe(12240.0)
        ->and($loan->interest_upfront)->toBeFalse()
        ->and($loan->interest_rate_category)->toBe('product')
        ->and($loan->payout_bank_name)->toBe('GTBank')
        ->and($loan->payout_account_number)->toBe('0123456789')
        ->and($loan->guarantors()->count())->toBe(2);
});

it('requires payout bank details for cash loans', function () {
    $product = ldCashProduct();

    $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 12000,
        'tenure_months' => 12,
        'guarantor_ids' => $this->guarantorIds,
    ])->assertSessionHasErrors(['payout_bank_name', 'payout_account_name', 'payout_account_number']);

    $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 12000,
        'tenure_months' => 12,
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '12345',
        'guarantor_ids' => $this->guarantorIds,
    ])->assertSessionHasErrors(['payout_account_number']);

    expect(Loan::count())->toBe(0);
});

it('includes one-time interest in the repayment amount without netting it from cash disbursement', function () {
    $product = ldCashProduct(['interest_rate' => 100, 'processing_fee' => 0]);

    $this->actingAs($this->member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 1000,
        'tenure_months' => 1,
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
        'guarantor_ids' => $this->guarantorIds,
    ])->assertSessionHasNoErrors();

    $loan = Loan::sole();

    expect((float) $loan->total_interest)->toBe(1000.0)
        ->and((float) $loan->total_payable)->toBe(2000.0)
        ->and((float) $loan->balance)->toBe(2000.0)
        ->and($loan->interest_upfront)->toBeFalse();
});

it('prepares exactly one disbursement when a cash loan is approved', function () {
    $product = ldCashProduct();
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => true,
        'principal_amount' => 12000,
        'total_interest' => 1200,
        'total_payable' => 12000,
        'balance' => 12000,
        'tenure_months' => 12,
        'status' => 'pending',
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
    ]);

    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/approve")
        ->assertSessionHasNoErrors();

    $disbursement = LoanDisbursement::where('loan_id', $loan->id)->sole();

    expect($disbursement->status)->toBe(LoanDisbursement::STATUS_PREPARED)
        ->and($disbursement->reference)->toStartWith('LD-')
        ->and((float) $disbursement->gross_amount)->toBe(12000.0)
        ->and((float) $disbursement->flat_interest)->toBe(1200.0)
        ->and((float) $disbursement->processing_fee)->toBe(500.0)
        ->and((float) $disbursement->net_amount)->toBe(10300.0)
        ->and($disbursement->bank_name)->toBe('GTBank')
        ->and($disbursement->prepared_by_id)->toBe($this->admin->id);
});

it('prepares a cash disbursement without deducting the one-time repayment interest', function () {
    $product = ldCashProduct();
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => false,
        'principal_amount' => 12000,
        'total_interest' => 240,
        'total_payable' => 12240,
        'balance' => 12240,
        'tenure_months' => 12,
        'status' => 'pending',
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Test Member',
        'payout_account_number' => '0123456789',
    ]);

    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/approve")
        ->assertSessionHasNoErrors();

    $disbursement = LoanDisbursement::where('loan_id', $loan->id)->sole();

    expect((float) $disbursement->gross_amount)->toBe(12000.0)
        ->and((float) $disbursement->flat_interest)->toBe(0.0)
        ->and((float) $disbursement->processing_fee)->toBe(500.0)
        ->and((float) $disbursement->net_amount)->toBe(11500.0)
        ->and($disbursement->account_number)->toBe('0123456789');

    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/approve")
        ->assertSessionHasErrors(['error']);

    expect(LoanDisbursement::where('loan_id', $loan->id)->count())->toBe(1);
});

it('does not prepare disbursements for itemized or legacy cash loans', function () {
    $itemized = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_type' => 'itemized',
        'status' => 'pending',
    ]);

    $legacy = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_type' => 'cash',
        'interest_upfront' => false,
        'status' => 'pending',
    ]);

    $this->actingAs($this->admin, 'admin')->post("/admin/loans/{$itemized->id}/approve");
    $this->actingAs($this->admin, 'admin')->post("/admin/loans/{$legacy->id}/approve");

    expect(LoanDisbursement::count())->toBe(0);
});

it('posts the net cash journal and completes the disbursement', function () {
    $product = ldCashProduct();
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => true,
        'principal_amount' => 12000,
        'total_interest' => 1200,
        'total_payable' => 12000,
        'balance' => 12000,
        'tenure_months' => 12,
        'status' => 'approved',
        'approved_by_id' => $this->admin->id,
        'approved_at' => now(),
    ]);

    app(LoanDisbursementService::class)
        ->prepareForApproval($loan, $this->admin);

    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/disburse")
        ->assertSessionHasNoErrors();

    $receivable = Account::where('code', '1300')->firstOrFail();
    $bank = Account::where('code', '1000')->firstOrFail();
    $interestRevenue = Account::where('code', '4000')->firstOrFail();
    $feeRevenue = Account::where('code', '4100')->firstOrFail();

    $this->assertDatabaseHas('ledger_lines', [
        'account_id' => $receivable->id,
        'type' => 'debit',
        'amount' => 12000,
    ]);

    $this->assertDatabaseHas('ledger_lines', [
        'account_id' => $bank->id,
        'type' => 'credit',
        'amount' => 10800,
    ]);

    $this->assertDatabaseHas('ledger_lines', [
        'account_id' => $interestRevenue->id,
        'type' => 'credit',
        'amount' => 1200,
    ]);

    $this->assertDatabaseHas('ledger_lines', [
        'account_id' => $feeRevenue->id,
        'type' => 'credit',
        'amount' => 500,
    ]);

    $disbursement = LoanDisbursement::where('loan_id', $loan->id)->sole();

    expect($disbursement->status)->toBe(LoanDisbursement::STATUS_COMPLETED)
        ->and($disbursement->completed_by_id)->toBe($this->admin->id)
        ->and($disbursement->completed_at)->not->toBeNull();
});

it('generates a principal-only schedule and completes the loan after repayment', function () {
    $product = ldCashProduct();
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => true,
        'principal_amount' => 12000,
        'total_interest' => 1200,
        'total_payable' => 12000,
        'balance' => 12000,
        'tenure_months' => 12,
        'status' => 'approved',
        'approved_by_id' => $this->admin->id,
        'approved_at' => now(),
    ]);

    app(LoanDisbursementService::class)->prepareForApproval($loan, $this->admin);

    $this->actingAs($this->admin, 'admin')->post("/admin/loans/{$loan->id}/disburse");

    $repayments = $loan->repayments()->orderBy('due_date')->get();

    expect($repayments)->toHaveCount(12)
        ->and($repayments->sum(fn ($repayment) => (float) $repayment->principal_portion))->toBe(12000.0)
        ->and($repayments->sum(fn ($repayment) => (float) $repayment->interest_portion))->toBe(0.0)
        ->and((float) $repayments->first()->amount)->toBe(1000.0);

    foreach ($repayments as $repayment) {
        $this->actingAs($this->admin, 'admin')->post(
            "/admin/loans/repayments/{$repayment->id}/record",
            ['payment_method' => 'bank_transfer'],
        );
    }

    expect($loan->fresh()->status)->toBe('completed')
        ->and((float) $loan->fresh()->balance)->toBe(0.0);
});

it('rejects a second disbursement attempt', function () {
    $product = ldCashProduct();
    $loan = Loan::factory()->create([
        'user_id' => $this->member->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => true,
        'principal_amount' => 12000,
        'total_interest' => 1200,
        'total_payable' => 12000,
        'balance' => 12000,
        'tenure_months' => 12,
        'status' => 'approved',
        'approved_by_id' => $this->admin->id,
        'approved_at' => now(),
    ]);

    app(LoanDisbursementService::class)->prepareForApproval($loan, $this->admin);

    $this->actingAs($this->admin, 'admin')->post("/admin/loans/{$loan->id}/disburse");
    $this->actingAs($this->admin, 'admin')
        ->post("/admin/loans/{$loan->id}/disburse")
        ->assertSessionHasErrors(['error']);

    expect($loan->fresh()->status)->toBe('active')
        ->and(Account::where('code', '1000')->firstOrFail()->ledgerLines()->count())->toBeGreaterThan(0);
});
