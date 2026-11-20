<?php

namespace App\Models;

use App\Enums\BatchStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
