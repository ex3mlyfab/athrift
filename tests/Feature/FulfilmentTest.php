<?php

use App\Commerce\OrderService;
use App\Enums\BatchStatus;
use App\Models\ActivityLog;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function mkt06Admin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function mkt06Batch(Product $product, int $quantity, float $unitCost, int $minutesAgo = 0): ProductBatch
{
    $batch = ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => $quantity,
        'quantity_current' => $quantity,
        'unit_cost' => $unitCost,
        'status' => BatchStatus::Active,
    ]);

    if ($minutesAgo > 0) {
        ProductBatch::whereKey($batch->id)->update(['created_at' => now()->subMinutes($minutesAgo)]);
    }

    return $batch->refresh();
}

function mkt06TwoBatchProduct(): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    mkt06Batch($product, 2, 1500, 10);
    mkt06Batch($product, 3, 1600, 5);

    return $product;
}

function mkt06CashOrder(Product $product, int $quantity = 2): Sale
{
    return app(OrderService::class)->placePosOrder(
        null,
        [['product' => $product, 'quantity' => $quantity]],
        'CASH',
        ['payment_method' => 'cash', 'customer_name' => 'Walk-in Buyer'],
    );
}

it('allocates an order across batches in fifo order with traceable movements', function () {
    $product = mkt06TwoBatchProduct();

    $order = mkt06CashOrder($product, 4);

    $items = $order->items()->orderBy('created_at')->get();
    $movements = InventoryTransaction::where('reference_type', Sale::class)
        ->where('reference_id', $order->id)
        ->where('type', 'OUT')
        ->orderBy('created_at')
        ->get();

    expect($order->status)->toBe('processing')
        ->and($items)->toHaveCount(2)
        ->and((int) $items[0]->quantity)->toBe(2)
        ->and((float) $items[0]->cost_at_sale)->toBe(1500.0)
        ->and((int) $items[1]->quantity)->toBe(2)
        ->and((float) $items[1]->cost_at_sale)->toBe(1600.0)
        ->and($movements)->toHaveCount(2)
        ->and($movements->sum('quantity'))->toBe(4)
        ->and($movements->every(fn ($movement) => $movement->quantity > 0))->toBeTrue()
        ->and($product->batches()->sum('quantity_current'))->toBe(1);

    foreach ($movements as $movement) {
        expect($items->contains(fn ($item) => $item->batch_id === $movement->batch_id
            && (int) $item->quantity === (int) $movement->quantity))->toBeTrue();
    }
});

it('rejects an order that exceeds available stock without creating a sale', function () {
    $product = mkt06TwoBatchProduct();

    expect(fn () => mkt06CashOrder($product, 6))
        ->toThrow(Exception::class);

    expect(Sale::count())->toBe(0)
        ->and($product->batches()->sum('quantity_current'))->toBe(5);
});

it('moves a pickup order through ready and fulfilled idempotently', function () {
    $product = mkt06TwoBatchProduct();
    $order = mkt06CashOrder($product, 1);
    $admin = mkt06Admin();

    $this->post(route('admin.commerce.orders.ready', $order))
        ->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.orders.ready', $order))->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('ready')
        ->and(ActivityLog::where('action', 'order.status.ready')->where('subject_id', $order->id)->count())->toBe(1);

    $this->post(route('admin.commerce.orders.fulfil', $order))
        ->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.orders.fulfil', $order))->assertSessionHasNoErrors();

    $order->refresh();

    expect($order->status)->toBe('fulfilled')
        ->and($order->fulfilled_at)->not->toBeNull()
        ->and(ActivityLog::where('action', 'order.status.fulfilled')->where('subject_id', $order->id)->count())->toBe(1)
        ->and(ActivityLog::where('action', 'order.status.ready')->where('actor_id', $admin->id)->exists())->toBeTrue();
});

it('cannot fulfil a pickup order before it is ready', function () {
    $product = mkt06TwoBatchProduct();
    $order = mkt06CashOrder($product, 1);
    mkt06Admin();

    $this->post(route('admin.commerce.orders.fulfil', $order))
        ->assertSessionHasErrors('order');

    expect($order->fresh()->status)->toBe('processing');
});

it('requires a delivery order to be dispatched before fulfilment', function () {
    $product = mkt06TwoBatchProduct();
    $member = User::factory()->create();

    $order = app(OrderService::class)->placePortalOrder(
        $member,
        [['product' => $product, 'quantity' => 1]],
        [
            'payment_method' => 'transfer',
            'idempotency_key' => (string) Str::uuid(),
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Marina Road, Lagos',
        ],
    );

    $admin = mkt06Admin();
    app(OrderService::class)->confirmPayment($order, $admin, 'TRX-1');

    $this->post(route('admin.commerce.orders.ready', $order))->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.orders.fulfil', $order))->assertSessionHasErrors('order');
    expect($order->fresh()->status)->toBe('ready');

    $this->post(route('admin.commerce.orders.dispatch', $order))->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe('dispatched');

    $this->post(route('admin.commerce.orders.fulfil', $order))->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('fulfilled')
        ->and($order->fresh()->fulfilled_at)->not->toBeNull();
});

it('refuses to dispatch a pickup order', function () {
    $product = mkt06TwoBatchProduct();
    $order = mkt06CashOrder($product, 1);
    mkt06Admin();

    $this->post(route('admin.commerce.orders.ready', $order))->assertSessionHasNoErrors();
    $this->post(route('admin.commerce.orders.dispatch', $order))->assertSessionHasErrors('order');

    expect($order->fresh()->status)->toBe('ready');
});

it('restores every allocated batch when a fulfilled order is refunded', function () {
    $product = mkt06TwoBatchProduct();
    $order = mkt06CashOrder($product, 4);
    mkt06Admin();

    $this->post(route('admin.commerce.orders.ready', $order))->assertSessionHasNoErrors();
    $this->post(route('admin.commerce.orders.fulfil', $order))->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.orders.refund', $order), ['reason' => 'All items returned'])
        ->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('refunded')
        ->and($product->batches()->sum('quantity_current'))->toBe(5)
        ->and(InventoryTransaction::where('reference_type', Sale::class)
            ->where('reference_id', $order->id)
            ->where('type', 'IN')
            ->sum('quantity'))->toBe(4);
});
