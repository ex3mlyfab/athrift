<?php

use App\Enums\BatchStatus;
use App\Models\InventoryTransaction;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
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

function sec13LoginAdmin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function sec13MemberWithSavings(float $balance): User
{
    $member = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Auto Save',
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

function sec13StockedProduct(int $quantity = 10): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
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

function sec13LoanProduct(int $maxTenure = 12, float $maxAmount = 50000): LoanProduct
{
    return LoanProduct::factory()->create([
        'name' => 'POS Goods Loan',
        'type' => 'itemized',
        'interest_rate' => 0,
        'max_tenure_months' => $maxTenure,
        'max_amount' => $maxAmount,
        'is_active' => true,
    ]);
}

function sec13Payload(User $member, Product $product, LoanProduct $loanProduct, int $tenure = 6, int $quantity = 2): array
{
    return [
        'is_walk_in' => false,
        'member_id' => $member->id,
        'sale_type' => 'LOAN',
        'loan_product_id' => $loanProduct->id,
        'tenure_months' => $tenure,
        'items' => [
            ['product_id' => $product->id, 'quantity' => $quantity],
        ],
    ];
}

it('creates a valid loan and sale when checking out in LOAN mode', function () {
    $admin = sec13LoginAdmin();

    $member = sec13MemberWithSavings(10000);
    $loanProduct = sec13LoanProduct();
    $product = sec13StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), sec13Payload($member, $product, $loanProduct))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $loan = Loan::sole();

    expect($loan->user_id)->toBe($member->id)
        ->and($loan->loan_product_id)->toBe($loanProduct->id)
        ->and($loan->loan_type)->toBe('itemized')
        ->and((float) $loan->principal_amount)->toBe(4000.0)
        ->and($loan->tenure_months)->toBe(6)
        ->and((float) $loan->total_payable)->toBe(4000.0)
        ->and((float) $loan->balance)->toBe(4000.0)
        ->and($loan->status)->toBe('active')
        ->and($loan->approved_by_id)->toBe($admin->id)
        ->and($loan->approved_at)->not->toBeNull()
        ->and($loan->disbursed_at)->not->toBeNull()
        ->and($loan->items()->count())->toBe(1);

    expect($loan->repayments()->count())->toBe(6)
        ->and((float) $loan->repayments()->sum('amount'))->toBe(4000.0)
        ->and((float) $loan->repayments()->sum('principal_portion'))->toBe(4000.0)
        ->and((float) $loan->repayments()->sum('interest_portion'))->toBe(0.0)
        ->and($loan->repayments()->orderBy('due_date')->first()->due_date->toDateString())
        ->toBe($loan->disbursed_at->copy()->addMonthNoOverflow()->toDateString());

    $sale = Sale::sole();

    expect((float) $sale->total_amount)->toBe(4000.0)
        ->and(SaleItem::where('sale_id', $sale->id)->sum('quantity'))->toBe(2)
        ->and((float) $product->batches()->first()->quantity_current)->toBe(8.0)
        ->and(InventoryTransaction::where('reference_type', Sale::class)->count())->toBe(1)
        ->and(JournalEntry::where('status', 'posted')->count())->toBe(2)
        ->and(LoanProduct::count())->toBe(1);
});

it('rejects a LOAN sale for a member without savings', function () {
    sec13LoginAdmin();

    $member = User::factory()->create();
    $loanProduct = sec13LoanProduct();
    $product = sec13StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), sec13Payload($member, $product, $loanProduct))
        ->assertSessionHasErrors(['sale' => 'You must have active savings to apply for a loan.']);

    expect(Loan::count())->toBe(0)
        ->and(Sale::count())->toBe(0)
        ->and((float) $product->batches()->first()->quantity_current)->toBe(10.0)
        ->and(JournalEntry::count())->toBe(0);
});

it('rejects a LOAN sale whose tenure or total exceeds the product limits', function () {
    sec13LoginAdmin();

    $member = sec13MemberWithSavings(10000);
    $loanProduct = sec13LoanProduct(maxTenure: 12);
    $product = sec13StockedProduct();

    $this->post(
        route('admin.commerce.pos.checkout'),
        sec13Payload($member, $product, $loanProduct, tenure: 13),
    )->assertSessionHasErrors('sale');

    $this->post(
        route('admin.commerce.pos.checkout'),
        sec13Payload($member, $product, $loanProduct, quantity: 11),
    )->assertSessionHasErrors('sale');

    expect(Loan::count())->toBe(0)
        ->and(Sale::count())->toBe(0)
        ->and((float) $product->batches()->first()->quantity_current)->toBe(10.0);
});
