<?php

use App\Enums\BatchStatus;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function sec14LoginAdmin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function sec14StockedProduct(): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 5,
        'quantity_current' => 5,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

it('persists walk-in customer details on the sale', function () {
    sec14LoginAdmin();
    $product = sec14StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => true,
        'customer_name' => 'Ada Obi',
        'customer_phone' => '08030000000',
        'sale_type' => 'CASH',
        'payment_method' => 'cash',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::sole();

    expect($sale->member_id)->toBeNull()
        ->and($sale->customer_name)->toBe('Ada Obi')
        ->and($sale->customer_phone)->toBe('08030000000')
        ->and($sale->sale_type)->toBe('CASH');
});

it('leaves walk-in customer columns null for a member sale', function () {
    sec14LoginAdmin();
    $member = User::factory()->create();
    $product = sec14StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => false,
        'member_id' => $member->id,
        'sale_type' => 'CASH',
        'payment_method' => 'transfer',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::sole();

    expect($sale->member_id)->toBe($member->id)
        ->and($sale->customer_name)->toBeNull()
        ->and($sale->customer_phone)->toBeNull();
});

it('records the order number, payment, and processing state for a POS sale', function () {
    sec14LoginAdmin();
    $product = sec14StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => true,
        'sale_type' => 'CASH',
        'payment_method' => 'cash',
        'idempotency_key' => 'pos-test-order-1',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::with('payments')->sole();

    expect($sale->order_no)->toMatch('/^ORD-\d{6}-\d{4}$/')
        ->and($sale->channel)->toBe('pos')
        ->and($sale->payment_status)->toBe('paid')
        ->and($sale->status)->toBe('processing')
        ->and($sale->payments)->toHaveCount(1)
        ->and($sale->payments->first()->method)->toBe('cash')
        ->and($sale->payments->first()->status)->toBe('confirmed');
});

it('replays a POS checkout with the same idempotency key', function () {
    sec14LoginAdmin();
    $product = sec14StockedProduct();

    $payload = [
        'is_walk_in' => true,
        'sale_type' => 'CASH',
        'payment_method' => 'cash',
        'idempotency_key' => 'pos-test-replay-1',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ];

    $this->post(route('admin.commerce.pos.checkout'), $payload)->assertSessionHasNoErrors();
    $this->post(route('admin.commerce.pos.checkout'), $payload)->assertSessionHasNoErrors();

    expect(Sale::count())->toBe(1)
        ->and(Sale::sole()->items()->sum('quantity'))->toBe(1);
});
