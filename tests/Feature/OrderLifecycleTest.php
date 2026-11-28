<?php

use App\Commerce\Exceptions\InvalidOrderTransitionException;
use App\Commerce\OrderStatus;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows only the documented order transitions', function (string $from, string $to, bool $allowed) {
    $status = OrderStatus::from($from);

    expect($status->canTransitionTo(OrderStatus::from($to)))->toBe($allowed);

    if (! $allowed) {
        expect(fn () => $status->assertTransitionTo(OrderStatus::from($to)))
            ->toThrow(InvalidOrderTransitionException::class);
    }
})->with([
    ['draft', 'pending_payment', true],
    ['draft', 'cancelled', true],
    ['draft', 'paid', false],
    ['pending_payment', 'paid', true],
    ['pending_payment', 'cancelled', true],
    ['pending_payment', 'processing', false],
    ['paid', 'processing', true],
    ['paid', 'refunded', true],
    ['processing', 'ready', true],
    ['ready', 'fulfilled', true],
    ['fulfilled', 'refunded', true],
    ['fulfilled', 'cancelled', false],
    ['cancelled', 'paid', false],
    ['refunded', 'refunded', false],
]);

it('creates a sale with order defaults and an order number', function () {
    $sale = Sale::create([
        'order_no' => 'ORD-202611-0001',
        'member_id' => User::factory()->create()->id,
        'sale_type' => 'CASH',
        'total_amount' => 2000,
        'sale_date' => now(),
        'placed_at' => now(),
    ]);

    $sale->refresh();

    expect($sale->order_no)->toBe('ORD-202611-0001')
        ->and($sale->channel)->toBe('pos')
        ->and($sale->payment_status)->toBe('unpaid')
        ->and($sale->status)->toBe('pending_payment')
        ->and($sale->fulfilment_type)->toBe('pickup')
        ->and((float) $sale->delivery_fee)->toBe(0.0)
        ->and($sale->statusEnum())->toBe(OrderStatus::PendingPayment);
});

it('cascades payments with the sale and return items with the return', function () {
    $sale = Sale::create([
        'sale_type' => 'CASH',
        'total_amount' => 2000,
        'sale_date' => now(),
    ]);

    SalePayment::create([
        'sale_id' => $sale->id,
        'method' => 'cash',
        'amount' => 2000,
        'status' => 'confirmed',
        'idempotency_key' => 'test-payment-1',
    ]);

    $product = Product::factory()->create();
    $item = SaleItem::create([
        'sale_id' => $sale->id,
        'product_id' => $product->id,
        'quantity' => 2,
        'unit_price' => 1000,
        'cost_at_sale' => 700,
        'subtotal' => 2000,
    ]);

    $return = SaleReturn::create([
        'sale_id' => $sale->id,
        'return_no' => 'RET-0001',
        'reason' => 'Damaged',
    ]);

    SaleReturnItem::create([
        'sale_return_id' => $return->id,
        'sale_item_id' => $item->id,
        'quantity' => 1,
        'unit_price' => 1000,
    ]);

    $return->delete();

    expect(SaleReturnItem::count())->toBe(0)
        ->and(SaleReturn::count())->toBe(0);

    $sale->delete();

    expect(SalePayment::count())->toBe(0);
});

it('refuses to delete a sale that has returns', function () {
    $sale = Sale::create([
        'sale_type' => 'CASH',
        'total_amount' => 2000,
        'sale_date' => now(),
    ]);

    SaleReturn::create([
        'sale_id' => $sale->id,
        'return_no' => 'RET-0002',
        'reason' => 'Damaged',
    ]);

    expect(fn () => $sale->delete())->toThrow(QueryException::class);
});
