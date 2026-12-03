<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Enums\BatchStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $product_id
 * @property string|null $supplier_id
 * @property string|null $store_id
 * @property string|null $batch_number
 * @property string|null $goods_received_note_item_id
 * @property int $cost_adjustment_kobo
 * @property int $quantity_received
 * @property int $quantity_current
 * @property string $unit_cost
 * @property string|null $unit_price
 * @property Carbon|null $expiry_date
 * @property BatchStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product $product
 * @property-read Supplier|null $supplier
 * @property-read Store|null $store
 */
class ProductBatch extends Model
{
    use HasUlids;

    protected $fillable = [
        'product_id',
        'supplier_id',
        'store_id',
        'batch_number',
        'goods_received_note_item_id',
        'cost_adjustment_kobo',
        'quantity_received',
        'quantity_current',
        'unit_cost',
        'unit_price',
        'expiry_date',
        'status',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'expiry_date' => 'date',
        'status' => BatchStatus::class,
        'cost_adjustment_kobo' => 'integer',
    ];

    public function unitCostKobo(): int
    {
        return JournalLine::toKobo((string) $this->unit_cost);
    }

    public function currentValueKobo(): int
    {
        return ($this->unitCostKobo() * (int) $this->quantity_current) + (int) $this->cost_adjustment_kobo;
    }

    public function issueValueKobo(int $quantity): int
    {
        $available = (int) $this->quantity_current;

        if ($quantity <= 0 || $available <= 0) {
            return 0;
        }

        $wholeKobo = intdiv($this->currentValueKobo(), $available);
        $remainder = $this->currentValueKobo() % $available;

        return ($wholeKobo * $quantity)
            + intdiv(($remainder * $quantity) + intdiv($available, 2), $available);
    }

    public function consume(int $quantity): int
    {
        $value = $this->issueValueKobo($quantity);
        $remainingQuantity = (int) $this->quantity_current - $quantity;
        $this->cost_adjustment_kobo = $this->currentValueKobo() - $value - ($this->unitCostKobo() * $remainingQuantity);
        $this->quantity_current = $remainingQuantity;

        if ($remainingQuantity === 0) {
            $this->cost_adjustment_kobo = 0;
            $this->status = BatchStatus::Depleted;
        }

        return $value;
    }

    /** @return BelongsTo<GoodsReceivedNoteItem, $this> */
    public function goodsReceivedNoteItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNoteItem::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
