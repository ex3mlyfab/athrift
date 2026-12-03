<?php

namespace App\Services;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\BatchStatus;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\SupplierCreditItem;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryService
{
    public function receiveStock(Product $product, int $quantity, float $unitCost, ?Supplier $supplier = null, ?Store $store = null, ?string $batchNumber = null, ?string $expiryDate = null): ProductBatch
    {
        return DB::transaction(function () use ($product, $quantity, $unitCost, $supplier, $store, $batchNumber, $expiryDate): ProductBatch {
            $batch = ProductBatch::create([
                'product_id' => $product->id,
                'supplier_id' => $supplier?->id,
                'store_id' => $store?->id,
                'batch_number' => $batchNumber,
                'quantity_received' => $quantity,
                'quantity_current' => $quantity,
                'unit_cost' => number_format($unitCost, 4, '.', ''),
                'cost_adjustment_kobo' => 0,
                'expiry_date' => $expiryDate,
                'status' => BatchStatus::Active,
            ]);

            InventoryTransaction::create([
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'store_id' => $store?->id,
                'type' => 'IN',
                'quantity' => $quantity,
                'unit_cost' => $batch->unit_cost,
                'idempotency_key' => 'stock.receive:'.Str::ulid(),
                'reference_type' => ProductBatch::class,
                'reference_id' => $batch->id,
                'notes' => 'Stock received from supplier',
            ]);

            return $batch;
        });
    }

