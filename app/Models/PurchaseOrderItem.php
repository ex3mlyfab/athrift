<?php

namespace App\Models;

use Database\Factories\PurchaseOrderItemFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $purchase_order_id
 * @property string $product_id
 * @property int $line_number
 * @property string $description
 * @property string|null $sku
 * @property string|null $uom
 * @property array<string, mixed> $product_snapshot
 * @property int $quantity
 * @property string $unit_cost
 * @property string $tax_rate
 * @property string $line_subtotal
 * @property string $line_tax
 * @property string $line_total
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read Product $product
 * @property-read Collection<int, GoodsReceivedNoteItem> $goodsReceivedNoteItems
 */
class PurchaseOrderItem extends Model
{
    /** @use HasFactory<PurchaseOrderItemFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'line_number',
        'description',
        'sku',
        'uom',
        'product_snapshot',
        'quantity',
        'unit_cost',
        'tax_rate',
        'line_subtotal',
        'line_tax',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'product_snapshot' => 'array',
            'quantity' => 'integer',
            'line_number' => 'integer',
            'unit_cost' => 'decimal:4',
            'tax_rate' => 'decimal:4',
            'line_subtotal' => 'decimal:4',
            'line_tax' => 'decimal:4',
            'line_total' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<GoodsReceivedNoteItem, $this> */
    public function goodsReceivedNoteItems(): HasMany
    {
        return $this->hasMany(GoodsReceivedNoteItem::class);
    }
}
