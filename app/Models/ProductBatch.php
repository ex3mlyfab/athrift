<?php

namespace App\Models;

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
    ];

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
