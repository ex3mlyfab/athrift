<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\SupplierCreditItemFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $supplier_credit_id
 * @property string|null $invoice_item_id
 * @property string|null $goods_received_note_item_id
 * @property string|null $product_batch_id
 * @property string $description
 * @property int $quantity
 * @property string $unit_amount
 * @property string $subtotal
 * @property string $vat_amount
 * @property string $inventory_amount
 * @property string $variance_amount
 * @property string $amount
 * @property-read SupplierCredit $credit
 * @property-read InvoiceItem|null $invoiceItem
 * @property-read GoodsReceivedNoteItem|null $goodsReceivedNoteItem
 * @property-read ProductBatch|null $batch
 */
class SupplierCreditItem extends Model
{
    /** @use HasFactory<SupplierCreditItemFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'supplier_credit_id',
        'invoice_item_id',
        'goods_received_note_item_id',
        'product_batch_id',
        'description',
        'quantity',
        'unit_amount',
        'subtotal',
        'vat_amount',
        'inventory_amount',
        'variance_amount',
        'amount',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_amount' => 'decimal:4',
        'subtotal' => 'decimal:4',
        'vat_amount' => 'decimal:4',
        'inventory_amount' => 'decimal:4',
        'variance_amount' => 'decimal:4',
        'amount' => 'decimal:4',
    ];

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function unitAmountKobo(): int
    {
        return JournalLine::toKobo((string) $this->unit_amount);
    }

    public function subtotalKobo(): int
    {
        return JournalLine::toKobo((string) $this->subtotal);
    }

    public function vatKobo(): int
    {
        return JournalLine::toKobo((string) $this->vat_amount);
    }

    public function inventoryKobo(): int
    {
        return JournalLine::toKobo((string) $this->inventory_amount);
    }

    public function varianceKobo(): int
    {
        return JournalLine::toKobo((string) $this->variance_amount);
    }

    /** @return BelongsTo<SupplierCredit, $this> */
    public function credit(): BelongsTo
    {
        return $this->belongsTo(SupplierCredit::class, 'supplier_credit_id');
    }

    /** @return BelongsTo<InvoiceItem, $this> */
    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    /** @return BelongsTo<GoodsReceivedNoteItem, $this> */
    public function goodsReceivedNoteItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNoteItem::class, 'goods_received_note_item_id');
    }

    /** @return BelongsTo<ProductBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }
}
