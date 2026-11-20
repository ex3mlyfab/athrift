<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'category_id',
        'unit_of_measure_id',
        'sku',
        'name',
        'description',
        'type',
        'is_inventory_tracked',
        'price',
        'is_active',
        'loan_eligible',
        'revenue_account_id',
        'cogs_account_id',
        'inventory_account_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_inventory_tracked' => 'boolean',
        'loan_eligible' => 'boolean',
        'price' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->sku)) {
                $prefix = $product->category ? strtoupper(substr($product->category->name, 0, 3)) : 'PRD';
                $product->sku = $prefix.'-'.strtoupper(substr(uniqid(), -6));
            }
        });
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function unitOfMeasure()
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_of_measure_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }
}
