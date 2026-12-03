<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $goods_received_note_id
 * @property string $product_id
 * @property string|null $purchase_order_item_id
 * @property int $quantity
 * @property int|null $ordered_quantity
 * @property int $previously_received_quantity
 * @property int $accepted_quantity
 * @property int $rejected_quantity
 * @property string|null $rejection_reason
 * @property array<string, mixed>|null $product_snapshot
 * @property string $unit_cost
 * @property string $tax_rate
 * @property bool $tax_recoverable
 * @property string $line_subtotal
 * @property string $tax_amount
 * @property string $nonrecoverable_tax_amount
 * @property string $freight_amount
 * @property string $landed_cost
 * @property string $total_amount
 * @property Carbon|null $expiry_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GoodsReceivedNote $goodsReceivedNote
 * @property-read Product $product
 * @property-read PurchaseOrderItem|null $purchaseOrderItem
 * @property-read ProductBatch|null $batch
 */
class GoodsReceivedNoteItem extends Model
{
    use HasUlids;

    protected $fillable = [
        'goods_received_note_id',
        'product_id',
        'purchase_order_item_id',
        'quantity',
        'ordered_quantity',
        'previously_received_quantity',
        'accepted_quantity',
        'rejected_quantity',
        'rejection_reason',
        'product_snapshot',
        'unit_cost',
        'tax_rate',
        'tax_recoverable',
        'line_subtotal',
        'tax_amount',
        'nonrecoverable_tax_amount',
        'freight_amount',
        'landed_cost',
        'total_amount',
        'expiry_date',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'ordered_quantity' => 'integer',
        'previously_received_quantity' => 'integer',
        'accepted_quantity' => 'integer',
        'rejected_quantity' => 'integer',
        'product_snapshot' => 'array',
        'unit_cost' => 'decimal:4',
        'tax_rate' => 'decimal:4',
        'tax_recoverable' => 'boolean',
        'line_subtotal' => 'decimal:4',
        'tax_amount' => 'decimal:4',
        'nonrecoverable_tax_amount' => 'decimal:4',
        'freight_amount' => 'decimal:4',
        'landed_cost' => 'decimal:4',
        'total_amount' => 'decimal:4',
        'expiry_date' => 'date',
    ];

    public function landedCostKobo(): int
    {
        return JournalLine::toKobo((string) $this->landed_cost);
    }

    public function taxKobo(): int
    {
        return JournalLine::toKobo((string) $this->tax_amount);
    }

    public function totalKobo(): int
    {
        return JournalLine::toKobo((string) $this->total_amount);
    }

    /** @return BelongsTo<PurchaseOrderItem, $this> */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /** @return BelongsTo<GoodsReceivedNote, $this> */
    public function goodsReceivedNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasOne<ProductBatch, $this> */
    public function batch(): HasOne
    {
        return $this->hasOne(ProductBatch::class);
    }
}
