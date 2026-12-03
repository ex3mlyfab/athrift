<?php

use App\Enums\BatchStatus;
use App\Models\GoodsReceivedNote;
use App\Models\LedgerLine;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function sec15LoginAdmin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function sec15CashSalePayload(Product $product, int $quantity): array
{
    return [
        'is_walk_in' => true,
        'customer_name' => 'Walk-in',
        'sale_type' => 'CASH',
        'payment_method' => 'cash',
        'items' => [
            ['product_id' => $product->id, 'quantity' => $quantity],
        ],
    ];
}

function sec15LatestSale(): Sale
{
    return Sale::orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
}

function sec15SaleCogs(Sale $sale): float
{
    return (float) LedgerLine::where('reference_type', Sale::class)
        ->where('reference_id', $sale->id)
        ->where('type', 'debit')
        ->whereHas('account', fn ($query) => $query->where('code', '5300'))
        ->sum('amount');
}

it('deducts GRN-received batches and flips them to depleted at zero', function () {
    $maker = sec15LoginAdmin();
    $checker = sec15LoginAdmin();
    $supplier = Supplier::create(['name' => 'Acme Supplies', 'status' => 'active']);
    $store = Store::create(['name' => 'Main Store', 'is_active' => true]);
    $product = Product::factory()->create(['price' => 2500, 'is_inventory_tracked' => true]);

    $this->actingAs($maker, 'admin')->post(route('admin.commerce.grn.store'), [
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'accepted_quantity' => 3, 'unit_cost' => '1500.0000'],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $grn = GoodsReceivedNote::sole();

    $this->actingAs($checker, 'admin')
        ->post(route('admin.commerce.grn.confirm', $grn->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $batch = ProductBatch::sole();

    expect($batch->status)->toBe(BatchStatus::Active)
        ->and($batch->quantity_current)->toBe(3)
        ->and($grn->fresh()->received_by_id)->toBe($maker->id)
        ->and($grn->fresh()->confirmed_by_id)->toBe($checker->id);

    $this->post(route('admin.commerce.pos.checkout'), sec15CashSalePayload($product, 2))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $firstSale = sec15LatestSale();

    expect($batch->fresh()->quantity_current)->toBe(1)
        ->and($batch->fresh()->status)->toBe(BatchStatus::Active)
        ->and(sec15SaleCogs($firstSale))->toBe(3000.0);

    $this->post(route('admin.commerce.pos.checkout'), sec15CashSalePayload($product, 1))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($batch->fresh()->quantity_current)->toBe(0)
        ->and($batch->fresh()->status)->toBe(BatchStatus::Depleted)
        ->and(sec15SaleCogs(sec15LatestSale()))->toBe(1500.0);
});

it('consumes batches oldest first and posts their cost as COGS', function () {
    sec15LoginAdmin();

    $product = Product::factory()->create(['price' => 4000, 'is_inventory_tracked' => true]);

    $older = ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 2,
        'quantity_current' => 2,
        'unit_cost' => 1000,
        'status' => BatchStatus::Active,
    ]);
    $older->forceFill(['created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)])->save();

    $newer = ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 5,
        'quantity_current' => 5,
        'unit_cost' => 2500,
        'status' => BatchStatus::Active,
    ]);
    $newer->forceFill(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()])->save();

    $this->post(route('admin.commerce.pos.checkout'), sec15CashSalePayload($product, 3))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sale = sec15LatestSale();
    $quantitiesByBatch = SaleItem::where('sale_id', $sale->id)->pluck('quantity', 'batch_id');

    expect($older->fresh()->quantity_current)->toBe(0)
        ->and($older->fresh()->status)->toBe(BatchStatus::Depleted)
        ->and($newer->fresh()->quantity_current)->toBe(4)
        ->and($newer->fresh()->status)->toBe(BatchStatus::Active)
        ->and($quantitiesByBatch[$older->id])->toBe(2)
        ->and($quantitiesByBatch[$newer->id])->toBe(1)
        ->and(sec15SaleCogs($sale))->toBe(4500.0);
});

it('uses the same active status when stock is received through the inventory service', function () {
    $product = Product::factory()->create(['is_inventory_tracked' => true]);

    $batch = app(InventoryService::class)->receiveStock($product, 4, 1200);

    expect($batch->status)->toBe(BatchStatus::Active)
        ->and($batch->quantity_current)->toBe(4);
});
