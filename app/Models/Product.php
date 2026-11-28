<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $name
 * @property string|null $description
 * @property string $type
 * @property string $price
 * @property bool $is_active
 * @property bool $is_inventory_tracked
 * @property bool $loan_eligible
 * @property string|null $sku
 * @property string|null $category_id
 * @property string|null $unit_of_measure_id
 * @property string|null $revenue_account_id
 * @property string|null $cogs_account_id
 * @property string|null $inventory_account_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProductCategory|null $category
 * @property-read UnitOfMeasure|null $unitOfMeasure
 * @property-read Collection<int, ProductBatch> $batches
 * @property-read int|null $stock Sum of batch quantities injected by withSum('batches as stock').
 */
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

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<UnitOfMeasure, $this>
     */
    public function unitOfMeasure(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_of_measure_id');
    }

    /**
     * @return HasMany<ProductBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }
}
