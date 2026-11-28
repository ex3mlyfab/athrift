<?php

use App\Enums\BatchStatus;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function mkt03MemberWithSavings(float $balance, float $minimum = 0): array
{
    $member = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Shop Wallet',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => $minimum,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => $balance,
    ]);

    return [$member, $account];
}

function mkt03Product(int $quantity = 5, float $price = 2000): Product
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

function mkt03Checkout(User $member, Product $product, array $overrides = [])
{
    return test()->actingAs($member)
        ->withSession(['portal.shop.cart' => [$product->id => 2]])
        ->post(route('portal.shop.checkout'), array_merge([
            'payment_method' => 'savings',
            'idempotency_key' => 'checkout-'.uniqid(),
            'fulfilment_type' => 'pickup',
        ], $overrides));
}

it('pays a savings order, moves stock, and posts the ledger', function () {
    [$member, $account] = mkt03MemberWithSavings(10000);
    $product = mkt03Product();

    mkt03Checkout($member, $product, [
        'savings_account_id' => $account->id,
        'idempotency_key' => 'checkout-savings-1',
    ])->assertSessionHasNoErrors();

    $sale = Sale::with('payments')->sole();

    expect($sale->channel)->toBe('portal')
        ->and($sale->status)->toBe('processing')
        ->and($sale->payment_status)->toBe('paid')
        ->and($sale->payment_method)->toBe('savings')
        ->and((float) $sale->total_amount)->toBe(4000.0)
        ->and($sale->order_no)->toMatch('/^ORD-\d{6}-\d{4}$/')
        ->and($sale->payments)->toHaveCount(1)
        ->and($sale->payments->first()->status)->toBe('confirmed')
        ->and((float) $account->fresh()->balance)->toBe(6000.0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(3)
        ->and(JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->exists())->toBeTrue()
        ->and(JournalEntry::where('idempotency_key', 'like', 'savings.withdrawal:%')->exists())->toBeTrue();
});

it('leaves transfer orders awaiting payment without moving stock', function () {
    [$member, $account] = mkt03MemberWithSavings(10000);
    $product = mkt03Product();

    mkt03Checkout($member, $product, [
        'payment_method' => 'transfer',
        'idempotency_key' => 'checkout-transfer-1',
    ])->assertSessionHasNoErrors();

    $sale = Sale::with('payments')->sole();

    expect($sale->status)->toBe('pending_payment')
        ->and($sale->payment_status)->toBe('unpaid')
        ->and($sale->payments->first()->status)->toBe('pending')
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5)
        ->and(JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->exists())->toBeFalse()
        ->and((float) $account->fresh()->balance)->toBe(10000.0);
});

it('leaves cash-on-pickup orders awaiting payment', function () {
    [$member] = mkt03MemberWithSavings(0);
    $product = mkt03Product();

    mkt03Checkout($member, $product, [
        'payment_method' => 'cash',
        'idempotency_key' => 'checkout-cash-1',
    ])->assertSessionHasNoErrors();

    expect(Sale::sole()->status)->toBe('pending_payment')
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5);
});

it('places a loan-financed order and waits for staff approval', function () {
    [$member] = mkt03MemberWithSavings(10000);
    $product = mkt03Product();
    $loanProduct = LoanProduct::factory()->create([
        'type' => 'itemized',
        'interest_rate' => 0,
        'max_tenure_months' => 12,
        'max_amount' => 50000,
        'is_active' => true,
    ]);

    mkt03Checkout($member, $product, [
        'payment_method' => 'loan',
        'loan_product_id' => $loanProduct->id,
        'tenure_months' => 6,
        'idempotency_key' => 'checkout-loan-1',
    ])->assertSessionHasNoErrors();

    $sale = Sale::sole();
    $loan = Loan::sole();

    expect($sale->status)->toBe('pending_payment')
        ->and($sale->payment_status)->toBe('unpaid')
        ->and($sale->loan_id)->toBe($loan->id)
        ->and($loan->user_id)->toBe($member->id)
        ->and($loan->status)->toBe('pending')
        ->and($loan->approved_by_id)->toBeNull()
        ->and((float) $loan->principal_amount)->toBe(4000.0)
        ->and($loan->repayments()->count())->toBe(0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5)
        ->and(JournalEntry::count())->toBe(0);
});

it('refuses to overdraw savings and rolls the order back', function () {
    [$member, $account] = mkt03MemberWithSavings(1000);
    $product = mkt03Product();

    mkt03Checkout($member, $product, [
        'savings_account_id' => $account->id,
        'idempotency_key' => 'checkout-overdraw-1',
    ])->assertSessionHasErrors('checkout');

    expect(Sale::count())->toBe(0)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(5)
        ->and((float) $account->fresh()->balance)->toBe(1000.0)
        ->and(JournalEntry::count())->toBe(0);
});

it('replays a checkout with the same idempotency key', function () {
    [$member, $account] = mkt03MemberWithSavings(10000);
    $product = mkt03Product();

    $payload = [
        'payment_method' => 'savings',
        'savings_account_id' => $account->id,
        'idempotency_key' => 'checkout-replay-1',
        'fulfilment_type' => 'pickup',
    ];

    mkt03Checkout($member, $product, $payload)->assertSessionHasNoErrors();
    mkt03Checkout($member, $product, $payload)->assertSessionHasNoErrors();

    expect(Sale::count())->toBe(1)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(3)
        ->and((float) $account->fresh()->balance)->toBe(6000.0);
});

it('ignores client supplied prices and totals', function () {
    [$member, $account] = mkt03MemberWithSavings(10000);
    $product = mkt03Product(5, 2000);

    mkt03Checkout($member, $product, [
        'savings_account_id' => $account->id,
        'idempotency_key' => 'checkout-tamper-1',
        'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 1]],
        'total_amount' => 1,
    ])->assertSessionHasNoErrors();

    $sale = Sale::with('items')->sole();

    expect((float) $sale->total_amount)->toBe(4000.0)
        ->and((float) $sale->items->first()->unit_price)->toBe(2000.0);
});

it('cannot oversell the last unit', function () {
    [$first, $firstAccount] = mkt03MemberWithSavings(10000);
    [$second, $secondAccount] = mkt03MemberWithSavings(10000);
    $product = mkt03Product(1, 2000);

    test()->actingAs($first)
        ->withSession(['portal.shop.cart' => [$product->id => 1]])
        ->post(route('portal.shop.checkout'), [
            'payment_method' => 'savings',
            'savings_account_id' => $firstAccount->id,
            'idempotency_key' => 'checkout-last-unit-1',
            'fulfilment_type' => 'pickup',
        ])->assertSessionHasNoErrors();

    test()->actingAs($second)
        ->withSession(['portal.shop.cart' => [$product->id => 1]])
        ->post(route('portal.shop.checkout'), [
            'payment_method' => 'savings',
            'savings_account_id' => $secondAccount->id,
            'idempotency_key' => 'checkout-last-unit-2',
            'fulfilment_type' => 'pickup',
        ])->assertSessionHasErrors();

    expect(Sale::count())->toBe(1)
        ->and((int) ProductBatch::sole()->quantity_current)->toBe(0)
        ->and((float) $secondAccount->fresh()->balance)->toBe(10000.0);
});
