<?php

use App\Enums\BatchStatus;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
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

function gap02Member(float $balance = 10000): User
{
    $member = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Shop Wallet',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => $balance,
    ]);

    return $member;
}

function gap02Product(int $quantity = 5, float $price = 2000): Product
{
    $product = Product::factory()->create([
        'price' => $price,
        'is_active' => true,
        'is_inventory_tracked' => true,
        'loan_eligible' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => $quantity,
        'quantity_current' => $quantity,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function gap02LoanProduct(): LoanProduct
{
    return LoanProduct::factory()->create([
        'type' => 'itemized',
        'interest_rate' => 0,
        'max_tenure_months' => 12,
        'max_amount' => 50000,
        'is_active' => true,
    ]);
}

function gap02PlaceLoanOrder(User $member, Product $product, LoanProduct $loanProduct): Sale
{
    test()->actingAs($member)
        ->withSession(['portal.shop.cart' => [$product->id => 2]])
        ->post(route('portal.shop.checkout'), [
            'payment_method' => 'loan',
            'loan_product_id' => $loanProduct->id,
            'tenure_months' => 6,
            'idempotency_key' => 'gap02-'.uniqid(),
            'fulfilment_type' => 'pickup',
        ])->assertSessionHasNoErrors();

    return Sale::sole();
}

function gap02Admin(string $role = 'admin'): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

it('places a portal loan order without issuing the loan', function () {
    $member = gap02Member();
    $product = gap02Product();
    $loanProduct = gap02LoanProduct();

    $sale = gap02PlaceLoanOrder($member, $product, $loanProduct);
    $loan = Loan::sole();

    expect($sale->status)->toBe('pending_payment')
        ->and($sale->payment_status)->toBe('unpaid')
        ->and($sale->payment_method)->toBe('loan')
        ->and($sale->loan_id)->toBe($loan->id)
        ->and($loan->status)->toBe('pending')
        ->and($loan->approved_by_id)->toBeNull()
        ->and($loan->repayments()->count())->toBe(0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5)
        ->and(JournalEntry::count())->toBe(0);
});

it('issues the loan and settles the order when staff approve it', function () {
    $member = gap02Member();
    $product = gap02Product();
    $loanProduct = gap02LoanProduct();
    $sale = gap02PlaceLoanOrder($member, $product, $loanProduct);

    $admin = gap02Admin('loan_officer');

    $this->post(route('admin.commerce.orders.approve-loan', $sale))
        ->assertRedirect(route('admin.commerce.orders.show', $sale))
        ->assertSessionHasNoErrors();

    $sale->refresh();
    $loan = Loan::sole();

    expect($sale->status)->toBe('processing')
        ->and($sale->payment_status)->toBe('paid')
        ->and($loan->status)->toBe('active')
        ->and($loan->approved_by_id)->toBe($admin->id)
        ->and($loan->approved_at)->not->toBeNull()
        ->and($loan->repayments()->count())->toBe(6)
        ->and((float) $loan->repayments()->sum('amount'))->toBe(4000.0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(3)
        ->and(JournalEntry::where('status', 'posted')->count())->toBe(2)
        ->and(ActivityLog::where('action', 'order.loan.approved')->exists())->toBeTrue();

    expect($sale->payments()->where('status', 'confirmed')->count())->toBe(1);
});

it('does not issue the loan twice when approval is replayed', function () {
    $member = gap02Member();
    $product = gap02Product();
    $loanProduct = gap02LoanProduct();
    $sale = gap02PlaceLoanOrder($member, $product, $loanProduct);

    gap02Admin('loan_officer');

    $this->post(route('admin.commerce.orders.approve-loan', $sale))->assertSessionHasNoErrors();
    $this->post(route('admin.commerce.orders.approve-loan', $sale))
        ->assertSessionHasErrors('order');

    expect(Loan::count())->toBe(1)
        ->and(Loan::sole()->repayments()->count())->toBe(6)
        ->and(JournalEntry::where('status', 'posted')->count())->toBe(2)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(3);
});

it('rejects a pending loan order, frees the held stock, and rejects the loan', function () {
    $member = gap02Member();
    $product = gap02Product();
    $loanProduct = gap02LoanProduct();
    $sale = gap02PlaceLoanOrder($member, $product, $loanProduct);

    gap02Admin('loan_officer');

    $this->post(route('admin.commerce.orders.reject-loan', $sale), [
        'reason' => 'Member failed affordability check.',
    ])->assertRedirect(route('admin.commerce.orders.show', $sale))
        ->assertSessionHasNoErrors();

    $sale->refresh();

    expect($sale->status)->toBe('cancelled')
        ->and($sale->payment_status)->toBe('unpaid')
        ->and(Loan::sole()->status)->toBe('rejected')
        ->and(Loan::sole()->repayments()->count())->toBe(0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5)
        ->and(JournalEntry::count())->toBe(0)
        ->and($sale->payments()->where('status', 'failed')->count())->toBe(1);
});

it('blocks staff without the loan approval permission', function () {
    $member = gap02Member();
    $product = gap02Product();
    $loanProduct = gap02LoanProduct();
    $sale = gap02PlaceLoanOrder($member, $product, $loanProduct);

    gap02Admin('auditor');

    $this->post(route('admin.commerce.orders.approve-loan', $sale))->assertForbidden();

    expect(Loan::sole()->status)->toBe('pending')
        ->and(Loan::sole()->repayments()->count())->toBe(0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5);
});
