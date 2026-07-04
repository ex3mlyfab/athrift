<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function goodsReceivedNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
