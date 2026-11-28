<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Enums\BatchStatus;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use App\Services\EquityService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Manual stock corrections (damage, expiry, theft, count correction, transfer).
 *
 * Positive corrections create a synthetic batch valued at the supplied unit
 * cost (or the latest known cost) and post an inventory gain. Negative
 * corrections burn down active batches FIFO and post the weighted value as
 * shrinkage. Neither path may take stock below zero.
 */
class StockAdjustmentService
{
    public function __construct(private readonly EquityService $equity) {}

    /**
     * @param  int  $quantity  Signed quantity: positive adds stock, negative removes it.
     */
    public function adjust(
        Product $product,
        int $quantity,
        string $reason,
        User $actor,
        ?string $note = null,
        ?float $unitCost = null,
    ): InventoryTransaction {
        $reason = trim($reason);

        if ($quantity === 0) {
            throw new DomainException('The adjustment quantity cannot be zero.');
        }

        if ($reason === '') {
            throw new DomainException('A reason is required for a stock adjustment.');
        }

        if ($unitCost !== null && $unitCost < 0) {
            throw new DomainException('The unit cost cannot be negative.');
        }

        return DB::transaction(function () use ($product, $quantity, $reason, $actor, $note, $unitCost): InventoryTransaction {
            $locked = Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_inventory_tracked) {
                throw new DomainException('Only inventory-tracked products can be adjusted.');
            }

            $batches = ProductBatch::query()
                ->where('product_id', $locked->id)
                ->where('status', BatchStatus::Active->value)
                ->where('quantity_current', '>', 0)
                ->orderBy('created_at')
                ->lockForUpdate()
                ->get();

            $onHand = (int) $batches->sum('quantity_current');

            if ($quantity < 0 && abs($quantity) > $onHand) {
                throw new DomainException("Only {$onHand} unit(s) of {$locked->name} are on hand.");
            }

            [$batch, $unitCostUsed, $amount] = $quantity > 0
                ? $this->increase($locked, $quantity, $batches, $unitCost)
                : $this->decrease($batches, abs($quantity));

            $transaction = InventoryTransaction::create([
                'product_id' => $locked->id,
                'batch_id' => $batch?->id,
                'type' => 'ADJUSTMENT',
                'reason' => $reason,
                'actor_id' => $actor->id,
                'quantity' => $quantity,
                'unit_cost' => $unitCostUsed,
                'reference_type' => Product::class,
                'reference_id' => $locked->id,
                'notes' => $note,
            ]);

            if ($amount > 0) {
                $key = 'stock.adjustment:'.$transaction->id;

                if ($quantity > 0) {
                    $this->equity->recordInventoryGain($amount, $transaction->id, $key);
                } else {
                    $this->equity->recordInventoryShrinkage($amount, $transaction->id, $key);
                }
            }

            return $transaction;
        });
    }

    /**
     * @param  Collection<int, ProductBatch>  $batches
     * @return array{0: ProductBatch, 1: float, 2: float}
     */
    private function increase(Product $product, int $quantity, $batches, ?float $unitCost): array
    {
        $cost = $unitCost ?? $this->latestUnitCost($product, $batches);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'quantity_received' => $quantity,
            'quantity_current' => $quantity,
            'unit_cost' => $cost,
            'status' => BatchStatus::Active,
        ]);

        return [$batch, $cost, $quantity * $cost];
    }

    /**
     * @param  Collection<int, ProductBatch>  $batches
     * @return array{0: ProductBatch|null, 1: float, 2: float}
     */
    private function decrease($batches, int $quantity): array
    {
        $remaining = $quantity;
        $amount = 0.0;
        $firstBatch = null;

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min((int) $batch->quantity_current, $remaining);

            $batch->quantity_current -= $take;

            if ($batch->quantity_current === 0) {
                $batch->status = BatchStatus::Depleted;
            }

            $batch->save();

            $amount += $take * (float) $batch->unit_cost;
            $remaining -= $take;
            $firstBatch ??= $batch;
        }

        $averageCost = $quantity > 0 ? $amount / $quantity : 0.0;

        return [$firstBatch, $averageCost, $amount];
    }

    /**
     * @param  Collection<int, ProductBatch>  $activeBatches
     */
    private function latestUnitCost(Product $product, $activeBatches): float
    {
        /** @var ProductBatch|null $latest */
        $latest = $activeBatches->last()
            ?? ProductBatch::query()
                ->where('product_id', $product->id)
                ->orderByDesc('created_at')
                ->first();

        return (float) ($latest->unit_cost ?? 0);
    }
}
