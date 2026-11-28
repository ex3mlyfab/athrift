<?php

use App\Commerce\OrderService;
use App\Enums\BatchStatus;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
    config(['commerce.delivery.fee' => 500]);
});

function mkt09Product(): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function mkt09FundedMember(float $balance = 10000): User
{
    $member = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Regular Savings',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
        'is_default' => true,
    ]);

    UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => $balance,
        'status' => 'active',
    ]);

    return $member;
}

function mkt09Amount(JournalEntry $journal, string $code, string $type): float
{
    $accountId = Account::where('code', $code)->value('id');
    $line = $journal->lines->first(fn ($candidate) => $candidate->account_id === $accountId && $candidate->type === $type);

    return $line === null ? 0.0 : (float) $line->amount;
}

it('adds the configured delivery fee to delivery orders only', function () {
    $product = mkt09Product();

    $delivery = app(OrderService::class)->placePortalOrder(
        User::factory()->create(),
        [['product' => $product, 'quantity' => 2]],
        [
            'payment_method' => 'transfer',
            'idempotency_key' => (string) Str::uuid(),
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Adeola Street, Lagos',
        ],
    );

    $pickup = app(OrderService::class)->placePortalOrder(
        User::factory()->create(),
        [['product' => $product, 'quantity' => 2]],
        [
            'payment_method' => 'transfer',
            'idempotency_key' => (string) Str::uuid(),
            'fulfilment_type' => 'pickup',
        ],
    );

    expect((float) $delivery->subtotal)->toBe(4000.0)
        ->and((float) $delivery->delivery_fee)->toBe(500.0)
        ->and((float) $delivery->total_amount)->toBe(4500.0)
        ->and((float) $pickup->subtotal)->toBe(4000.0)
        ->and((float) $pickup->delivery_fee)->toBe(0.0)
        ->and((float) $pickup->total_amount)->toBe(4000.0)
        ->and((float) $delivery->payments()->sole()->amount)->toBe(4500.0);
});

it('splits delivery income from goods revenue when the sale posts', function () {
    $product = mkt09Product();
    $member = mkt09FundedMember();

    $order = app(OrderService::class)->placePortalOrder(
        $member,
        [['product' => $product, 'quantity' => 2]],
        [
            'payment_method' => 'savings',
            'idempotency_key' => (string) Str::uuid(),
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Adeola Street, Lagos',
        ],
    );

    $journal = JournalEntry::where('idempotency_key', 'sale:'.$order->id)->sole();

    expect($journal->lines)->toHaveCount(3)
        ->and(mkt09Amount($journal, '1000', 'debit'))->toBe(4500.0)
        ->and(mkt09Amount($journal, '4300', 'credit'))->toBe(4000.0)
        ->and(mkt09Amount($journal, '4600', 'credit'))->toBe(500.0);
});

it('keeps counter sales free of delivery income', function () {
    $product = mkt09Product();

    $order = app(OrderService::class)->placePosOrder(
        null,
        [['product' => $product, 'quantity' => 1]],
        'CASH',
        ['payment_method' => 'cash', 'customer_name' => 'Walk-in Buyer'],
    );

    $journal = JournalEntry::where('idempotency_key', 'sale:'.$order->id)->sole();

    expect((float) $order->delivery_fee)->toBe(0.0)
        ->and($journal->lines)->toHaveCount(2)
        ->and(mkt09Amount($journal, '4300', 'credit'))->toBe(2000.0);
});

it('rejects delivery orders without an address', function () {
    $product = mkt09Product();

    expect(fn () => app(OrderService::class)->placePortalOrder(
        User::factory()->create(),
        [['product' => $product, 'quantity' => 1]],
        [
            'payment_method' => 'transfer',
            'idempotency_key' => (string) Str::uuid(),
            'fulfilment_type' => 'delivery',
        ],
    ))->toThrow(DomainException::class, 'Enter a delivery address for this order.');

    expect(Sale::count())->toBe(0);
});

it('reverses the delivery fee separately and refunds a savings order back to savings', function () {
    $product = mkt09Product();
    $member = mkt09FundedMember(10000);
    $admin = User::factory()->admin()->create();

    $order = app(OrderService::class)->placePortalOrder(
        $member,
        [['product' => $product, 'quantity' => 2]],
        [
            'payment_method' => 'savings',
            'idempotency_key' => (string) Str::uuid(),
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Adeola Street, Lagos',
        ],
    );

    expect((float) $member->savingsAccounts()->sole()->balance)->toBe(5500.0);

    app(OrderService::class)->refund($order, $admin, 'Customer changed their mind');

    $journal = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':refund:'.$order->id)->sole();

    expect(mkt09Amount($journal, '4300', 'debit'))->toBe(4000.0)
        ->and(mkt09Amount($journal, '4600', 'debit'))->toBe(500.0)
        ->and(mkt09Amount($journal, '1000', 'credit'))->toBe(4500.0)
        ->and((float) $member->savingsAccounts()->sole()->balance)->toBe(10000.0);
});
