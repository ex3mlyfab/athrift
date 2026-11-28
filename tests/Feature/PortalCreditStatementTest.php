<?php

declare(strict_types=1);

use App\Commerce\OrderService;
use App\Commerce\ReturnService;
use App\Enums\BatchStatus;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function pcProduct(float $price = 1000): Product
{
    $product = Product::factory()->create([
        'price' => $price,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => $price / 2,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function pcCreditSale(User $member, float $price = 1000, int $quantity = 2): Sale
{
    return app(OrderService::class)->placePosOrder(
        $member,
        [['product' => pcProduct($price), 'quantity' => $quantity]],
        'CREDIT',
        ['actor' => User::factory()->admin()->create()],
    );
}

it('shows only the member credit purchases with their part payments', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $other = User::factory()->create();

    $sale = pcCreditSale($member);
    pcCreditSale($other);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PC-PART-1', 500, 'pc-part-1');

    $this->actingAs($member)
        ->get(route('portal.credit.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/credit')
            ->has('orders', 1)
            ->where('orders.0.id', $sale->id)
            ->where('orders.0.paid_amount', 500)
            ->where('orders.0.outstanding', 1500)
            ->has('orders.0.payments', 2)
            ->where('orders.0.payments.0.status', 'confirmed')
            ->where('orders.0.payments.0.amount', 500)
            ->where('orders.0.payments.1.status', 'pending')
            ->where('orders.0.payments.1.amount', 1500)
            ->where('summary.purchased', 2000)
            ->where('summary.paid', 500)
            ->where('summary.outstanding', 1500));
});

it('reflects a credit-note return in the outstanding balance', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $sale = pcCreditSale($member);

    app(OrderService::class)->markReady($sale, $admin);
    app(OrderService::class)->fulfil($sale->fresh(), $admin);

    $return = app(ReturnService::class)->request(
        $sale->fresh(),
        [['sale_item_id' => $sale->items()->sole()->id, 'quantity' => 1]],
        'Damaged item',
        $admin,
        'credit_note',
    );

    app(ReturnService::class)->approve($return, $admin);

    $this->actingAs($member)
        ->get(route('portal.credit.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('orders.0.outstanding', 1000)
            ->where('orders.0.paid_amount', 0)
            ->has('orders.0.payments', 1)
            ->where('orders.0.payments.0.status', 'pending')
            ->where('orders.0.payments.0.amount', 1000)
            ->has('orders.0.returns', 1)
            ->where('summary.outstanding', 1000));
});

it('does not include cash purchases', function (string $paymentMethod) {
    $member = User::factory()->create();

    app(OrderService::class)->placePosOrder(
        $member,
        [['product' => pcProduct(), 'quantity' => 1]],
        'CASH',
        ['actor' => User::factory()->admin()->create(), 'payment_method' => $paymentMethod],
    );

    $this->actingAs($member)
        ->get(route('portal.credit.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders', 0)
            ->where('summary.purchased', 0)
            ->where('summary.outstanding', 0));
})->with(['cash', 'transfer']);

it('downloads the credit statement as a PDF', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $sale = pcCreditSale($member);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PC-PART-2', 500, 'pc-part-2');

    $response = $this->actingAs($member)->get(route('portal.credit.statement'));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    $response->assertHeader(
        'content-disposition',
        'attachment; filename=credit_statement_'.$member->id.'.pdf',
    );
});

it('redirects guests from the credit statement PDF', function () {
    $this->get(route('portal.credit.statement'))
        ->assertRedirect(route('portal.login'));
});

it('redirects guests to the portal login', function () {
    $this->get(route('portal.credit.index'))
        ->assertRedirect(route('portal.login'));
});

it('filters the statement to a sale-date range', function () {
    $member = User::factory()->create();
    $older = pcCreditSale($member);
    $newer = pcCreditSale($member);

    $older->forceFill(['sale_date' => '2026-01-10 09:00:00'])->save();
    $newer->forceFill(['sale_date' => '2026-02-20 09:00:00'])->save();

    $this->actingAs($member)
        ->get(route('portal.credit.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/credit')
            ->has('orders', 1)
            ->where('orders.0.id', $newer->id)
            ->where('filters.from', '2026-02-01')
            ->where('filters.to', '2026-02-28')
            ->where('summary.purchased', 2000));
});

it('treats an open-ended range as everything from or up to the date', function () {
    $member = User::factory()->create();
    $older = pcCreditSale($member);
    $newer = pcCreditSale($member);

    $older->forceFill(['sale_date' => '2026-01-10 09:00:00'])->save();
    $newer->forceFill(['sale_date' => '2026-02-20 09:00:00'])->save();

    $this->actingAs($member)
        ->get(route('portal.credit.index', ['from' => '2026-02-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders', 1)
            ->where('orders.0.id', $newer->id)
            ->where('filters.from', '2026-02-01')
            ->whereNull('filters.to'));

    $this->actingAs($member)
        ->get(route('portal.credit.index', ['to' => '2026-01-31']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders', 1)
            ->where('orders.0.id', $older->id)
            ->whereNull('filters.from')
            ->where('filters.to', '2026-01-31'));
});

it('validates the statement date range', function (array $query, string $field) {
    $member = User::factory()->create();

    $this->actingAs($member)
        ->get(route('portal.credit.index', $query))
        ->assertSessionHasErrors($field);
})->with([
    'malformed from' => [['from' => '10/01/2026'], 'from'],
    'to before from' => [['from' => '2026-03-01', 'to' => '2026-02-01'], 'to'],
]);

it('names the PDF with the statement period when a range is applied', function () {
    $member = User::factory()->create();
    $sale = pcCreditSale($member);

    $sale->forceFill(['sale_date' => '2026-02-20 09:00:00'])->save();

    $response = $this->actingAs($member)->get(
        route('portal.credit.statement', ['from' => '2026-02-01', 'to' => '2026-02-28']),
    );

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    $response->assertHeader(
        'content-disposition',
        'attachment; filename=credit_statement_'.$member->id.'_2026-02-01_2026-02-28.pdf',
    );
});
