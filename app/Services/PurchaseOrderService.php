<?php

declare(strict_types=1);

namespace App\Services;

use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PurchaseOrderRevisionStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderRevision;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PurchaseOrderService
{
    public function __construct(
        private readonly PurchaseOrderCalculator $calculator,
        private readonly SupplierPayableService $payables,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PurchaseOrder
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($data, $actor): PurchaseOrder {
            $supplier = $this->activeSupplier((string) $data['supplier_id'], true);
            $store = $this->activeStore((string) $data['store_id']);
            $document = $this->normalizeDocument($data, $supplier, $store);

            $order = PurchaseOrder::create([
                ...$this->documentAttributes($document),
                'po_number' => $this->nextNumber(),
                'status' => PurchaseOrderStatus::Draft->value,
                'revision_number' => 0,
                'created_by' => $actor->id,
            ]);

            $this->persistItems($order, $document['lines']);
            $this->audit($order, 'purchase_order.created', $actor, $this->documentSnapshot($order));

            return $order->fresh()->load('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $order, array $data, User $actor): PurchaseOrder
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($order, $data, $actor): PurchaseOrder {
            $supplier = $this->activeSupplier((string) $data['supplier_id'], true);
            $store = $this->activeStore((string) $data['store_id']);
            $locked = $this->lockedOrder($order);

            if ($locked->statusEnum() !== PurchaseOrderStatus::Draft || $locked->pending_revision_id !== null) {
                throw new InvalidProcurementStateException('Only an unsubmitted draft purchase order can be edited.');
            }

            if ($locked->goodsReceivedNotes()->exists()) {
                throw new InvalidProcurementStateException('A purchase order linked to a goods received note cannot be edited directly.');
            }

            $before = $this->documentSnapshot($locked);
            $document = $this->normalizeDocument($data, $supplier, $store, $locked->items);
            $locked->update($this->documentAttributes($document));
            $this->persistItems($locked, $document['lines']);
            $this->audit($locked, 'purchase_order.updated', $actor, $this->documentSnapshot($locked), $before);

            return $locked->fresh()->load('items');
        });
    }

    public function submit(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($order, $actor): PurchaseOrder {
            $supplier = $this->activeSupplier($order->supplier_id, true);
            $locked = $this->lockedOrder($order);

            if ($locked->statusEnum() !== PurchaseOrderStatus::Draft || $locked->pending_revision_id !== null) {
                throw new InvalidProcurementStateException('Only a draft purchase order can be submitted.');
            }

            $this->activeStore($locked->store_id);
            $before = $this->documentSnapshot($locked);
            $locked->update([
                'status' => PurchaseOrderStatus::PendingApproval->value,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);

            $this->audit($locked, 'purchase_order.submitted', $actor, [
                'from' => PurchaseOrderStatus::Draft->value,
                'to' => PurchaseOrderStatus::PendingApproval->value,
                'total' => $locked->total,
                'supplier_id' => $supplier->id,
            ], ['status' => $before['status']]);

            return $locked->fresh();
        });
    }

    public function approve(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($order, $actor): PurchaseOrder {
            $supplier = $this->activeSupplier($order->supplier_id, true);
            $locked = $this->lockedOrder($order);

            if ($locked->statusEnum() !== PurchaseOrderStatus::PendingApproval) {
                throw new InvalidProcurementStateException('Only a purchase order awaiting approval can be approved.');
            }

            if ($locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('Purchase orders must be approved by a different administrator.');
            }

            $this->activeStore($locked->store_id);
            $this->assertCreditLimit($supplier, $locked->totalKobo(), $locked);
            $locked->update([
                'status' => PurchaseOrderStatus::Approved->value,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            $this->audit($locked, 'purchase_order.approved', $actor, [
                'status' => $locked->status,
                'total' => $locked->total,
                'credit_exposure' => $this->creditExposure($supplier, $locked->totalKobo(), $locked),
            ]);

            return $locked->fresh();
        });
    }

    public function reject(PurchaseOrder $order, User $actor, string $reason): PurchaseOrder
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'rejection');

        return DB::transaction(function () use ($order, $actor, $reason): PurchaseOrder {
            $this->activeSupplier($order->supplier_id, true);
            $locked = $this->lockedOrder($order);

            if ($locked->statusEnum() !== PurchaseOrderStatus::PendingApproval) {
                throw new InvalidProcurementStateException('Only a purchase order awaiting approval can be rejected.');
            }

            if ($locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('Purchase orders must be rejected by a different administrator.');
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Rejected->value,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);
            $this->audit($locked, 'purchase_order.rejected', $actor, ['reason' => $reason, 'status' => $locked->status]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function revise(PurchaseOrder $order, array $data, User $actor): PurchaseOrderRevision
    {
        $this->assertAdmin($actor);
        $reason = $this->reason((string) ($data['reason'] ?? ''), 'revision');

        return DB::transaction(function () use ($order, $data, $actor, $reason): PurchaseOrderRevision {
            $supplier = $this->activeSupplier((string) $data['supplier_id'], true);
            $store = $this->activeStore((string) $data['store_id']);
            $locked = $this->lockedOrder($order);

            if (! in_array($locked->statusEnum(), [PurchaseOrderStatus::Rejected, PurchaseOrderStatus::Approved, PurchaseOrderStatus::PartiallyReceived], true)) {
                throw new InvalidProcurementStateException('This purchase order cannot be revised in its current status.');
            }

            if ($locked->pending_revision_id !== null) {
                throw new InvalidProcurementStateException('Resolve the pending purchase order revision first.');
            }

            $before = $this->documentSnapshot($locked);
            $document = $this->normalizeDocument($data, $supplier, $store, $locked->items, true);
            $revisionNumber = $locked->revision_number + 1;
            $revision = PurchaseOrderRevision::create([
                'purchase_order_id' => $locked->id,
                'revision_number' => $revisionNumber,
                'status' => PurchaseOrderRevisionStatus::Pending->value,
                'reason' => $reason,
                'before_snapshot' => $before,
                'after_snapshot' => $this->snapshotDocument($document),
                'created_by' => $actor->id,
            ]);

            $locked->update([
                'pending_revision_id' => $revision->id,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            $this->audit($locked, 'purchase_order.revision_requested', $actor, [
                'revision_id' => $revision->id,
                'revision_number' => $revisionNumber,
                'reason' => $reason,
                'after_snapshot' => $revision->after_snapshot,
            ], ['before_snapshot' => $before]);

            return $revision->fresh();
        });
    }

    public function approveRevision(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($order, $actor): PurchaseOrder {
            $locked = $this->lockedOrder($order);
            $revision = $this->pendingRevision($locked);

            if ($revision->created_by === $actor->id) {
                throw new InvalidProcurementStateException('A purchase order revision must be approved by a different administrator.');
            }

            $document = $revision->after_snapshot;
            $supplier = $this->activeSupplier((string) $document['supplier_id'], true);
            $this->activeStore((string) $document['store_id']);
            $this->assertCreditLimit($supplier, $this->calculator->toKobo((string) $document['total']), $locked);

            $revision->update([
                'status' => PurchaseOrderRevisionStatus::Approved->value,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_reason' => null,
            ]);
            $locked->update([
                ...$this->documentAttributes($document),
                'status' => PurchaseOrderStatus::Approved->value,
                'revision_number' => $revision->revision_number,
                'pending_revision_id' => null,
                'submitted_by' => $revision->created_by,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);
            $this->persistItems($locked, $document['lines']);
            $this->audit($locked, 'purchase_order.revision_approved', $actor, [
                'revision_id' => $revision->id,
                'revision_number' => $revision->revision_number,
                'after_snapshot' => $this->documentSnapshot($locked),
                'credit_exposure' => $this->creditExposure($supplier, $locked->totalKobo(), $locked),
            ]);

            return $this->syncReceiptProgress($locked);
        });
    }

    public function rejectRevision(PurchaseOrder $order, User $actor, string $reason): PurchaseOrder
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'decision');

        return DB::transaction(function () use ($order, $actor, $reason): PurchaseOrder {
            $locked = $this->lockedOrder($order);
            $revision = $this->pendingRevision($locked);

            if ($revision->created_by === $actor->id) {
                throw new InvalidProcurementStateException('A purchase order revision must be rejected by a different administrator.');
            }

            $revision->update([
                'status' => PurchaseOrderRevisionStatus::Rejected->value,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ]);
            $locked->update(['pending_revision_id' => null]);
            $this->audit($locked, 'purchase_order.revision_rejected', $actor, [
                'revision_id' => $revision->id,
                'revision_number' => $revision->revision_number,
                'reason' => $reason,
                'status' => $locked->status,
            ]);

            return $locked->fresh();
        });
    }

    public function cancel(PurchaseOrder $order, User $actor, string $reason): PurchaseOrder
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'cancellation');

        return DB::transaction(function () use ($order, $actor, $reason): PurchaseOrder {
            $locked = $this->lockedOrder($order);

            if ($locked->pending_revision_id !== null) {
                throw new InvalidProcurementStateException('Resolve the pending purchase order revision before cancellation.');
            }

            if (! in_array($locked->statusEnum(), [PurchaseOrderStatus::Draft, PurchaseOrderStatus::PendingApproval, PurchaseOrderStatus::Rejected, PurchaseOrderStatus::Approved, PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received], true)) {
                throw new InvalidProcurementStateException('Only a purchase order without a confirmed receipt can be cancelled.');
            }

            if ($locked->goodsReceivedNotes()->whereIn('status', ['draft', 'received'])->exists()) {
                throw new InvalidProcurementStateException('Resolve draft goods received notes before cancelling the purchase order.');
            }

            $progress = $this->receiptProgress($locked);
            if ($progress['received_quantity'] > 0) {
                $message = $progress['remaining_quantity'] > 0
                    ? 'Close the remaining quantity instead of cancelling a received purchase order.'
                    : 'A fully received purchase order cannot be cancelled; close it instead.';
                throw new InvalidProcurementStateException($message);
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Cancelled->value,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->audit($locked, 'purchase_order.cancelled', $actor, ['reason' => $reason, 'status' => $locked->status]);

            return $locked->fresh();
        });
    }

    public function close(PurchaseOrder $order, User $actor, string $reason): PurchaseOrder
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'closure');

        return DB::transaction(function () use ($order, $actor, $reason): PurchaseOrder {
            $locked = $this->lockedOrder($order);

            if ($locked->pending_revision_id !== null) {
                throw new InvalidProcurementStateException('Resolve the pending purchase order revision before closure.');
            }

            if ($locked->goodsReceivedNotes()->whereIn('status', ['draft', 'received'])->exists()) {
                throw new InvalidProcurementStateException('Resolve draft goods received notes before closing the purchase order.');
            }

            if (! in_array($locked->statusEnum(), [PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received], true)) {
                throw new InvalidProcurementStateException('Only a partially or fully received purchase order can be closed.');
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Closed->value,
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'closure_reason' => $reason,
            ]);
            $this->audit($locked, 'purchase_order.closed', $actor, [
                'reason' => $reason,
                'progress' => $this->receiptProgress($locked),
            ]);

            return $locked->fresh();
        });
    }

    public function syncReceiptProgress(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            $locked = $this->lockedOrder($order);

            if (! in_array($locked->statusEnum(), [PurchaseOrderStatus::Approved, PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received], true)) {
                return $locked;
            }

            $progress = $this->receiptProgress($locked);
            $status = match (true) {
                $progress['ordered_quantity'] > 0 && $progress['received_quantity'] >= $progress['ordered_quantity'] => PurchaseOrderStatus::Received,
                $progress['received_quantity'] > 0 => PurchaseOrderStatus::PartiallyReceived,
                default => PurchaseOrderStatus::Approved,
            };

            if ($locked->status === $status->value) {
                return $locked;
            }

            $before = $locked->status;
            $locked->update(['status' => $status->value]);
            $this->audit($locked, 'purchase_order.receipt_progress', null, [
                'from' => $before,
                'to' => $status->value,
                ...$progress,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return array{ordered_quantity: int, received_quantity: int, remaining_quantity: int, percentage: int, items: array<int, array{id: string, ordered_quantity: int, received_quantity: int, remaining_quantity: int, percentage: int}>}
     */
    public function receiptProgress(PurchaseOrder $order): array
    {
        $items = $order->items()->get();
        $received = $this->receivedQuantities($items, true);
        $lines = [];
        $orderedTotal = 0;
        $receivedTotal = 0;

        foreach ($items as $item) {
            $ordered = $item->quantity;
            $receivedQuantity = (int) ($received[$item->id] ?? 0);
            $remaining = max(0, $ordered - $receivedQuantity);
            $orderedTotal += $ordered;
            $receivedTotal += $receivedQuantity;
            $lines[] = [
                'id' => $item->id,
                'ordered_quantity' => $ordered,
                'received_quantity' => $receivedQuantity,
                'remaining_quantity' => $remaining,
                'percentage' => $this->percentage($receivedQuantity, $ordered),
            ];
        }

        return [
            'ordered_quantity' => $orderedTotal,
            'received_quantity' => $receivedTotal,
            'remaining_quantity' => max(0, $orderedTotal - $receivedTotal),
            'percentage' => $this->percentage($receivedTotal, $orderedTotal),
            'items' => $lines,
        ];
    }

    /**
     * @return array{payables_kobo: int, commitments_kobo: int, proposed_kobo: int, exposure_kobo: int, limit_kobo: int|null, remaining_kobo: int|null}
     */
    public function creditExposure(Supplier $supplier, int $proposedKobo, ?PurchaseOrder $exclude = null): array
    {
        $payablesKobo = $this->payables->outstandingKobo($supplier->id);
        $commitmentsQuery = PurchaseOrder::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value]);

        if ($exclude !== null) {
            $commitmentsQuery->whereKeyNot($exclude->id);
        }

        $commitmentsKobo = 0;
        foreach ($commitmentsQuery->get(['total']) as $commitment) {
            $commitmentsKobo += $this->calculator->toKobo((string) $commitment->total);
        }

        $exposureKobo = $payablesKobo + $commitmentsKobo + $proposedKobo;
        $limitKobo = $supplier->credit_limit === null ? null : $this->calculator->toKobo((string) $supplier->credit_limit);

        return [
            'payables_kobo' => $payablesKobo,
            'commitments_kobo' => $commitmentsKobo,
            'proposed_kobo' => $proposedKobo,
            'exposure_kobo' => $exposureKobo,
            'limit_kobo' => $limitKobo,
            'remaining_kobo' => $limitKobo === null ? null : $limitKobo - $exposureKobo,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, PurchaseOrderItem>|null  $existingItems
     * @return array<string, mixed>
     */
    private function normalizeDocument(array $data, Supplier $supplier, Store $store, ?Collection $existingItems = null, bool $revision = false): array
    {
        if (($data['currency'] ?? 'NGN') !== 'NGN') {
            throw new InvalidArgumentException('Purchase orders currently support NGN only.');
        }

        $orderDate = Carbon::parse((string) $data['order_date'])->startOfDay();
        $expectedDate = empty($data['expected_date']) ? null : Carbon::parse((string) $data['expected_date'])->startOfDay();

        if ($expectedDate !== null && $expectedDate->lt($orderDate)) {
            throw new InvalidArgumentException('The expected date cannot precede the purchase order date.');
        }

        $paymentTerms = (int) ($data['payment_terms_days'] ?? $supplier->payment_terms_days);
        if ($paymentTerms < 0 || $paymentTerms > 3650) {
            throw new InvalidArgumentException('Payment terms must be between 0 and 3650 days.');
        }

        $existingById = $existingItems?->keyBy('id') ?? new Collection;
        $usedIds = [];
        $lines = [];
        $rawLines = $data['lines'] ?? [];

        foreach ($rawLines as $index => $rawLine) {
            $lineId = isset($rawLine['id']) ? (string) $rawLine['id'] : null;
            if ($lineId !== null) {
                if (! $existingById->has($lineId) || in_array($lineId, $usedIds, true)) {
                    throw new InvalidArgumentException('A purchase order line does not belong to this document.');
                }
                $usedIds[] = $lineId;
            }

            $product = Product::query()
                ->with(['category', 'unitOfMeasure'])
                ->findOrFail((string) $rawLine['product_id']);

            if (! $product->is_active) {
                throw new InvalidProcurementStateException("Product [{$product->name}] is inactive.");
            }

            $quantity = (int) ($rawLine['quantity'] ?? 0);
            $unitCost = (string) ($rawLine['unit_cost'] ?? '');
            $taxRate = (string) ($rawLine['tax_rate'] ?? $supplier->default_vat_rate);
            $calculated = $this->calculator->line($unitCost, $quantity, $taxRate);
            $uom = $rawLine['uom'] ?? data_get($product, 'unitOfMeasure.abbreviation') ?? data_get($product, 'unitOfMeasure.name');
            $lines[] = [
                'id' => $lineId,
                'product_id' => $product->id,
                'line_number' => $index + 1,
                'description' => trim((string) ($rawLine['description'] ?? $product->name)),
                'sku' => $product->sku,
                'uom' => $uom === null || trim((string) $uom) === '' ? null : trim((string) $uom),
                'product_snapshot' => $this->productSnapshot($product),
                'quantity' => $quantity,
                ...$calculated,
            ];
        }

        if ($lines === []) {
            throw new InvalidArgumentException('A purchase order requires at least one line.');
        }

        if ($revision) {
            $this->assertLinkedLinesPreserved($existingItems ?? new Collection, $lines);
        }

        $totals = $this->calculator->totals($lines);

        return [
            'supplier_id' => $supplier->id,
            'store_id' => $store->id,
            'order_date' => $orderDate->toDateString(),
            'expected_date' => $expectedDate?->toDateString(),
            'payment_terms_days' => $paymentTerms,
            'currency' => 'NGN',
            'supplier_snapshot' => $this->supplierSnapshot($supplier),
            'store_snapshot' => $this->storeSnapshot($store),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            ...$totals,
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function documentAttributes(array $document): array
    {
        return [
            'supplier_id' => $document['supplier_id'],
            'store_id' => $document['store_id'],
            'order_date' => $document['order_date'],
            'expected_date' => $document['expected_date'],
            'payment_terms_days' => $document['payment_terms_days'],
            'currency' => $document['currency'],
            'supplier_snapshot' => $document['supplier_snapshot'],
            'store_snapshot' => $document['store_snapshot'],
            'subtotal' => $document['subtotal'],
            'tax_total' => $document['tax_total'],
            'total' => $document['total'],
            'notes' => $document['notes'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function persistItems(PurchaseOrder $order, array $lines): void
    {
        $existing = $order->items()->get()->keyBy('id');
        $keptIds = [];

        foreach ($lines as $line) {
            $attributes = collect($line)->except(['id', 'subtotal_kobo', 'tax_kobo', 'total_kobo'])->all();
            $lineId = $line['id'] ?? null;

            if ($lineId !== null && $existing->has($lineId)) {
                $existing->get($lineId)->update($attributes);
                $keptIds[] = $lineId;
            } else {
                $order->items()->create($attributes);
            }
        }

        $removed = $existing->keys()->diff($keptIds);
        if ($removed->isNotEmpty()) {
            PurchaseOrderItem::query()->whereKey($removed)->delete();
        }
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $existingItems
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertLinkedLinesPreserved(Collection $existingItems, array $lines): void
    {
        $linked = $this->receivedQuantities($existingItems, false);
        $linesById = collect($lines)->keyBy('id');

        foreach ($existingItems as $existing) {
            $linkedQuantity = (int) ($linked[$existing->id] ?? 0);
            if ($linkedQuantity === 0) {
                continue;
            }

            $line = $linesById->get($existing->id);
            if ($line === null || $line['product_id'] !== $existing->product_id || $line['uom'] !== $existing->uom || (int) $line['quantity'] < $linkedQuantity) {
                throw new InvalidProcurementStateException('A purchase order line linked to a goods received note cannot be removed, rebased, or reduced below the linked quantity.');
            }
        }
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     * @return array<string, int>
     */
    private function receivedQuantities(Collection $items, bool $confirmedOnly): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        $query = GoodsReceivedNoteItem::query()
            ->whereIn('purchase_order_item_id', $items->pluck('id'))
            ->whereHas('goodsReceivedNote', function ($query) use ($confirmedOnly, $items): void {
                $query->where('purchase_order_id', $items->first()->purchase_order_id)
                    ->whereIn('status', $confirmedOnly ? ['confirmed'] : ['draft', 'received', 'confirmed']);
            });

        $quantityExpression = $confirmedOnly ? 'SUM(accepted_quantity)' : 'SUM(accepted_quantity + rejected_quantity)';

        return $query->selectRaw("purchase_order_item_id, {$quantityExpression} as received_quantity")
            ->groupBy('purchase_order_item_id')
            ->pluck('received_quantity', 'purchase_order_item_id')
            ->map(fn ($quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function documentSnapshot(PurchaseOrder $order): array
    {
        $order->loadMissing('items');
        $lines = [];

        foreach ($order->items as $item) {
            $lines[] = [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'line_number' => $item->line_number,
                'description' => $item->description,
                'sku' => $item->sku,
                'uom' => $item->uom,
                'product_snapshot' => $item->product_snapshot,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'tax_rate' => $item->tax_rate,
                'line_subtotal' => $item->line_subtotal,
                'line_tax' => $item->line_tax,
                'line_total' => $item->line_total,
            ];
        }

        return [
            'supplier_id' => $order->supplier_id,
            'store_id' => $order->store_id,
            'order_date' => $order->order_date->toDateString(),
            'expected_date' => $order->expected_date?->toDateString(),
            'payment_terms_days' => $order->payment_terms_days,
            'currency' => $order->currency,
            'supplier_snapshot' => $order->supplier_snapshot,
            'store_snapshot' => $order->store_snapshot,
            'subtotal' => $order->subtotal,
            'tax_total' => $order->tax_total,
            'total' => $order->total,
            'notes' => $order->notes,
            'status' => $order->status,
            'revision_number' => $order->revision_number,
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function snapshotDocument(array $document): array
    {
        return [
            'supplier_id' => $document['supplier_id'],
            'store_id' => $document['store_id'],
            'order_date' => $document['order_date'],
            'expected_date' => $document['expected_date'],
            'payment_terms_days' => $document['payment_terms_days'],
            'currency' => $document['currency'],
            'supplier_snapshot' => $document['supplier_snapshot'],
            'store_snapshot' => $document['store_snapshot'],
            'subtotal' => $document['subtotal'],
            'tax_total' => $document['tax_total'],
            'total' => $document['total'],
            'notes' => $document['notes'],
            'lines' => $document['lines'],
        ];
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
            'contact_person' => $supplier->contact_person,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'address' => $supplier->address,
            'tax_id' => $supplier->tax_id,
            'status' => $supplier->status,
            'payment_terms_days' => $supplier->payment_terms_days,
            'credit_limit' => $supplier->credit_limit,
            'default_vat_rate' => $supplier->default_vat_rate,
            'default_wht_rate' => $supplier->default_wht_rate,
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
            'is_active' => $store->is_active,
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
            'type' => $product->type,
            'sku' => $product->sku,
            'category_id' => $product->category_id,
            'category_name' => $product->category?->name,
            'unit_of_measure_id' => $product->unit_of_measure_id,
            'unit_of_measure' => $product->unitOfMeasure?->name,
            'is_active' => $product->is_active,
            'is_inventory_tracked' => $product->is_inventory_tracked,
        ];
    }

    private function activeSupplier(string $supplierId, bool $lock = false): Supplier
    {
        $query = Supplier::query()->whereKey($supplierId);
        if ($lock) {
            $query->lockForUpdate();
        }

        $supplier = $query->firstOrFail();
        if (! $supplier->isActive()) {
            throw new InvalidProcurementStateException('Only an active supplier can be used for purchase orders.');
        }

        return $supplier;
    }

    private function activeStore(string $storeId): Store
    {
        $store = Store::query()->whereKey($storeId)->firstOrFail();
        if (! $store->is_active) {
            throw new InvalidProcurementStateException('Only an active store can receive a purchase order.');
        }

        return $store;
    }

    private function lockedOrder(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function pendingRevision(PurchaseOrder $order): PurchaseOrderRevision
    {
        if ($order->pending_revision_id === null) {
            throw new InvalidProcurementStateException('This purchase order has no pending revision.');
        }

        $revision = PurchaseOrderRevision::query()
            ->whereKey($order->pending_revision_id)
            ->where('purchase_order_id', $order->id)
            ->firstOrFail();

        if ($revision->status !== PurchaseOrderRevisionStatus::Pending->value) {
            throw new InvalidProcurementStateException('This purchase order revision has already been decided.');
        }

        return $revision;
    }

    private function assertCreditLimit(Supplier $supplier, int $proposedKobo, PurchaseOrder $exclude): void
    {
        $exposure = $this->creditExposure($supplier, $proposedKobo, $exclude);
        if ($exposure['limit_kobo'] !== null && $exposure['exposure_kobo'] > $exposure['limit_kobo']) {
            throw new InvalidProcurementStateException('Approval would exceed the supplier credit limit, including payables and other approved purchase orders.');
        }
    }

    private function percentage(int $received, int $ordered): int
    {
        if ($ordered <= 0) {
            return 0;
        }

        return min(100, intdiv($received * 100, $ordered));
    }

    private function nextNumber(): string
    {
        return 'PO-'.now()->format('Y').'-'.strtoupper((string) Str::ulid());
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
            throw new InvalidProcurementStateException('Only an administrator can manage purchase orders.');
        }
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function audit(PurchaseOrder $order, string $action, ?User $actor, ?array $newValues = null, ?array $oldValues = null): void
    {
        ActivityLog::create([
            'actor_id' => $actor?->id,
            'actor_type' => $actor === null ? 'system' : 'admin',
            'action' => $action,
            'subject_type' => PurchaseOrder::class,
            'subject_id' => $order->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'occurred_at' => now(),
        ]);
    }
}
