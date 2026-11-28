<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $goods_received_note_id
 * @property string $product_id
 * @property int $quantity
 * @property string $unit_cost
 * @property Carbon|null $expiry_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GoodsReceivedNote $goodsReceivedNote
 * @property-read Product $product
 */
class GoodsReceivedNoteItem extends Model
{
    use HasUlids;

    protected $fillable = [
        'goods_received_note_id',
        'product_id',
        'quantity',
        'unit_cost',
        'expiry_date',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:4',
        'expiry_date' => 'date',
        'quantity' => 'integer',
    ];

    /**
     * @return BelongsTo<GoodsReceivedNote, $this>
     */
    public function goodsReceivedNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
