<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrderCalculator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderItem>
 */
class PurchaseOrderItemFactory extends Factory
{
    protected $model = PurchaseOrderItem::class;

    public function definition(): array
    {
        $product = Product::factory()->create();
        $quantity = fake()->numberBetween(1, 100);
        $calculator = app(PurchaseOrderCalculator::class);
        $calculated = $calculator->line('250.0000', $quantity, '7.5000');

        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'product_id' => $product->id,
            'line_number' => 1,
            'description' => $product->name,
            'sku' => $product->sku,
            'uom' => $product->unitOfMeasure?->abbreviation,
            'product_snapshot' => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'sku' => $product->sku,
                'type' => $product->type,
            ],
            'quantity' => $quantity,
            ...collect($calculated)->except(['subtotal_kobo', 'tax_kobo', 'total_kobo'])->all(),
        ];
    }
}
