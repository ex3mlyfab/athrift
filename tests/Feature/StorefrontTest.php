<?php

use App\Enums\BatchStatus;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function mkt02StockedProduct(int $quantity = 5, array $attributes = []): Product
{
    $product = Product::factory()->create(array_merge([
        'price' => 2000,
        'is_active' => true,
        'is_inventory_tracked' => true,
    ], $attributes));

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => $quantity,
        'quantity_current' => $quantity,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

it('redirects guests away from the storefront', function () {
    $this->get(route('portal.shop.index'))->assertRedirect(route('portal.login'));
});

it('lists only active, in-stock products', function () {
    $member = User::factory()->create();
    $available = mkt02StockedProduct();
    $soldOut = mkt02StockedProduct(0);
    $inactive = mkt02StockedProduct(5, ['is_active' => false]);

    $this->actingAs($member)
        ->get(route('portal.shop.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/shop/index')
            ->has('products', 1)
            ->where('products.0.id', $available->id)
            ->where('products.0.stock', 5));
});

it('shows a product detail page and hides sold out products', function () {
    $member = User::factory()->create();
    $product = mkt02StockedProduct(3);
    $soldOut = mkt02StockedProduct(0);

    $this->actingAs($member)
        ->get(route('portal.shop.show', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/shop/show')
            ->where('product.id', $product->id)
            ->where('product.stock', 3));

    $this->actingAs($member)
        ->get(route('portal.shop.show', $soldOut))
        ->assertNotFound();
});

it('adds, updates, and removes cart lines', function () {
    $member = User::factory()->create();
    $product = mkt02StockedProduct(5);

    $this->actingAs($member)
        ->post(route('portal.shop.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 3,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(session('portal.shop.cart'))->toBe([$product->id => 3]);

    $this->actingAs($member)
        ->post(route('portal.shop.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 0,
        ]);

    expect(session('portal.shop.cart'))->toBe([]);
});

it('rejects cart quantities above available stock', function () {
    $member = User::factory()->create();
    $product = mkt02StockedProduct(2);

    $this->actingAs($member)
        ->post(route('portal.shop.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 5,
        ])
        ->assertSessionHasErrors('cart');

    expect(session('portal.shop.cart'))->toBeNull();
});

it('rejects inactive products from the cart', function () {
    $member = User::factory()->create();
    $product = mkt02StockedProduct(5, ['is_active' => false]);

    $this->actingAs($member)
        ->post(route('portal.shop.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])
        ->assertSessionHasErrors('cart');
});
