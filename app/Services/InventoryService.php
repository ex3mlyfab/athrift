<?php

namespace App\Services;

use App\Models\InventoryTransaction;
use App\Models\ProductBatch;
use App\Models\Product;
use App\Models\Store;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Exception;

class InventoryService
{
    /**
     * Receive stock from a supplier into a batch.
     */
    public function receiveStock(Product $product, int $quantity, float $unitCost, ?Supplier $supplier = null, ?Store $store = null, ?string $batchNumber = null, ?string $expiryDate = null): ProductBatch
    {
        return DB::transaction(function () use ($product, $quantity, $unitCost, $supplier, $store, $batchNumber, $expiryDate) {
            $batch = ProductBatch::create([
                'product_id' => $product->id,
                'supplier_id' => $supplier?->id,
                'store_id' => $store?->id,
                'batch_number' => $batchNumber,
                'quantity_received' => $quantity,
                'quantity_current' => $quantity,
                'unit_cost' => $unitCost,
                'expiry_date' => $expiryDate,
                'status' => 'available',
            ]);

            InventoryTransaction::create([
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'store_id' => $store?->id,
                'type' => 'IN',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'reference_type' => ProductBatch::class,
                'reference_id' => $batch->id,
                'notes' => 'Stock received from supplier',
            ]);

            // Integrate with AccountingService to log Journal Entry for Asset and Payable
            // This would normally call something like:
            // app(AccountingService::class)->recordPurchase($batch);
            
            // Actually wait, GRN handles the purchase accounting now. 
            // We can leave this as is or call it if receiving stock manually outside a GRN.
            
            return $batch;
        });
    }

    /**
     * Deduct stock for a sale using FIFO logic.
     * Returns an array of batches and quantities used, along with their unit costs for COGS calculation.
     */
    public function deductStock(Product $product, int $quantityToDeduct, string $referenceType, string $referenceId, ?Store $store = null): array
    {
        if (!$product->is_inventory_tracked) {
            return []; // No deduction needed for services
        }

        return DB::transaction(function () use ($product, $quantityToDeduct, $referenceType, $referenceId, $store) {
            $remainingToDeduct = $quantityToDeduct;
            $batchesUsed = [];

            // Fetch available batches for this product (FIFO: oldest first)
            $query = ProductBatch::where('product_id', $product->id)
                ->where('status', 'available')
                ->where('quantity_current', '>', 0)
                ->orderBy('created_at', 'asc');
                
            if ($store) {
                $query->where('store_id', $store->id);
            }

            $availableBatches = $query->lockForUpdate()->get();

            foreach ($availableBatches as $batch) {
                if ($remainingToDeduct <= 0) {
                    break;
                }

                $deductFromThisBatch = min($batch->quantity_current, $remainingToDeduct);
                
                $batch->quantity_current -= $deductFromThisBatch;
                if ($batch->quantity_current === 0) {
                    $batch->status = 'depleted';
                }
                $batch->save();

                InventoryTransaction::create([
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'store_id' => $batch->store_id,
                    'type' => 'OUT',
                    'quantity' => $deductFromThisBatch,
                    'unit_cost' => $batch->unit_cost,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'notes' => 'Stock deducted for sale',
                ]);

                $batchesUsed[] = [
                    'batch' => $batch,
                    'quantity' => $deductFromThisBatch,
                    'unit_cost' => $batch->unit_cost,
                ];

                $remainingToDeduct -= $deductFromThisBatch;
            }

            if ($remainingToDeduct > 0) {
                throw new Exception("Insufficient stock for product: {$product->name}");
            }

            return $batchesUsed;
        });
    }
}
