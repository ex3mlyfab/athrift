<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\InvoiceItemFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $invoice_id
 * @property string|null $product_id
 * @property int $line_number
 * @property int $quantity
 * @property string $unit_cost
 * @property string $tax_rate
 * @property bool $tax_recoverable
 * @property string $line_subtotal
 * @property string $tax_amount
 * @property string $nonrecoverable_tax_amount
 * @property string $freight_amount
 * @property string $landed_cost
 * @property string $total_amount
 * @property string|null $match_status
 * @property string $variance_amount
 * @property array<string, mixed>|null $variance_details
 * @property-read Invoice $invoice
 * @property-read Product|null $product
 * @property-read Collection<int, InvoiceGrnAllocation> $grnAllocations
 */
class InvoiceItem extends Model
{
    /** @use HasFactory<InvoiceItemFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'invoice_id',
        'product_id',
        'line_number',
        'description',
        'sku',
        'uom',
        'product_snapshot',
        'quantity',
        'unit_cost',
        'tax_rate',
        'tax_recoverable',
        'line_subtotal',
        'tax_amount',
        'nonrecoverable_tax_amount',
        'freight_amount',
        'landed_cost',
        'total_amount',
        'match_status',
        'variance_amount',
        'variance_details',
    ];

    protected $casts = [
        'product_snapshot' => 'array',
        'quantity' => 'integer',
        'unit_cost' => 'decimal:4',
        'tax_rate' => 'decimal:4',
        'tax_recoverable' => 'boolean',
        'line_subtotal' => 'decimal:4',
        'tax_amount' => 'decimal:4',
        'nonrecoverable_tax_amount' => 'decimal:4',
        'freight_amount' => 'decimal:4',
        'landed_cost' => 'decimal:4',
        'total_amount' => 'decimal:4',
        'variance_amount' => 'decimal:4',
        'variance_details' => 'array',
    ];

    public function subtotalKobo(): int
    {
        return JournalLine::toKobo((string) $this->line_subtotal);
    }

    public function taxKobo(): int
    {
        return JournalLine::toKobo((string) $this->tax_amount);
    }

    public function nonrecoverableTaxKobo(): int
    {
        return JournalLine::toKobo((string) $this->nonrecoverable_tax_amount);
    }

    public function freightKobo(): int
    {
        return JournalLine::toKobo((string) $this->freight_amount);
    }

    public function landedCostKobo(): int
    {
        return JournalLine::toKobo((string) $this->landed_cost);
    }

    public function totalKobo(): int
    {
        return JournalLine::toKobo((string) $this->total_amount);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<InvoiceGrnAllocation, $this> */
    public function grnAllocations(): HasMany
    {
        return $this->hasMany(InvoiceGrnAllocation::class);
    }
}
