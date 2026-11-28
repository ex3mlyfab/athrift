<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $sale_id
 * @property string $product_id
 * @property string|null $batch_id
 * @property int $quantity
 * @property string $unit_price
 * @property string $cost_at_sale
 * @property string $subtotal
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Sale $sale
 * @property-read Product $product
 * @property-read ProductBatch|null $batch
 */
class SaleItem extends Model
{
    use HasUlids;

    protected $fillable = [
        'sale_id',
        'product_id',
        'batch_id',
        'quantity',
        'unit_price',
        'cost_at_sale',
        'subtotal',
    ];

    protected $casts = [
        'unit_price' => 'decimal:4',
        'cost_at_sale' => 'decimal:4',
        'subtotal' => 'decimal:4',
    ];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class);
    }
}
