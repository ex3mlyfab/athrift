<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\InvoiceGrnAllocationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $invoice_item_id
 * @property string $goods_received_note_item_id
 * @property string $goods_received_note_id
 * @property string|null $purchase_order_id
 * @property string|null $purchase_order_item_id
 * @property int $allocated_quantity
 * @property string $unit_cost
 * @property string $tax_rate
 * @property string $allocated_subtotal
 * @property string $allocated_tax
 * @property string $allocated_nonrecoverable_tax
 * @property string $allocated_freight
 * @property string $matched_amount
 * @property-read InvoiceItem $invoiceItem
 * @property-read GoodsReceivedNoteItem $goodsReceivedNoteItem
 * @property-read GoodsReceivedNote $goodsReceivedNote
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read PurchaseOrderItem|null $purchaseOrderItem
 */
class InvoiceGrnAllocation extends Model
{
    /** @use HasFactory<InvoiceGrnAllocationFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'invoice_item_id',
        'goods_received_note_item_id',
        'goods_received_note_id',
        'purchase_order_id',
        'purchase_order_item_id',
        'allocated_quantity',
        'unit_cost',
        'tax_rate',
        'allocated_subtotal',
        'allocated_tax',
        'allocated_nonrecoverable_tax',
        'allocated_freight',
        'matched_amount',
    ];

    protected $casts = [
        'allocated_quantity' => 'integer',
        'unit_cost' => 'decimal:4',
        'tax_rate' => 'decimal:4',
        'allocated_subtotal' => 'decimal:4',
        'allocated_tax' => 'decimal:4',
        'allocated_nonrecoverable_tax' => 'decimal:4',
        'allocated_freight' => 'decimal:4',
        'matched_amount' => 'decimal:4',
    ];

    public function matchedKobo(): int
    {
        return JournalLine::toKobo((string) $this->matched_amount);
    }

    /** @return BelongsTo<InvoiceItem, $this> */
    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    /** @return BelongsTo<GoodsReceivedNoteItem, $this> */
    public function goodsReceivedNoteItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNoteItem::class);
    }

    /** @return BelongsTo<GoodsReceivedNote, $this> */
    public function goodsReceivedNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<PurchaseOrderItem, $this> */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }
}
