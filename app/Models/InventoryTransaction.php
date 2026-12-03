<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $product_id
 * @property string|null $batch_id
 * @property string|null $goods_received_note_item_id
 * @property string|null $idempotency_key
 * @property string|null $store_id
 * @property string $type
 * @property string|null $reason
 * @property string|null $actor_id
 * @property int $quantity
 * @property string|null $unit_cost
 * @property string $reference_type
 * @property string $reference_id
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product $product
 * @property-read ProductBatch|null $batch
 * @property-read Store|null $store
 * @property-read User|null $actor
 * @property-read Model $reference
 */
class InventoryTransaction extends Model
{
    use HasUlids;

    protected $fillable = [
        'product_id',
        'batch_id',
        'goods_received_note_item_id',
        'idempotency_key',
        'store_id',
        'type',
        'reason',
        'actor_id',
        'quantity',
        'unit_cost',
        'reference_type',
        'reference_id',
        'notes',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:4',
    ];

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

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
