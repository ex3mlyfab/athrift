<?php

use App\Commerce\MarketplaceReportService;
use App\Commerce\OrderNumber;
use App\Commerce\OrderService;
use App\Commerce\ReturnService;
use App\Enums\BatchStatus;
use App\Models\Account;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
    config([
        'commerce.delivery.fee' => 500,
        'commerce.reports.slow_mover_days' => 30,
        'commerce.reports.low_stock_threshold' => 5,
    ]);
});

function mkt10Admin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function mkt10Actor(string $role): User
{
    $user = User::factory()->admin()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($user);

    return $user;
}

function mkt10Product(string $name, ProductCategory $category, float $price, int $quantity, float $cost): Product
{
    $product = Product::factory()->create([
        'name' => $name,
        'category_id' => $category->id,
        'price' => $price,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => $quantity,
        'quantity_current' => $quantity,
        'unit_cost' => $cost,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function mkt10Member(float $balance = 50000): User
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

function mkt10Net(string $code): float
{
    $account = Account::where('code', $code)->sole();

    return round((float) $account->ledgerLines()
        ->whereHas('journalEntry', fn ($query) => $query->onLedger())
        ->get()
        ->sum(fn ($line): float => $line->type === 'debit' ? (float) $line->amount : -(float) $line->amount), 2);
}

function mkt10Fulfil(Sale $sale, User $staff): Sale
{
    $orders = app(OrderService::class);
    $orders->markReady($sale, $staff);

    return $orders->fulfil($sale->refresh(), $staff);
}

/**
 * @return array<string, mixed>
 */
function mkt10ManualSale(string $status, Product $product, CarbonImmutable $placedAt): Sale
{
    $sale = Sale::create([
        'order_no' => OrderNumber::next(),
        'sale_type' => 'CASH',
        'channel' => 'pos',
        'payment_method' => 'cash',
        'payment_status' => $status,
        'total_amount' => $product->price,
        'subtotal' => $product->price,
        'status' => $status,
        'sale_date' => $placedAt,
        'placed_at' => $placedAt,
    ]);

    SaleItem::create([
        'sale_id' => $sale->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => $product->price,
        'cost_at_sale' => 1500,
        'subtotal' => $product->price,
    ]);

    return $sale;
}

/**
 * Mixed dataset: two settled orders, one fully returned order, an unpaid
 * portal order, a draft and a cancelled record, plus an out-of-period sale.
 *
 * @return array<string, mixed>
 */
function mkt10Dataset(): array
{
    $fabricCategory = ProductCategory::create(['name' => 'Fabric', 'is_active' => true]);
    $cosmeticsCategory = ProductCategory::create(['name' => 'Cosmetics', 'is_active' => true]);

    $fabric = mkt10Product('Ankara Fabric', $fabricCategory, 2000.0, 10, 1500.0);
    $shea = mkt10Product('Shea Butter', $cosmeticsCategory, 5000.0, 10, 4000.0);
    $slow = mkt10Product('Vintage Basket', $fabricCategory, 3000.0, 3, 800.0);

    $staff = User::factory()->admin()->create();
    $member = mkt10Member();
    $orders = app(OrderService::class);

    $counterSale = mkt10Fulfil(
        $orders->placePosOrder(null, [['product' => $fabric, 'quantity' => 2]], 'CASH', [
            'payment_method' => 'cash',
            'customer_name' => 'Walk-in Buyer',
        ]),
        $staff,
    );

    $portalSale = $orders->placePortalOrder(
        $member,
        [['product' => $shea, 'quantity' => 1]],
        ['payment_method' => 'savings', 'idempotency_key' => (string) Str::uuid()],
    );

    $orders->placePortalOrder(
        User::factory()->create(),
        [['product' => $shea, 'quantity' => 1]],
        ['payment_method' => 'transfer', 'idempotency_key' => (string) Str::uuid()],
    );

    $returnedSale = mkt10Fulfil(
        $orders->placePosOrder(null, [['product' => $fabric, 'quantity' => 2]], 'CASH', [
            'payment_method' => 'cash',
        ]),
        $staff,
    );

    $returnedItem = $returnedSale->items()->firstOrFail();
    $saleReturn = app(ReturnService::class)->request(
        $returnedSale,
        [['sale_item_id' => $returnedItem->id, 'quantity' => 2, 'restock' => true]],
        'Damaged item',
        $staff,
        'cash',
    );
    app(ReturnService::class)->approve($saleReturn, $staff, 'cash');

    mkt10ManualSale('draft', $fabric, CarbonImmutable::now());
    mkt10ManualSale('cancelled', $fabric, CarbonImmutable::now());
    $oldSale = mkt10ManualSale('paid', $fabric, CarbonImmutable::now()->subDays(45));

    return compact('fabric', 'shea', 'slow', 'member', 'counterSale', 'portalSale', 'returnedSale', 'saleReturn', 'oldSale');
}

it('reports settled revenue and margin that agree with the ledger', function () {
    mkt10Dataset();

    $report = app(MarketplaceReportService::class)->overview();
    $today = CarbonImmutable::now()->toDateString();

    expect($report['totals'])->toMatchArray([
        'orders' => 2,
        'units' => 3,
        'revenue' => 9000.0,
        'cogs' => 7000.0,
        'margin' => 2000.0,
        'margin_rate' => 22.22,
    ])
        ->and(abs(mkt10Net('4300')))->toBe(9000.0)
        ->and(mkt10Net('5300'))->toBe(7000.0);

    expect($report['by_day'])->toHaveCount(1)
        ->and($report['by_day'][0])->toMatchArray([
            'date' => $today,
            'orders' => 2,
            'revenue' => 9000.0,
            'margin' => 2000.0,
        ]);

    expect($report['by_channel'][0])->toMatchArray(['channel' => 'portal', 'orders' => 1, 'revenue' => 5000.0])
        ->and($report['by_channel'][1])->toMatchArray(['channel' => 'pos', 'orders' => 1, 'revenue' => 4000.0]);

    expect($report['by_member'][0])->toMatchArray(['orders' => 1, 'revenue' => 5000.0])
        ->and($report['by_member'][0]['member'])->not->toBe('Walk-in customer')
        ->and($report['by_member'][1])->toMatchArray(['member' => 'Walk-in customer', 'revenue' => 4000.0]);

    expect($report['by_category'][0])->toMatchArray(['category' => 'Cosmetics', 'units' => 1, 'revenue' => 5000.0, 'margin' => 1000.0])
        ->and($report['by_category'][1])->toMatchArray(['category' => 'Fabric', 'units' => 2, 'revenue' => 4000.0, 'margin' => 1000.0]);

    expect($report['by_product'][0])->toMatchArray(['product' => 'Shea Butter', 'units' => 1, 'revenue' => 5000.0, 'cogs' => 4000.0, 'margin_rate' => 20.0])
        ->and($report['by_product'][1])->toMatchArray(['product' => 'Ankara Fabric', 'units' => 2, 'revenue' => 4000.0, 'cogs' => 3000.0, 'margin_rate' => 25.0]);
});

it('reports returns, stock position, slow movers and low stock', function () {
    $dataset = mkt10Dataset();

    $report = app(MarketplaceReportService::class)->overview();

    expect($report['returns']['count'])->toBe(1)
        ->and($report['returns']['amount'])->toBe(4000.0)
        ->and($report['returns']['rate'])->toBe(44.44)
        ->and($report['returns']['by_product'][0])->toMatchArray([
            'product' => 'Ankara Fabric',
            'quantity' => 2,
            'amount' => 4000.0,
        ])
        ->and($report['returns']['by_reason'][0])->toMatchArray([
            'reason' => 'Damaged item',
            'count' => 1,
            'amount' => 4000.0,
        ]);

    expect($report['stock'])->toMatchArray([
        'valuation' => 50400.0,
        'ledger' => -7000.0,
        'variance' => 57400.0,
    ]);

    expect($report['slow_movers'])->toHaveCount(1)
        ->and($report['slow_movers'][0])->toMatchArray([
            'product' => $dataset['slow']->name,
            'stock' => 3,
        ]);

    expect($report['low_stock'])->toHaveCount(1)
        ->and($report['low_stock'][0])->toMatchArray([
            'product' => $dataset['slow']->name,
            'stock' => 3,
            'threshold' => 5,
        ]);
});

it('filters the period and gates the CSV export by permission', function () {
    $dataset = mkt10Dataset();

    $oldDate = CarbonImmutable::now()->subDays(45)->toDateString();
    $filtered = app(MarketplaceReportService::class)->overview($oldDate, $oldDate);

    expect($filtered['period'])->toMatchArray(['start' => $oldDate, 'end' => $oldDate])
        ->and($filtered['totals']['orders'])->toBe(1)
        ->and($filtered['totals']['revenue'])->toBe(2000.0)
        ->and($filtered['totals']['margin'])->toBe(500.0);

    mkt10Admin();

    $this->get(route('admin.commerce.reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/commerce/reports')
            ->where('can.export', false)
            ->has('report.by_product', 2));

    $this->get(route('admin.commerce.reports.export'))->assertForbidden();

    mkt10Actor('auditor');

    $this->get(route('admin.commerce.reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/commerce/reports')
            ->where('can.export', true));

    $export = $this->get(route('admin.commerce.reports.export'))->assertOk();
    $export->assertHeader('content-type', 'text/csv; charset=utf-8');
    $this->assertStringContainsString('marketplace-report-', (string) $export->headers->get('content-disposition'));
    $this->assertStringContainsString('Goods revenue', $export->streamedContent());
    $this->assertStringContainsString($dataset['fabric']->name, $export->streamedContent());

    $outsider = User::factory()->admin()->create();
    app('auth')->guard('admin')->setUser($outsider);

    $this->get(route('admin.commerce.reports.index'))->assertForbidden();
});
