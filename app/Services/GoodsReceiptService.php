<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PurchaseOrderStatus;
use App\Models\ActivityLog;
use App\Models\CooperativeSetting;
use App\Models\FiscalPeriod;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\InventoryTransaction;
use App\Models\InvoiceGrnAllocation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class GoodsReceiptService
{
    private const MAX_KOBO = 9_000_000_000_000_000;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SupplierPayableService $payables,
        private readonly PurchaseOrderService $orders,
        private readonly PurchaseOrderCalculator $calculator,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): GoodsReceivedNote
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($data, $actor): GoodsReceivedNote {
            $document = $this->normalizeDocument($data, $actor);
            $grn = GoodsReceivedNote::create([
                ...$this->documentAttributes($document),
                'status' => 'draft',
                'received_by_id' => $actor->id,
            ]);

            $this->persistItems($grn, $document['lines']);
            $this->audit($grn, 'goods_receipt.created', $actor, $this->snapshot($grn));

            return $grn->fresh(['items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(GoodsReceivedNote $grn, array $data, User $actor): GoodsReceivedNote
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($grn, $data, $actor): GoodsReceivedNote {
            Supplier::whereKey($grn->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = $this->lockedGrn($grn);

            if (! $locked->isPrepared()) {
                throw new InvalidProcurementStateException('Only a draft goods received note can be edited.');
            }

            if ($locked->batches()->exists()) {
                throw new InvalidProcurementStateException('A goods receipt with inventory movements cannot be edited.');
            }

            $before = $this->snapshot($locked);
            $document = $this->normalizeDocument($data, $actor, $locked);
            $locked->update($this->documentAttributes($document));
            $this->persistItems($locked, $document['lines']);
            $this->audit($locked, 'goods_receipt.updated', $actor, $this->snapshot($locked), $before);

            return $locked->fresh(['items']);
        });
    }

    public function confirm(GoodsReceivedNote $grn, User $actor): GoodsReceivedNote
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($grn, $actor): GoodsReceivedNote {
            Supplier::whereKey($grn->supplier_id)->lockForUpdate()->firstOrFail();

            if ($grn->purchase_order_id !== null) {
                PurchaseOrder::whereKey($grn->purchase_order_id)->lockForUpdate()->firstOrFail();
            }

            $locked = $this->lockedGrn($grn);

            if ($locked->isConfirmed()) {
                return $locked;
            }

            if (! $locked->isPrepared()) {
                throw new InvalidProcurementStateException('Only a draft goods received note can be confirmed.');
            }

            if ($locked->received_by_id === $actor->id) {
                throw new InvalidProcurementStateException('Goods received notes must be confirmed by a different administrator.');
            }

            $data = [
                'supplier_id' => $locked->supplier_id,
                'store_id' => $locked->store_id,
                'purchase_order_id' => $locked->purchase_order_id,
                'received_date' => $locked->received_date->toDateString(),
                'notes' => $locked->notes,
                'payment_terms_days' => $locked->payment_terms_days,
                'freight_amount' => $locked->freight_amount,
                'additional_nonrecoverable_tax_amount' => $locked->additional_nonrecoverable_tax_amount,
                'items' => $locked->items->map(fn (GoodsReceivedNoteItem $item): array => [
                    'purchase_order_item_id' => $item->purchase_order_item_id,
                    'product_id' => $item->product_id,
                    'accepted_quantity' => $item->accepted_quantity,
                    'rejected_quantity' => $item->rejected_quantity,
                    'rejection_reason' => $item->rejection_reason,
                    'unit_cost' => $item->unit_cost,
                    'tax_rate' => $item->tax_rate,
                    'tax_recoverable' => $item->tax_recoverable,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                ])->all(),
            ];
            $document = $this->normalizeDocument($data, $actor, $locked, true);

            if ($document['total_kobo'] > 0) {
                $this->assertOpenPeriod($locked->received_date);
            }

            $locked->update([
                ...$this->documentAttributes($document),
                'confirmed_by_id' => $actor->id,
                'confirmed_at' => now(),
                'status' => 'confirmed',
            ]);
            $this->persistItems($locked, $document['lines']);
            $locked->unsetRelation('items');
            $locked->load('items.product');

            $markup = $this->markupPercentage();

            foreach ($locked->items as $item) {
                if ($item->accepted_quantity <= 0) {
                    continue;
                }

                $this->inventory->receiveGrnStock(
                    $locked,
                    $item,
                    $actor,
                    $this->calculator->withMarkup((string) $item->unit_cost, $markup),
                    $item->landedCostKobo(),
                );
            }

            $payable = $this->payables->recordGrn($locked);
            $locked->update(['journal_entry_id' => $payable?->journal_entry_id]);

            if ($locked->purchase_order_id !== null) {
                $this->orders->syncReceiptProgress($locked->purchaseOrder);
            }

            $this->audit($locked, 'goods_receipt.confirmed', $actor, [
                'status' => $locked->status,
                'accepted_quantity' => $locked->items->sum('accepted_quantity'),
                'rejected_quantity' => $locked->items->sum('rejected_quantity'),
                'total' => $locked->total,
                'journal_entry_id' => $payable?->journal_entry_id,
                'supplier_payable_id' => $payable?->id,
            ]);

            return $locked->fresh(['items']);
        });
    }

    public function cancel(GoodsReceivedNote $grn, User $actor, string $reason): GoodsReceivedNote
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'cancellation');

        return DB::transaction(function () use ($grn, $actor, $reason): GoodsReceivedNote {
            Supplier::whereKey($grn->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = $this->lockedGrn($grn);

            if (! $locked->isPrepared()) {
                throw new InvalidProcurementStateException('Only an unconfirmed goods received note can be cancelled.');
            }

            if ($locked->batches()->exists()) {
                throw new InvalidProcurementStateException('A goods receipt with inventory movements cannot be cancelled.');
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_by_id' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->audit($locked, 'goods_receipt.cancelled', $actor, ['reason' => $reason]);

            return $locked->fresh();
        });
    }

    public function reverse(GoodsReceivedNote $grn, User $actor, string $reason): GoodsReceivedNote
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'reversal');

        return DB::transaction(function () use ($grn, $actor, $reason): GoodsReceivedNote {
            Supplier::whereKey($grn->supplier_id)->lockForUpdate()->firstOrFail();

            if ($grn->purchase_order_id !== null) {
                PurchaseOrder::whereKey($grn->purchase_order_id)->lockForUpdate()->firstOrFail();
            }

            $locked = $this->lockedGrn($grn);

            if ($locked->isReversed()) {
                return $locked;
            }

            if (! $locked->isConfirmed()) {
                throw new InvalidProcurementStateException('Only a confirmed goods received note can be reversed.');
            }

            if ($locked->confirmed_by_id === $actor->id) {
                throw new InvalidProcurementStateException('A goods receipt cannot be reversed by the administrator who confirmed it.');
            }

            $blockers = $this->reversalBlockers($locked);

            if ($blockers !== []) {
                throw new InvalidProcurementStateException($blockers[0]);
            }

            $reversal = null;

            if ($locked->journal_entry_id !== null) {
                $this->assertOpenPeriod(now());
                $reversal = $this->ledger->reverse($locked->journalEntry, $reason, $actor);
            } elseif ($locked->totalKobo() > 0) {
                throw new InvalidProcurementStateException('The goods receipt journal is missing and cannot be reversed safely.');
            }

            $this->payables->reverseGrn($locked, $actor, $reversal);

            foreach ($locked->items as $item) {
                $this->inventory->reverseGrnStock($locked, $item, $actor);
            }

            $locked->update([
                'status' => 'reversed',
                'reversed_by_id' => $actor->id,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
                'reversal_journal_entry_id' => $reversal?->id,
            ]);

            if ($locked->purchase_order_id !== null) {
                $this->orders->syncReceiptProgress($locked->purchaseOrder);
            }

            $this->audit($locked, 'goods_receipt.reversed', $actor, [
                'reason' => $reason,
                'journal_entry_id' => $reversal?->id,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return list<string>
     */
    public function reversalBlockers(GoodsReceivedNote $grn): array
    {
        if (! $grn->isConfirmed()) {
            return ['Only a confirmed goods receipt can be reversed.'];
        }

        $blockers = [];
        $itemIds = GoodsReceivedNoteItem::query()->where('goods_received_note_id', $grn->id)->pluck('id');
        $acceptedLines = GoodsReceivedNoteItem::query()
            ->where('goods_received_note_id', $grn->id)
            ->where('accepted_quantity', '>', 0)
            ->count();
        $batches = ProductBatch::query()->whereIn('goods_received_note_item_id', $itemIds)->get();
        $batchIds = $batches->pluck('id');

        if ($acceptedLines !== $batches->count()) {
            $blockers[] = 'The goods receipt inventory batches are incomplete.';
        }

        if ($batches->contains(fn (ProductBatch $batch): bool => (int) $batch->quantity_current !== (int) $batch->quantity_received)) {
            $blockers[] = 'The received stock has been issued or adjusted.';
        }

        if ($batchIds->isNotEmpty() && InventoryTransaction::query()
            ->whereIn('batch_id', $batchIds)
            ->where(fn ($query) => $query->where('type', 'OUT')->orWhere(fn ($adjustment) => $adjustment->where('type', 'ADJUSTMENT')->where('quantity', '<', 0)))
            ->exists()) {
            $blockers[] = 'A downstream stock movement depends on this goods receipt.';
        }

        $payable = SupplierPayable::query()
            ->where('source_type', $grn->getMorphClass())
            ->where('source_id', $grn->id)
            ->first();

        if ($itemIds->isNotEmpty() && InvoiceGrnAllocation::query()
            ->whereIn('goods_received_note_item_id', $itemIds)
            ->whereHas(
                'invoiceItem.invoice',
                fn ($query) => $query->whereIn('status', SupplierInvoiceService::MATCHED_STATUSES),
            )
            ->exists()) {
            $blockers[] = 'A supplier invoice allocation depends on this goods receipt.';
        }

        if ($payable !== null && ($payable->settledKobo() !== 0 || $payable->paymentAllocations()->exists())) {
            $blockers[] = 'A supplier payment allocation depends on this goods receipt.';
        }

        if ($grn->paymentVouchers()->where('status', 'paid')->exists()) {
            $blockers[] = 'A paid supplier voucher depends on this goods receipt.';
        }

        if ($grn->purchaseOrder !== null && in_array($grn->purchaseOrder->status, [PurchaseOrderStatus::Closed->value, PurchaseOrderStatus::Cancelled->value], true)) {
            $blockers[] = 'A closed or cancelled purchase order cannot have its receipt reversed.';
        }

        return array_values(array_unique($blockers));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeDocument(array $data, User $actor, ?GoodsReceivedNote $existing = null, bool $confirming = false): array
    {
        $order = null;

        if (! empty($data['purchase_order_id'])) {
            $order = PurchaseOrder::query()
                ->whereKey((string) $data['purchase_order_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertReceivable($order);

            if ((string) $data['supplier_id'] !== $order->supplier_id || (string) $data['store_id'] !== $order->store_id) {
                throw new InvalidArgumentException('The goods receipt supplier and store must match the purchase order.');
            }
        } elseif (! $confirming && ! $actor->can('commerce.grn.non-po')) {
            throw new InvalidProcurementStateException('Receiving goods without a purchase order requires the non-PO receiving permission.');
        }

        $supplier = Supplier::whereKey($order !== null ? $order->supplier_id : (string) $data['supplier_id'])->lockForUpdate()->firstOrFail();
        $store = Store::whereKey($order !== null ? $order->store_id : (string) $data['store_id'])->lockForUpdate()->firstOrFail();

        if ($order === null && ! $confirming) {
            if (! $supplier->isActive()) {
                throw new InvalidProcurementStateException('Only an active supplier can receive goods without a purchase order.');
            }

            if (! $store->is_active) {
                throw new InvalidProcurementStateException('Only an active store can receive goods.');
            }
        }

        $orderItems = $order?->items()->get()->keyBy('id') ?? new Collection;
        $orderItemIds = array_values(array_map(
            static fn (int|string $id): string => (string) $id,
            $orderItems->keys()->all(),
        ));
        $previous = $this->previousReceiptAmounts($orderItemIds, $existing?->id);
        $usedOrderItems = [];
        $lines = [];
        $rawLines = $data['items'] ?? [];

        foreach ($rawLines as $rawLine) {
            $orderItem = null;
            $orderItemId = isset($rawLine['purchase_order_item_id']) ? (string) $rawLine['purchase_order_item_id'] : null;

            if ($order !== null) {
                if ($orderItemId === null || ! $orderItems->has($orderItemId) || in_array($orderItemId, $usedOrderItems, true)) {
                    throw new InvalidArgumentException('Every goods receipt line must reference a distinct line on the purchase order.');
                }

                $orderItem = $orderItems->get($orderItemId);
                $usedOrderItems[] = $orderItemId;

                if ((string) $rawLine['product_id'] !== $orderItem->product_id) {
                    throw new InvalidArgumentException('The goods receipt product does not match the purchase order line.');
                }
            }

            $product = $orderItem !== null
                ? $orderItem->product
                : Product::query()->findOrFail((string) $rawLine['product_id']);

            if (! $product->is_inventory_tracked) {
                throw new InvalidProcurementStateException("Product [{$product->name}] is not inventory-tracked.");
            }

            if ($order === null && ! $confirming && ! $product->is_active) {
                throw new InvalidProcurementStateException("Product [{$product->name}] is inactive.");
            }

            $accepted = (int) ($rawLine['accepted_quantity'] ?? $rawLine['quantity'] ?? 0);
            $rejected = (int) ($rawLine['rejected_quantity'] ?? 0);
            $rejectionReason = trim((string) ($rawLine['rejection_reason'] ?? '')) ?: null;

            if ($accepted < 0 || $rejected < 0 || ($accepted + $rejected) < 1) {
                throw new InvalidArgumentException('Each goods receipt line must have a positive accepted or rejected quantity.');
            }

            if ($rejected > 0 && $rejectionReason === null) {
                throw new InvalidArgumentException('A reason is required for every rejected quantity.');
            }

            $ordered = $orderItem?->quantity;
            $previousLine = $orderItemId === null ? null : ($previous[$orderItemId] ?? null);
            $previouslyReceived = $previousLine['accepted_quantity'] ?? 0;
            $previousSubtotalKobo = $previousLine['subtotal_kobo'] ?? 0;
            $previousTaxKobo = $previousLine['tax_kobo'] ?? 0;

            if ($ordered !== null && ($previouslyReceived + $accepted) > $ordered) {
                throw new InvalidProcurementStateException('Cumulative accepted quantity cannot exceed the approved purchase order quantity.');
            }

            $unitCost = (string) ($orderItem !== null ? $orderItem->unit_cost : ($rawLine['unit_cost'] ?? ''));
            $taxRate = (string) ($orderItem !== null ? $orderItem->tax_rate : ($rawLine['tax_rate'] ?? $supplier->default_vat_rate));
            $validated = $this->calculator->line($unitCost, 1, $taxRate);
            $subtotalKobo = 0;
            $taxKobo = 0;

            if ($accepted > 0) {
                $cumulative = $this->calculator->line($unitCost, $previouslyReceived + $accepted, $taxRate);
                $subtotalKobo = $cumulative['subtotal_kobo'] - $previousSubtotalKobo;
                $taxKobo = $cumulative['tax_kobo'] - $previousTaxKobo;

                if ($subtotalKobo < 0 || $taxKobo < 0) {
                    throw new InvalidProcurementStateException('A goods receipt cannot reduce amounts already recognized against the purchase order line.');
                }
            }

            $recoverable = $orderItem !== null || (bool) ($rawLine['tax_recoverable'] ?? true);
            $recoverableTaxKobo = $recoverable ? $taxKobo : 0;
            $nonrecoverableTaxKobo = $recoverable ? 0 : $taxKobo;

            $lines[] = [
                'purchase_order_item_id' => $orderItemId,
                'product_id' => $product->id,
                'product_snapshot' => $this->productSnapshot($product),
                'ordered_quantity' => $ordered,
                'previously_received_quantity' => $previouslyReceived,
                'quantity' => $accepted,
                'accepted_quantity' => $accepted,
                'rejected_quantity' => $rejected,
                'rejection_reason' => $rejectionReason,
                'unit_cost' => $validated['unit_cost'],
                'tax_rate' => $validated['tax_rate'],
                'tax_recoverable' => $recoverable,
                'line_subtotal' => $this->fromKobo($subtotalKobo),
                'tax_amount' => $this->fromKobo($recoverableTaxKobo),
                'nonrecoverable_tax_amount' => $this->fromKobo($nonrecoverableTaxKobo),
                'freight_amount' => '0.0000',
                'landed_cost' => $this->fromKobo($subtotalKobo + $nonrecoverableTaxKobo),
                'total_amount' => $this->fromKobo($subtotalKobo + $taxKobo),
                'expiry_date' => empty($rawLine['expiry_date']) ? null : Carbon::parse((string) $rawLine['expiry_date'])->toDateString(),
                'subtotal_kobo' => $subtotalKobo,
                'tax_kobo' => $recoverableTaxKobo,
                'nonrecoverable_tax_kobo' => $nonrecoverableTaxKobo,
            ];
        }

        if ($lines === []) {
            throw new InvalidArgumentException('A goods receipt requires at least one line.');
        }

        $freightKobo = $this->calculator->toKobo((string) ($data['freight_amount'] ?? '0'));
        $additionalTaxKobo = $this->calculator->toKobo((string) ($data['additional_nonrecoverable_tax_amount'] ?? $data['nonrecoverable_tax_amount'] ?? '0'));
        $weights = array_map(fn (array $line): int => $line['subtotal_kobo'], $lines);
        $freightAllocation = $this->allocate($freightKobo, $weights);
        $taxAllocation = $this->allocate($additionalTaxKobo, $weights);
        $subtotalKobo = 0;
        $taxKobo = 0;
        $nonrecoverableTaxKobo = 0;
        $landedCostKobo = 0;
        $totalKobo = 0;

        foreach ($lines as $index => &$line) {
            $line['freight_amount'] = $this->fromKobo($freightAllocation[$index]);
            $lineNonrecoverableTaxKobo = $line['nonrecoverable_tax_kobo'] + $taxAllocation[$index];
            $line['nonrecoverable_tax_amount'] = $this->fromKobo($lineNonrecoverableTaxKobo);
            $lineLandedCostKobo = $line['subtotal_kobo'] + $lineNonrecoverableTaxKobo + $freightAllocation[$index];
            $line['landed_cost'] = $this->fromKobo($lineLandedCostKobo);
            $line['total_amount'] = $this->fromKobo($lineLandedCostKobo + $line['tax_kobo']);

            $subtotalKobo += $line['subtotal_kobo'];
            $taxKobo += $line['tax_kobo'];
            $nonrecoverableTaxKobo += $lineNonrecoverableTaxKobo;
            $landedCostKobo += $lineLandedCostKobo;
            $totalKobo += $lineLandedCostKobo + $line['tax_kobo'];
            unset($line['subtotal_kobo'], $line['tax_kobo'], $line['nonrecoverable_tax_kobo']);
        }
        unset($line);

        if ($totalKobo > self::MAX_KOBO) {
            throw new InvalidArgumentException('The goods receipt exceeds the supported total.');
        }

        $paymentTerms = $order !== null
            ? $order->payment_terms_days
            : (int) ($data['payment_terms_days'] ?? $supplier->payment_terms_days);

        if ($paymentTerms < 0 || $paymentTerms > 3650) {
            throw new InvalidArgumentException('Payment terms must be between 0 and 3650 days.');
        }

        return [
            'supplier_id' => $supplier->id,
            'store_id' => $store->id,
            'purchase_order_id' => $order?->id,
            'received_date' => Carbon::parse((string) $data['received_date'])->startOfDay()->toDateString(),
            'payment_terms_days' => $paymentTerms,
            'supplier_snapshot' => $order !== null ? $order->supplier_snapshot : $this->supplierSnapshot($supplier),
            'store_snapshot' => $order !== null ? $order->store_snapshot : $this->storeSnapshot($store),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'subtotal' => $this->fromKobo($subtotalKobo),
            'tax_total' => $this->fromKobo($taxKobo),
            'freight_amount' => $this->fromKobo($freightKobo),
            'nonrecoverable_tax_amount' => $this->fromKobo($nonrecoverableTaxKobo),
            'additional_nonrecoverable_tax_amount' => $this->fromKobo($additionalTaxKobo),
            'landed_cost_total' => $this->fromKobo($landedCostKobo),
            'total' => $this->fromKobo($totalKobo),
            'total_kobo' => $totalKobo,
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function documentAttributes(array $document): array
    {
        return collect($document)->except(['lines', 'total_kobo'])->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function persistItems(GoodsReceivedNote $grn, array $lines): void
    {
        $grn->items()->delete();

        foreach ($lines as $line) {
            $grn->items()->create($line);
        }

        $grn->unsetRelation('items');
    }

    /**
     * @param  list<string>  $orderItemIds
     * @return array<string, array{accepted_quantity: int, subtotal_kobo: int, tax_kobo: int}>
     */
    private function previousReceiptAmounts(array $orderItemIds, ?string $excludeGrnId): array
    {
        if ($orderItemIds === []) {
            return [];
        }

        $items = GoodsReceivedNoteItem::query()
            ->whereIn('purchase_order_item_id', $orderItemIds)
            ->whereHas('goodsReceivedNote', function ($query) use ($excludeGrnId): void {
                $query->whereIn('status', ['draft', 'received', 'confirmed']);

                if ($excludeGrnId !== null) {
                    $query->whereKeyNot($excludeGrnId);
                }
            })
            ->get(['purchase_order_item_id', 'accepted_quantity', 'line_subtotal', 'tax_amount', 'nonrecoverable_tax_amount']);

        $amounts = [];

        foreach ($items as $item) {
            $orderItemId = (string) $item->purchase_order_item_id;
            $amounts[$orderItemId] ??= [
                'accepted_quantity' => 0,
                'subtotal_kobo' => 0,
                'tax_kobo' => 0,
            ];
            $amounts[$orderItemId]['accepted_quantity'] += (int) $item->accepted_quantity;
            $amounts[$orderItemId]['subtotal_kobo'] += $this->calculator->toKobo((string) $item->line_subtotal);
            $amounts[$orderItemId]['tax_kobo'] += $this->calculator->toKobo((string) $item->tax_amount)
                + $this->calculator->toKobo((string) $item->nonrecoverable_tax_amount);
        }

        return $amounts;
    }

    private function assertReceivable(PurchaseOrder $order): void
    {
        if ($order->pending_revision_id !== null) {
            throw new InvalidProcurementStateException('Resolve the pending purchase order revision before receiving goods.');
        }

        if (! in_array($order->status, [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value, PurchaseOrderStatus::Received->value], true)) {
            throw new InvalidProcurementStateException('Only an approved purchase order can receive goods.');
        }
    }

    private function assertOpenPeriod(CarbonInterface $date): void
    {
        $open = FiscalPeriod::query()
            ->open()
            ->where('starts_on', '<=', $date->toDateString())
            ->where('ends_on', '>=', $date->toDateString())
            ->exists();

        if (! $open) {
            throw new ClosedPeriodException('No open fiscal period covers the goods receipt date.');
        }
    }

    /**
     * @param  list<int>  $weights
     * @return array<int, int>
     */
    private function allocate(int $amount, array $weights): array
    {
        $allocations = array_fill(0, count($weights), 0);

        if ($amount === 0) {
            return $allocations;
        }

        $totalWeight = array_sum($weights);

        if ($totalWeight <= 0) {
            throw new InvalidArgumentException('Freight and additional tax require accepted goods with a positive value.');
        }

        $remainders = [];
        $allocated = 0;

        foreach ($weights as $index => $weight) {
            [$share, $remainder] = $this->divideProduct($amount, $weight, $totalWeight);
            $allocations[$index] = $share;
            $remainders[$index] = $remainder;
            $allocated += $share;
        }

        $indices = array_keys($weights);
        usort($indices, fn (int $left, int $right): int => ($remainders[$right] <=> $remainders[$left]) ?: ($left <=> $right));
        $remaining = $amount - $allocated;

        foreach (array_slice($indices, 0, $remaining) as $index) {
            $allocations[$index]++;
        }

        return $allocations;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function divideProduct(int $amount, int $multiplier, int $divisor): array
    {
        $quotient = 0;
        $remainder = 0;
        $bits = $multiplier > 0 ? strlen(decbin($multiplier)) : 0;

        for ($bit = $bits - 1; $bit >= 0; $bit--) {
            $remainder = ($remainder * 2) + ((($multiplier >> $bit) & 1) === 1 ? $amount : 0);

            $quotient = ($quotient * 2) + intdiv($remainder, $divisor);
            $remainder %= $divisor;
        }

        return [$quotient, $remainder];
    }

    private function markupPercentage(): string
    {
        $setting = CooperativeSetting::query()->where('key', 'default_markup_percentage')->value('value');

        return $setting !== null && is_numeric($setting) ? (string) $setting : '50';
    }

    private function lockedGrn(GoodsReceivedNote $grn): GoodsReceivedNote
    {
        return GoodsReceivedNote::query()->whereKey($grn->id)->lockForUpdate()->firstOrFail();
    }

    private function reason(string $reason, string $type): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidArgumentException("A {$type} reason is required.");
        }

        return $reason;
    }

    private function assertAdmin(User $actor): void
    {
        if (! $actor->isAdmin()) {
            throw new InvalidProcurementStateException('Only an administrator can manage goods receipts.');
        }
    }

    private function fromKobo(int $kobo): string
    {
        return Money::ofKobo($kobo)->toDecimal();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(GoodsReceivedNote $grn): array
    {
        $grn->loadMissing('items');

        return [
            'supplier_id' => $grn->supplier_id,
            'store_id' => $grn->store_id,
            'purchase_order_id' => $grn->purchase_order_id,
            'received_date' => $grn->received_date->toDateString(),
            'payment_terms_days' => $grn->payment_terms_days,
            'subtotal' => $grn->subtotal,
            'tax_total' => $grn->tax_total,
            'freight_amount' => $grn->freight_amount,
            'nonrecoverable_tax_amount' => $grn->nonrecoverable_tax_amount,
            'additional_nonrecoverable_tax_amount' => $grn->additional_nonrecoverable_tax_amount,
            'landed_cost_total' => $grn->landed_cost_total,
            'total' => $grn->total,
            'items' => $grn->items->map(fn (GoodsReceivedNoteItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'purchase_order_item_id' => $item->purchase_order_item_id,
                'accepted_quantity' => $item->accepted_quantity,
                'rejected_quantity' => $item->rejected_quantity,
                'unit_cost' => $item->unit_cost,
                'tax_rate' => $item->tax_rate,
                'landed_cost' => $item->landed_cost,
                'total_amount' => $item->total_amount,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>|null  $oldValues
     */
    private function audit(GoodsReceivedNote $grn, string $action, User $actor, array $newValues, ?array $oldValues = null): void
    {
        ActivityLog::create([
            'actor_id' => $actor->id,
            'actor_type' => 'admin',
            'action' => $action,
            'subject_type' => GoodsReceivedNote::class,
            'subject_id' => $grn->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'occurred_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierSnapshot(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'code' => $supplier->code,
            'name' => $supplier->name,
            'legal_name' => $supplier->legal_name,
            'tax_id' => $supplier->tax_id,
            'payment_terms_days' => $supplier->payment_terms_days,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storeSnapshot(Store $store): array
    {
        return [
            'id' => $store->id,
            'name' => $store->name,
            'location' => $store->location,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function productSnapshot(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'sku' => $product->sku,
            'type' => $product->type,
            'is_inventory_tracked' => $product->is_inventory_tracked,
        ];
    }
}
