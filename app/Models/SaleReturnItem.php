<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $sale_return_id
 * @property string $sale_item_id
 * @property int $quantity
 * @property string $unit_price
 * @property bool $restock
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SaleReturn $saleReturn
 * @property-read SaleItem $saleItem
 */
class SaleReturnItem extends Model
{
    use HasUlids;

    protected $fillable = [
        'sale_return_id',
        'sale_item_id',
        'quantity',
        'unit_price',
        'restock',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'restock' => 'boolean',
    ];

    /**
     * @return BelongsTo<SaleReturn, $this>
     */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }

    /**
     * @return BelongsTo<SaleItem, $this>
     */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }
}