    public function receiveGrnStock(GoodsReceivedNote $grn, GoodsReceivedNoteItem $item, User $actor, string $unitPrice, int $landedCostKobo): ProductBatch
    {
        return DB::transaction(function () use ($grn, $item, $actor, $unitPrice, $landedCostKobo): ProductBatch {
            $key = 'grn.received:'.$grn->id.':'.$item->id;
            $existing = InventoryTransaction::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                if ($existing->goods_received_note_item_id !== $item->id) {
                    throw new Exception('The GRN inventory idempotency key belongs to another line.');
                }

                return ProductBatch::whereKey($existing->batch_id)->firstOrFail();
            }

            $quantity = $item->accepted_quantity;
            $unitCostScaled = intdiv(($landedCostKobo * 100) + intdiv($quantity, 2), $quantity);
            $unitCost = $this->formatScaled($unitCostScaled);
            $unitCostKobo = JournalLine::toKobo($unitCost);

            $batch = ProductBatch::create([
                'product_id' => $item->product_id,
                'supplier_id' => $grn->supplier_id,
                'store_id' => $grn->store_id,
                'batch_number' => $grn->grn_number.'-'.$item->id,
                'goods_received_note_item_id' => $item->id,
                'quantity_received' => $quantity,
                'quantity_current' => $quantity,
                'unit_cost' => $unitCost,
                'unit_price' => $unitPrice,
                'cost_adjustment_kobo' => $landedCostKobo - ($unitCostKobo * $quantity),
                'expiry_date' => $item->expiry_date,
                'status' => BatchStatus::Active,
            ]);

            InventoryTransaction::create([
                'product_id' => $item->product_id,
                'batch_id' => $batch->id,
                'goods_received_note_item_id' => $item->id,
                'store_id' => $grn->store_id,
                'type' => 'IN',
                'actor_id' => $actor->id,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'idempotency_key' => $key,
                'reference_type' => GoodsReceivedNote::class,
                'reference_id' => $grn->id,
                'notes' => 'Goods received from GRN: '.$grn->grn_number,
            ]);

            return $batch;
        });
    }

    public function reverseGrnStock(GoodsReceivedNote $grn, GoodsReceivedNoteItem $item, User $actor): void
    {
        DB::transaction(function () use ($grn, $item, $actor): void {
            $key = 'grn.reversed:'.$grn->id.':'.$item->id;
            $existing = InventoryTransaction::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return;
            }

            $batch = ProductBatch::query()
                ->where('goods_received_note_item_id', $item->id)
                ->lockForUpdate()
                ->first();

            if ($batch === null) {
                return;
            }

            if ((int) $batch->quantity_current !== (int) $batch->quantity_received) {
                throw new Exception('A goods receipt cannot be reversed after its stock has been issued or adjusted.');
            }

            $quantity = (int) $batch->quantity_current;
            $batch->update([
                'quantity_current' => 0,
                'cost_adjustment_kobo' => 0,
                'status' => BatchStatus::Depleted,
            ]);

            InventoryTransaction::create([
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'goods_received_note_item_id' => $item->id,
                'store_id' => $batch->store_id,
                'type' => 'OUT',
                'actor_id' => $actor->id,
                'quantity' => $quantity,
                'unit_cost' => $batch->unit_cost,
                'idempotency_key' => $key,
                'reference_type' => GoodsReceivedNote::class,
                'reference_id' => $grn->id,
                'notes' => 'Reversal of GRN: '.$grn->grn_number,
            ]);
        });
    }

    /**
     * @return array<int, array{batch: ProductBatch, quantity: int, unit_cost: string, cost_kobo: int}>
     */
    public function deductStock(Product $product, int $quantityToDeduct, string $referenceType, string $referenceId, ?Store $store = null): array
    {
        if (! $product->is_inventory_tracked) {
            return [];
        }

        return DB::transaction(function () use ($product, $quantityToDeduct, $referenceType, $referenceId, $store): array {
            $remainingToDeduct = $quantityToDeduct;
            $batchesUsed = [];
            $query = ProductBatch::where('product_id', $product->id)
                ->where('status', BatchStatus::Active->value)
                ->where('quantity_current', '>', 0)
                ->orderBy('created_at', 'asc');

            if ($store) {
                $query->where('store_id', $store->id);
            }

            foreach ($query->lockForUpdate()->get() as $batch) {
                if ($remainingToDeduct <= 0) {
                    break;
                }

                $deductFromThisBatch = min((int) $batch->quantity_current, $remainingToDeduct);
                $costKobo = $batch->consume($deductFromThisBatch);
                $batch->save();

                InventoryTransaction::create([
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'store_id' => $batch->store_id,
                    'type' => 'OUT',
                    'quantity' => $deductFromThisBatch,
                    'unit_cost' => $batch->unit_cost,
                    'idempotency_key' => 'stock.issue:'.Str::ulid(),
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'notes' => 'Stock deducted for sale',
                ]);

                $batchesUsed[] = [
                    'batch' => $batch,
                    'quantity' => $deductFromThisBatch,
                    'unit_cost' => $batch->unit_cost,
                    'cost_kobo' => $costKobo,
                ];

                $remainingToDeduct -= $deductFromThisBatch;
            }

            if ($remainingToDeduct > 0) {
                throw new Exception("Insufficient stock for product: {$product->name}");
            }

            return $batchesUsed;
        });
    }

    public function availableStock(Product $product): ?int
    {
        if (! $product->is_inventory_tracked) {
            return null;
        }

        return (int) ProductBatch::where('product_id', $product->id)
            ->where('status', BatchStatus::Active->value)
            ->sum('quantity_current');
    }

    public function estimateFifoUnitCost(Product $product, int $quantity): float
    {
        if (! $product->is_inventory_tracked) {
            return 0.0;
        }

        $remaining = $quantity;
        $costKobo = 0;
        $batches = ProductBatch::where('product_id', $product->id)
            ->where('status', BatchStatus::Active->value)
            ->where('quantity_current', '>', 0)
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min((int) $batch->quantity_current, $remaining);
            $costKobo += $batch->issueValueKobo($take);
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new Exception("Insufficient stock for product: {$product->name}");
        }

        return ($costKobo / max($quantity, 1)) / 100;
    }

    public function returnSupplierStock(SupplierCreditItem $item, User $actor): int
    {
        return DB::transaction(function () use ($item, $actor): int {
            $credit = $item->credit;
            $key = 'supplier.return.confirmed:'.$item->id;
            $existing = InventoryTransaction::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return $item->inventoryKobo() > 0
                    ? $item->inventoryKobo()
                    : JournalLine::toKobo((string) $existing->unit_cost) * $item->quantity;
            }

            if ($credit->type !== 'return' || $item->goods_received_note_item_id === null || $item->product_batch_id === null) {
                throw new InvalidProcurementStateException('The supplier return line is incomplete.');
            }

            $batch = ProductBatch::query()->whereKey($item->product_batch_id)->lockForUpdate()->firstOrFail();

            if ($batch->goods_received_note_item_id !== $item->goods_received_note_item_id || $batch->supplier_id !== $credit->supplier_id) {
                throw new InvalidProcurementStateException('A supplier return must use the original goods receipt batch.');
            }

            if ($item->quantity <= 0 || $item->quantity > (int) $batch->quantity_current) {
                throw new InvalidProcurementStateException('Only stock still on hand in the original batch can be returned.');
            }

            $valueKobo = $batch->consume($item->quantity);
            $batch->save();

            InventoryTransaction::create([
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'goods_received_note_item_id' => $item->goods_received_note_item_id,
                'store_id' => $batch->store_id,
                'type' => 'OUT',
                'actor_id' => $actor->id,
                'quantity' => $item->quantity,
                'unit_cost' => $batch->unit_cost,
                'idempotency_key' => $key,
                'reference_type' => SupplierCredit::class,
                'reference_id' => $credit->id,
                'notes' => 'Supplier return '.$credit->credit_number,
            ]);

            return $valueKobo;
        });
    }

    public function restoreSupplierReturn(SupplierCreditItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            $key = 'supplier.return.reversed:'.$item->id;

            if (InventoryTransaction::query()->where('idempotency_key', $key)->exists()) {
                return;
            }

            if ($item->product_batch_id === null || $item->inventoryKobo() < 0) {
                throw new InvalidProcurementStateException('The supplier return inventory value is missing.');
            }

            $batch = ProductBatch::query()->whereKey($item->product_batch_id)->lockForUpdate()->firstOrFail();
            $restoredValue = $item->inventoryKobo();

            if ((int) $batch->quantity_current + $item->quantity > (int) $batch->quantity_received) {
                throw new InvalidProcurementStateException('Reversing this return would exceed the original batch quantity.');
            }

            $batch->cost_adjustment_kobo += $restoredValue - ($batch->unitCostKobo() * $item->quantity);
            $batch->quantity_current += $item->quantity;
            $batch->status = BatchStatus::Active;
            $batch->save();

            InventoryTransaction::create([
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'goods_received_note_item_id' => $item->goods_received_note_item_id,
                'store_id' => $batch->store_id,
                'type' => 'IN',
                'actor_id' => $actor->id,
                'quantity' => $item->quantity,
                'unit_cost' => $batch->unit_cost,
                'idempotency_key' => $key,
                'reference_type' => SupplierCredit::class,
                'reference_id' => $item->supplier_credit_id,
                'notes' => 'Reversal of supplier return '.$item->supplier_credit_id,
            ]);
        });
    }

    public function restoreStock(ProductBatch $batch, int $quantity, string $referenceType, string $referenceId, string $note, ?int $valueKobo = null): void
    {
        if ($quantity <= 0) {
            return;
        }

        DB::transaction(function () use ($batch, $quantity, $referenceType, $referenceId, $note, $valueKobo): void {
            $locked = ProductBatch::whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            $restoredValue = $valueKobo ?? ($locked->unitCostKobo() * $quantity);
            $locked->cost_adjustment_kobo += $restoredValue - ($locked->unitCostKobo() * $quantity);
            $locked->quantity_current += $quantity;
            $locked->status = BatchStatus::Active;
            $locked->save();

            InventoryTransaction::create([
                'product_id' => $locked->product_id,
                'batch_id' => $locked->id,
                'store_id' => $locked->store_id,
                'type' => 'IN',
                'quantity' => $quantity,
                'unit_cost' => $locked->unit_cost,
                'idempotency_key' => 'stock.restore:'.Str::ulid(),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'notes' => $note,
            ]);
        });
    }

    private function formatScaled(int $value): string
    {
        return intdiv($value, 10_000).'.'.str_pad((string) ($value % 10_000), 4, '0', STR_PAD_LEFT);
    }
}
