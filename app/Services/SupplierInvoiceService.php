<?php

namespace App\Services;

use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Models\InvoiceGrnAllocation;
use App\Models\InvoiceItem;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierInvoiceService
{
    public const MATCHED_STATUSES = ['pending_match', 'approved', 'posted', 'partially_paid', 'paid', 'disputed'];

    public function __construct(
        private readonly AccountingService $accounting,
        private readonly SupplierPayableService $payables,
        private readonly SupplierInvoiceCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Invoice
    {
        $this->assertAdmin($actor);
        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->requestHash($data);

        return DB::transaction(function () use ($data, $actor, $idempotencyKey, $requestHash): Invoice {
            $existing = Invoice::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing, $requestHash);

                return $existing;
            }

            $supplier = $this->activeSupplier((string) $data['supplier_id'], true);
            $document = $this->normalizeDocument($data, $supplier);

            if ($document['total_kobo'] <= 0) {
                throw new InvalidProcurementStateException('A supplier bill amount must be greater than zero.');
            }

            $invoice = Invoice::create([
                ...$this->documentAttributes($document),
                'reference' => trim((string) ($data['reference'] ?? '')) ?: 'BILL-'.strtoupper(Str::random(8)),
                'supplier_invoice_number_normalized' => $this->normalizeSupplierNumber((string) $document['supplier_invoice_number']),
                'supplier_snapshot' => $this->supplierSnapshot($supplier),
                'currency' => 'NGN',
                'status' => 'draft',
                'matched_grn_amount' => '0.0000',
                'variance_amount' => '0.0000',
                'prepared_by' => $actor->id,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
            ]);

            $this->persistItems($invoice, $document['lines']);
            $this->audit($invoice, 'supplier_invoice.created', $actor, $this->snapshot($invoice));

            return $invoice->fresh(['items.grnAllocations']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Invoice $invoice, array $data, User $actor): Invoice
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($invoice, $data, $actor): Invoice {
            $this->activeSupplier((string) $invoice->supplier_id, true);
            $locked = $this->lockedInvoice($invoice);

            if ($locked->status !== 'draft') {
                throw new InvalidProcurementStateException('Only a draft supplier bill can be edited.');
            }

            $supplier = $this->activeSupplier((string) ($data['supplier_id'] ?? $locked->supplier_id), true);
            $before = $this->snapshot($locked);
            $document = $this->normalizeDocument($data, $supplier, $locked);

            if ($document['total_kobo'] <= 0) {
                throw new InvalidProcurementStateException('A supplier bill amount must be greater than zero.');
            }

            $locked->update([
                ...$this->documentAttributes($document),
                'reference' => trim((string) ($data['reference'] ?? '')) ?: $locked->reference,
                'supplier_invoice_number_normalized' => $this->normalizeSupplierNumber((string) $document['supplier_invoice_number']),
                'supplier_snapshot' => $this->supplierSnapshot($supplier),
                'matched_grn_amount' => '0.0000',
                'variance_amount' => '0.0000',
                'variance_status' => null,
            ]);
            $this->persistItems($locked, $document['lines']);
            $this->audit($locked, 'supplier_invoice.updated', $actor, $this->snapshot($locked), $before);

            return $locked->fresh(['items.grnAllocations']);
        });
    }

    public function submit(Invoice $invoice, User $actor): Invoice
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($invoice, $actor): Invoice {
            $this->activeSupplier((string) $invoice->supplier_id, true);
            $locked = $this->lockedInvoice($invoice);

            if (! in_array($locked->status, ['draft', 'disputed'], true)) {
                throw new InvalidProcurementStateException('Only a draft or disputed supplier bill can be submitted for matching.');
            }

            $locked->load(['items' => fn ($query) => $query->orderBy('line_number'), 'items.grnAllocations']);

            if ($locked->items->isEmpty()) {
                throw new InvalidProcurementStateException('A supplier bill requires at least one line.');
            }

            if ($locked->bill_type === 'stock') {
                $this->matchStockInvoice($locked);
            } else {
                $locked->update([
                    'matched_grn_amount' => '0.0000',
                    'variance_amount' => '0.0000',
                    'variance_status' => 'not_required',
                ]);
            }

            $locked->update([
                'status' => 'pending_match',
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
                'approved_by' => null,
                'approved_at' => null,
                'variance_override_by' => null,
                'variance_override_reason' => null,
                'disputed_by' => null,
                'disputed_at' => null,
                'dispute_reason' => null,
            ]);
            $this->audit($locked, 'supplier_invoice.submitted', $actor, [
                'status' => $locked->status,
                'total' => $locked->amount,
                'matched_grn_amount' => $locked->matched_grn_amount,
                'variance_amount' => $locked->variance_amount,
                'variance_status' => $locked->variance_status,
            ]);

            return $locked->fresh(['items.grnAllocations']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function approve(Invoice $invoice, User $actor, array $data = []): Invoice
    {
        $this->assertAdmin($actor);

        if (! $actor->can('accounting.bills.approve')) {
            throw new InvalidProcurementStateException('Only an authorised bill approver can approve this invoice.');
        }

        return DB::transaction(function () use ($invoice, $actor, $data): Invoice {
            $this->activeSupplier((string) $invoice->supplier_id, true);
            $locked = $this->lockedInvoice($invoice);

            if ($locked->status !== 'pending_match') {
                throw new InvalidProcurementStateException('Only a supplier bill awaiting approval can be approved.');
            }

            if ($locked->prepared_by === $actor->id || $locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('Supplier bills must be approved by a different administrator.');
            }

            if ($locked->bill_type === 'stock') {
                $grnIds = $locked->grnAllocations()->distinct()->pluck('invoice_grn_allocations.goods_received_note_id');

                if (GoodsReceivedNote::query()->whereIn('id', $grnIds)->where('confirmed_by_id', $actor->id)->exists()) {
                    throw new InvalidProcurementStateException('A goods receipt confirmer cannot approve its matched supplier invoice.');
                }
            }

            $overrideReason = trim((string) ($data['variance_override_reason'] ?? '')) ?: null;
            $overrideBy = null;

            if ($locked->variance_status === 'variance') {
                if ($locked->variance_override_by === null && $overrideReason === null) {
                    throw new InvalidProcurementStateException('An authorised variance override and reason are required before approval.');
                }

                $overrideBy = $locked->variance_override_by ?? $actor->id;
                $overrideReason = $locked->variance_override_reason ?? $overrideReason;
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'variance_override_by' => $overrideBy,
                'variance_override_reason' => $overrideReason,
                'variance_status' => $overrideBy === null ? $locked->variance_status : 'overridden',
            ]);
            $this->audit($locked, 'supplier_invoice.approved', $actor, [
                'status' => $locked->status,
                'variance_status' => $locked->variance_status,
                'variance_override_reason' => $overrideReason,
            ]);

            return $locked->fresh();
        });
    }

    public function post(Invoice $invoice, User $actor): Invoice
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($invoice, $actor): Invoice {
            $this->activeSupplier((string) $invoice->supplier_id, true);
            $locked = $this->lockedInvoice($invoice);

            if (in_array($locked->status, ['posted', 'partially_paid', 'paid'], true)) {
                return $locked;
            }

            if ($locked->status !== 'approved') {
                throw new InvalidProcurementStateException('Only an approved supplier bill can be posted.');
            }

            if ($locked->approved_by === null || $locked->approved_at === null) {
                throw new InvalidProcurementStateException('The supplier bill approval is incomplete.');
            }

            $locked->update(['posted_by' => $actor->id, 'posted_at' => now(), 'status' => 'posted']);
            $journal = null;
            $payable = null;

            if ($locked->bill_type === 'direct') {
                $this->accounting->recordBillReceived($locked);
                $payable = $this->payables->recordInvoice($locked);
                $journal = JournalEntry::query()->where('idempotency_key', 'supplier.bill.posted:'.$locked->id)->first()
                    ?? JournalEntry::query()->where('idempotency_key', 'bill.received:'.$locked->id)->first();
            } else {
                $locked->load('grnAllocations');
                $journal = $this->accounting->recordInvoiceVariance($locked);
                $this->payables->applyInvoiceAllocations($locked, $this->payableShares($locked), $journal);
            }

            $status = $payable !== null && $payable->settledKobo() >= $locked->totalKobo() ? 'paid' : $locked->status;
            $locked->update([
                'status' => $status,
                'journal_entry_id' => $journal?->id,
            ]);
            $this->audit($locked, 'supplier_invoice.posted', $actor, [
                'status' => $locked->status,
                'journal_entry_id' => $journal?->id,
                'supplier_payable_id' => $payable?->id,
            ]);

            return $locked->fresh();
        });
    }

    public function dispute(Invoice $invoice, User $actor, string $reason): Invoice
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'dispute');

        return DB::transaction(function () use ($invoice, $actor, $reason): Invoice {
            $locked = $this->lockedInvoice($invoice);

            if (! in_array($locked->status, ['pending_match', 'approved'], true)) {
                throw new InvalidProcurementStateException('Only an unposted supplier bill can be disputed.');
            }

            $locked->update([
                'status' => 'disputed',
                'disputed_by' => $actor->id,
                'disputed_at' => now(),
                'dispute_reason' => $reason,
                'approved_by' => null,
                'approved_at' => null,
                'variance_override_by' => null,
                'variance_override_reason' => null,
            ]);
            $this->audit($locked, 'supplier_invoice.disputed', $actor, ['reason' => $reason]);

            return $locked->fresh();
        });
    }

    public function cancel(Invoice $invoice, User $actor, string $reason): Invoice
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'cancellation');

        return DB::transaction(function () use ($invoice, $actor, $reason): Invoice {
            $locked = $this->lockedInvoice($invoice);

            if (! in_array($locked->status, ['draft', 'pending_match', 'approved', 'disputed'], true)) {
                throw new InvalidProcurementStateException('Only an unposted supplier bill can be cancelled.');
            }

            if ($locked->payableAllocations()->exists()) {
                throw new InvalidProcurementStateException('A supplier bill with payable allocations cannot be cancelled.');
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->audit($locked, 'supplier_invoice.cancelled', $actor, ['reason' => $reason]);

            return $locked->fresh();
        });
    }

    public function changeDueDate(Invoice $invoice, string $dueDate, User $actor, string $reason): Invoice
    {
        $this->assertAdmin($actor);
        $reason = $this->reason($reason, 'due date change');
        $dueDate = Carbon::parse($dueDate)->startOfDay();

        return DB::transaction(function () use ($invoice, $actor, $reason, $dueDate): Invoice {
            $locked = $this->lockedInvoice($invoice);

            if (! in_array($locked->status, ['draft', 'pending_match', 'approved', 'disputed'], true)) {
                throw new InvalidProcurementStateException('A posted or settled supplier bill due date cannot be changed.');
            }

            if ($locked->payableAllocations()->exists()) {
                throw new InvalidProcurementStateException('A supplier bill with payable allocations cannot have its due date changed.');
            }

            if ($dueDate->lt($locked->issue_date)) {
                throw new InvalidProcurementStateException('The supplier bill due date cannot precede its issue date.');
            }

            $before = $locked->due_date->toDateString();
            $locked->update(['due_date' => $dueDate->toDateString()]);
            $this->audit($locked, 'supplier_invoice.due_date_changed', $actor, [
                'due_date' => $locked->due_date->toDateString(),
                'reason' => $reason,
            ], ['due_date' => $before]);

            return $locked->fresh();
        });
    }

    public function attach(Invoice $invoice, UploadedFile $file, User $actor): InvoiceAttachment
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($invoice, $file, $actor): InvoiceAttachment {
            $locked = $this->lockedInvoice($invoice);

            if (in_array($locked->status, ['cancelled', 'paid'], true)) {
                throw new InvalidProcurementStateException('Attachments cannot be added to a cancelled or paid supplier bill.');
            }

            $extension = strtolower($file->extension() ?: 'bin');
            $path = $file->storeAs('supplier-invoices/'.$locked->id, (string) Str::ulid().'.'.$extension, [
                'disk' => 'local',
                'visibility' => 'private',
            ]);

            if ($path === false) {
                throw new InvalidProcurementStateException('The supplier bill attachment could not be stored.');
            }

            $attachment = InvoiceAttachment::create([
                'invoice_id' => $locked->id,
                'uploaded_by' => $actor->id,
                'disk' => 'local',
                'path' => $path,
                'original_name' => basename($file->getClientOriginalName()),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize() ?: 0,
                'sha256' => hash_file('sha256', $file->getRealPath()) ?: '',
            ]);
            $this->audit($locked, 'supplier_invoice.attachment_added', $actor, [
                'attachment_id' => $attachment->id,
                'original_name' => $attachment->original_name,
            ]);

            return $attachment;
        });
    }

    private function matchStockInvoice(Invoice $invoice): void
    {
        $entries = [];

        foreach ($invoice->items as $item) {
            $requestedKobo = 0;

            foreach ($item->grnAllocations as $allocation) {
                $quantity = (int) $allocation->allocated_quantity;

                if ($quantity <= 0) {
                    throw new InvalidProcurementStateException('Every stock invoice allocation requires a positive quantity.');
                }

                $requestedKobo += $quantity;
                $entries[] = [
                    'invoice_item' => $item,
                    'goods_received_note_id' => $allocation->goods_received_note_id,
                    'goods_received_note_item_id' => $allocation->goods_received_note_item_id,
                    'quantity' => $quantity,
                ];
            }

            if ($requestedKobo !== (int) $item->quantity) {
                throw new InvalidProcurementStateException('Each stock invoice line quantity must equal its GRN allocations.');
            }
        }

        if ($entries === []) {
            throw new InvalidProcurementStateException('A stock supplier invoice requires confirmed GRN allocations.');
        }

        $grnIds = collect($entries)->pluck('goods_received_note_id')->unique()->values()->all();
        $grnItemIds = array_values(array_unique(array_map(
            static fn (array $entry): string => (string) $entry['goods_received_note_item_id'],
            $entries,
        )));
        $grns = GoodsReceivedNote::query()->whereIn('id', $grnIds)->with('purchaseOrder')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $grnItems = GoodsReceivedNoteItem::query()->whereIn('id', $grnItemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $requestedByGrnItem = [];

        foreach ($entries as &$entry) {
            $grn = $grns->get($entry['goods_received_note_id']);
            $grnItem = $grnItems->get($entry['goods_received_note_item_id']);
            $item = $entry['invoice_item'];

            if ($grn === null || $grnItem === null) {
                throw new InvalidProcurementStateException('A selected goods receipt line is unavailable.');
            }

            if ($grnItem->goods_received_note_id !== $grn->id || $grn->status !== 'confirmed' || $grn->purchase_order_id === null || $grnItem->purchase_order_item_id === null) {
                throw new InvalidProcurementStateException('Stock invoices can only match confirmed PO-linked goods receipt lines.');
            }

            if ($grn->supplier_id !== $invoice->supplier_id || $grn->purchaseOrder?->supplier_id !== $invoice->supplier_id) {
                throw new InvalidProcurementStateException('The selected goods receipt belongs to a different supplier or purchase order.');
            }

            if ($grnItem->product_id !== $item->product_id) {
                throw new InvalidProcurementStateException('The selected goods receipt product does not match the invoice line.');
            }

            if ((int) $grnItem->accepted_quantity <= 0) {
                throw new InvalidProcurementStateException('Only accepted goods receipt quantities can be invoiced.');
            }

            $entry['grn'] = $grn;
            $entry['grn_item'] = $grnItem;
            $requestedByGrnItem[$grnItem->id] = ($requestedByGrnItem[$grnItem->id] ?? 0) + $entry['quantity'];
        }
        unset($entry);

        $previous = $this->previousAllocations($grnItemIds, $invoice->id);

        foreach ($requestedByGrnItem as $grnItemId => $quantity) {
            $grnItem = $grnItems->get($grnItemId);
            $priorQuantity = $previous[$grnItemId]['allocated_quantity'] ?? 0;

            if ($grnItem === null || $priorQuantity + $quantity > (int) $grnItem->accepted_quantity) {
                throw new InvalidProcurementStateException('Cumulative billed quantity cannot exceed the accepted GRN quantity.');
            }
        }

        usort($entries, fn (array $left, array $right): int => [
            $left['invoice_item']->line_number,
            $left['goods_received_note_item_id'],
        ] <=> [
            $right['invoice_item']->line_number,
            $right['goods_received_note_item_id'],
        ]);

        InvoiceGrnAllocation::query()->whereIn('invoice_item_id', $invoice->items->pluck('id'))->delete();
        $running = [];
        $matchedKobo = 0;
        $requiresOverride = false;
        $lineMatches = [];

        foreach ($entries as $entry) {
            /** @var InvoiceItem $item */
            $item = $entry['invoice_item'];
            /** @var GoodsReceivedNoteItem $grnItem */
            $grnItem = $entry['grn_item'];
            $grnItemId = $grnItem->id;
            $prior = $previous[$grnItemId] ?? [
                'allocated_quantity' => 0,
                'allocated_subtotal' => 0,
                'allocated_tax' => 0,
                'allocated_nonrecoverable_tax' => 0,
                'allocated_freight' => 0,
            ];
            $current = $running[$grnItemId] ?? [
                'allocated_quantity' => 0,
                'allocated_subtotal' => 0,
                'allocated_tax' => 0,
                'allocated_nonrecoverable_tax' => 0,
                'allocated_freight' => 0,
            ];
            $cumulativeQuantity = $prior['allocated_quantity'] + $current['allocated_quantity'] + $entry['quantity'];
            $acceptedQuantity = (int) $grnItem->accepted_quantity;
            $subtotalKobo = $this->incrementalAllocation($grnItem, 'line_subtotal', 'allocated_subtotal', $cumulativeQuantity, $acceptedQuantity, $prior, $current);
            $taxKobo = $this->incrementalAllocation($grnItem, 'tax_amount', 'allocated_tax', $cumulativeQuantity, $acceptedQuantity, $prior, $current);
            $nonrecoverableTaxKobo = $this->incrementalAllocation($grnItem, 'nonrecoverable_tax_amount', 'allocated_nonrecoverable_tax', $cumulativeQuantity, $acceptedQuantity, $prior, $current);
            $freightKobo = $this->incrementalAllocation($grnItem, 'freight_amount', 'allocated_freight', $cumulativeQuantity, $acceptedQuantity, $prior, $current);

            $running[$grnItemId] = [
                'allocated_quantity' => $current['allocated_quantity'] + $entry['quantity'],
                'allocated_subtotal' => $current['allocated_subtotal'] + $subtotalKobo,
                'allocated_tax' => $current['allocated_tax'] + $taxKobo,
                'allocated_nonrecoverable_tax' => $current['allocated_nonrecoverable_tax'] + $nonrecoverableTaxKobo,
                'allocated_freight' => $current['allocated_freight'] + $freightKobo,
            ];

            $allocation = InvoiceGrnAllocation::create([
                'invoice_item_id' => $item->id,
                'goods_received_note_item_id' => $grnItem->id,
                'goods_received_note_id' => $grnItem->goods_received_note_id,
                'purchase_order_id' => $entry['grn']->purchase_order_id,
                'purchase_order_item_id' => $grnItem->purchase_order_item_id,
                'allocated_quantity' => $entry['quantity'],
                'unit_cost' => $grnItem->unit_cost,
                'tax_rate' => $grnItem->tax_rate,
                'allocated_subtotal' => $this->fromKobo($subtotalKobo),
                'allocated_tax' => $this->fromKobo($taxKobo),
                'allocated_nonrecoverable_tax' => $this->fromKobo($nonrecoverableTaxKobo),
                'allocated_freight' => $this->fromKobo($freightKobo),
                'matched_amount' => $this->fromKobo($subtotalKobo + $taxKobo + $nonrecoverableTaxKobo + $freightKobo),
            ]);
            $matchedLineKobo = $subtotalKobo + $taxKobo + $nonrecoverableTaxKobo + $freightKobo;
            $matchedKobo += $matchedLineKobo;

            if (! isset($lineMatches[$item->id])) {
                $lineMatches[$item->id] = [
                    'matched_kobo' => 0,
                    'freight_kobo' => 0,
                    'price_matches' => true,
                    'tax_matches' => true,
                    'recoverability_matches' => true,
                    'grns' => [],
                ];
            }

            $lineMatches[$item->id]['matched_kobo'] += $matchedLineKobo;
            $lineMatches[$item->id]['freight_kobo'] += $freightKobo;
            $lineMatches[$item->id]['price_matches'] = $lineMatches[$item->id]['price_matches']
                && $this->calculator->withinUnitCostTolerance((string) $item->unit_cost, (string) $grnItem->unit_cost, (string) config('procurement.invoice_match_tolerance_percent'));
            $lineMatches[$item->id]['tax_matches'] = $lineMatches[$item->id]['tax_matches']
                && $this->normalizeRate((string) $item->tax_rate) === $this->normalizeRate((string) $grnItem->tax_rate);
            $lineMatches[$item->id]['recoverability_matches'] = $lineMatches[$item->id]['recoverability_matches']
                && (bool) $item->tax_recoverable === (bool) $grnItem->tax_recoverable;
            $lineMatches[$item->id]['grns'][] = [
                'grn_id' => $entry['grn']->id,
                'grn_number' => $entry['grn']->grn_number,
                'grn_item_id' => $grnItem->id,
                'purchase_order_id' => $entry['grn']->purchase_order_id,
                'quantity' => $entry['quantity'],
                'unit_cost' => $grnItem->unit_cost,
                'tax_rate' => $grnItem->tax_rate,
                'matched_amount' => $allocation->matched_amount,
            ];
        }

        foreach ($invoice->items as $item) {
            $match = $lineMatches[$item->id];
            $varianceKobo = $item->totalKobo() - $match['matched_kobo'];
            $lineRequiresOverride = ! $match['price_matches']
                || ! $match['tax_matches']
                || ! $match['recoverability_matches']
                || $match['freight_kobo'] !== $item->freightKobo();
            $requiresOverride = $requiresOverride || $lineRequiresOverride;
            $item->update([
                'match_status' => $lineRequiresOverride ? 'variance' : 'matched',
                'variance_amount' => $this->signedDecimal($varianceKobo),
                'variance_details' => [
                    ...$match,
                    'invoice_total_kobo' => $item->totalKobo(),
                    'variance_kobo' => $varianceKobo,
                    'requires_override' => $lineRequiresOverride,
                ],
            ]);
        }

        $invoice->update([
            'matched_grn_amount' => $this->fromKobo($matchedKobo),
            'variance_amount' => $this->signedDecimal($invoice->totalKobo() - $matchedKobo),
            'variance_status' => $requiresOverride ? 'variance' : 'within_tolerance',
        ]);
    }

    /**
     * @param  list<string>  $grnItemIds
     * @return array<string, array{allocated_quantity: int, allocated_subtotal: int, allocated_tax: int, allocated_nonrecoverable_tax: int, allocated_freight: int}>
     */
    private function previousAllocations(array $grnItemIds, string $invoiceId): array
    {
        $rows = InvoiceGrnAllocation::query()
            ->whereIn('goods_received_note_item_id', $grnItemIds)
            ->whereHas('invoiceItem', fn ($query) => $query->where('invoice_id', '!=', $invoiceId))
            ->whereHas('invoiceItem.invoice', fn ($query) => $query->whereIn('status', self::MATCHED_STATUSES))
            ->get([
                'goods_received_note_item_id',
                'allocated_quantity',
                'allocated_subtotal',
                'allocated_tax',
                'allocated_nonrecoverable_tax',
                'allocated_freight',
            ]);
        $previous = [];

        foreach ($rows as $row) {
            $id = $row->goods_received_note_item_id;
            $previous[$id] ??= [
                'allocated_quantity' => 0,
                'allocated_subtotal' => 0,
                'allocated_tax' => 0,
                'allocated_nonrecoverable_tax' => 0,
                'allocated_freight' => 0,
            ];
            $previous[$id]['allocated_quantity'] += (int) $row->allocated_quantity;
            $previous[$id]['allocated_subtotal'] += JournalLine::toKobo((string) $row->allocated_subtotal);
            $previous[$id]['allocated_tax'] += JournalLine::toKobo((string) $row->allocated_tax);
            $previous[$id]['allocated_nonrecoverable_tax'] += JournalLine::toKobo((string) $row->allocated_nonrecoverable_tax);
            $previous[$id]['allocated_freight'] += JournalLine::toKobo((string) $row->allocated_freight);
        }

        return $previous;
    }

    /**
     * @param  array<string, int>  $prior
     * @param  array<string, int>  $current
     */
    private function incrementalAllocation(GoodsReceivedNoteItem $grnItem, string $sourceField, string $targetField, int $cumulativeQuantity, int $acceptedQuantity, array $prior, array $current): int
    {
        $target = $this->calculator->prorate(JournalLine::toKobo((string) $grnItem->{$sourceField}), $cumulativeQuantity, $acceptedQuantity);
        $increment = $target - ($prior[$targetField] ?? 0) - ($current[$targetField] ?? 0);

        if ($increment < 0) {
            throw new InvalidProcurementStateException('The GRN invoice apportionment produced a negative adjustment.');
        }

        return $increment;
    }

    /**
     * @return list<array{supplier_payable_id: string, matched_kobo: int, allocated_kobo: int}>
     */
    private function payableShares(Invoice $invoice): array
    {
        $payables = SupplierPayable::query()
            ->where('source_type', (new GoodsReceivedNote)->getMorphClass())
            ->whereIn('source_id', $invoice->grnAllocations->pluck('goods_received_note_id')->unique())
            ->get()
            ->keyBy('source_id');
        $shares = [];

        foreach ($invoice->items as $item) {
            $allocations = $invoice->grnAllocations->where('invoice_item_id', $item->id)->values();
            $weights = array_values($allocations->map(fn (InvoiceGrnAllocation $allocation): int => $allocation->matchedKobo() ?: $allocation->allocated_quantity)->all());
            $invoiceShares = $this->calculator->allocate($item->totalKobo(), $weights);

            foreach ($allocations as $index => $allocation) {
                $payable = $payables->get($allocation->goods_received_note_id);

                if ($payable === null || $payable->supplier_id !== $invoice->supplier_id) {
                    throw new InvalidProcurementStateException('A matched goods receipt payable is missing.');
                }

                $shares[$payable->id] ??= ['supplier_payable_id' => $payable->id, 'matched_kobo' => 0, 'allocated_kobo' => 0];
                $shares[$payable->id]['matched_kobo'] += $allocation->matchedKobo();
                $shares[$payable->id]['allocated_kobo'] += $invoiceShares[$index];
            }
        }

        ksort($shares);

        return array_values($shares);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeDocument(array $data, Supplier $supplier, ?Invoice $existing = null): array
    {
        $existingBillType = $existing?->bill_type;
        $existingPurpose = $existing?->purpose;
        $existingSupplierInvoiceNumber = $existing?->supplier_invoice_number;
        $existingPaymentTermsDays = $existing?->payment_terms_days;
        $existingIssueDate = $existing?->issue_date;
        $existingNotes = $existing?->notes;
        $billType = (string) ($data['bill_type'] ?? $existingBillType ?? 'direct');

        if (! in_array($billType, ['direct', 'stock'], true)) {
            throw new InvalidProcurementStateException('The supplier bill type is invalid.');
        }

        if ($billType === 'direct' && ! config('procurement.allow_direct_expense_bills')) {
            throw new InvalidProcurementStateException('Direct expense bills are disabled.');
        }

        $purpose = $billType === 'stock' ? 'inventory' : (string) ($data['purpose'] ?? $existingPurpose ?? '');

        if ($billType === 'direct' && ! array_key_exists($purpose, (array) config('procurement.invoice_purposes'))) {
            throw new InvalidProcurementStateException('A direct supplier bill requires a mapped expense purpose.');
        }

        $supplierInvoiceNumber = trim((string) ($data['supplier_invoice_number'] ?? $existingSupplierInvoiceNumber ?? ''));

        if ($supplierInvoiceNumber === '') {
            throw new InvalidProcurementStateException('The supplier invoice number is required.');
        }

        $paymentTermsDays = (int) ($data['payment_terms_days'] ?? $existingPaymentTermsDays ?? $supplier->payment_terms_days);

        if ($paymentTermsDays < 0 || $paymentTermsDays > 3650) {
            throw new InvalidProcurementStateException('The supplier payment terms are invalid.');
        }

        $issueDate = Carbon::parse((string) ($data['issue_date'] ?? $existingIssueDate ?? now()))->startOfDay();
        $rawLines = $data['items'] ?? [];

        if (! is_array($rawLines) || $rawLines === []) {
            throw new InvalidProcurementStateException('A supplier bill requires at least one line.');
        }

        $productIds = collect($rawLines)->pluck('product_id')->filter()->map(static fn (mixed $id): string => (string) $id)->unique()->values();
        $products = Product::query()->whereIn('id', $productIds)->with('unitOfMeasure')->get()->keyBy('id');
        $lines = [];

        foreach ($rawLines as $index => $rawLine) {
            $productId = isset($rawLine['product_id']) && $rawLine['product_id'] !== '' ? (string) $rawLine['product_id'] : null;
            $product = $productId === null ? null : $products->get($productId);

            if ($productId !== null && $product === null) {
                throw new InvalidProcurementStateException('A selected invoice product is unavailable.');
            }

            if ($billType === 'stock' && $product === null) {
                throw new InvalidProcurementStateException('Every stock invoice line requires a product.');
            }

            $quantity = (int) ($rawLine['quantity'] ?? 0);

            if ($quantity <= 0) {
                throw new InvalidProcurementStateException('Every supplier invoice line requires a positive quantity.');
            }

            $taxRate = (string) ($rawLine['tax_rate'] ?? $supplier->default_vat_rate);
            $calculated = $this->calculator->line(
                (string) ($rawLine['unit_cost'] ?? '0'),
                $quantity,
                $taxRate,
                (bool) ($rawLine['tax_recoverable'] ?? true),
                (string) ($rawLine['additional_nonrecoverable_tax'] ?? '0'),
                (string) ($rawLine['freight'] ?? '0'),
            );
            $allocations = [];

            if ($billType === 'stock') {
                $allocations = $rawLine['allocations'] ?? [];

                if (! is_array($allocations) || $allocations === []) {
                    throw new InvalidProcurementStateException('Every stock invoice line requires GRN allocations.');
                }
            }

            $lines[] = [
                'product_id' => $product?->id,
                'line_number' => $index + 1,
                'description' => trim((string) ($rawLine['description'] ?? data_get($product, 'name') ?? '')) ?: 'Supplier invoice line',
                'sku' => $rawLine['sku'] ?? $product?->sku,
                'uom' => $rawLine['uom'] ?? data_get($product, 'unitOfMeasure.abbreviation') ?? data_get($product, 'unitOfMeasure.name'),
                'product_snapshot' => $product === null ? null : $this->productSnapshot($product),
                'quantity' => $quantity,
                'unit_cost' => $calculated['unit_cost'],
                'tax_rate' => $calculated['tax_rate'],
                'tax_recoverable' => (bool) ($rawLine['tax_recoverable'] ?? true),
                'line_subtotal' => $calculated['line_subtotal'],
                'tax_amount' => $calculated['tax_amount'],
                'nonrecoverable_tax_amount' => $calculated['nonrecoverable_tax_amount'],
                'freight_amount' => $calculated['freight_amount'],
                'landed_cost' => $calculated['landed_cost'],
                'total_amount' => $calculated['total_amount'],
                'allocations' => $allocations,
            ];
        }

        $totals = $this->calculator->totals($lines);

        return [
            'supplier_id' => $supplier->id,
            'supplier_invoice_number' => $supplierInvoiceNumber,
            'bill_type' => $billType,
            'issue_date' => $issueDate->toDateString(),
            'due_date' => $issueDate->copy()->addDays($paymentTermsDays)->toDateString(),
            'payment_terms_days' => $paymentTermsDays,
            'purpose' => $purpose,
            'notes' => trim((string) ($data['notes'] ?? $existingNotes ?? '')) ?: null,
            'amount' => $totals['total'],
            'subtotal' => $totals['subtotal'],
            'tax_total' => $totals['tax_total'],
            'nonrecoverable_tax_amount' => $totals['nonrecoverable_tax_amount'],
            'freight_amount' => $totals['freight_amount'],
            'landed_cost_total' => $totals['landed_cost_total'],
            'total_kobo' => $totals['total_kobo'],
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
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function persistItems(Invoice $invoice, array $lines): void
    {
        $invoice->items()->delete();

        foreach ($lines as $line) {
            $allocations = $line['allocations'] ?? [];
            unset($line['allocations']);
            $item = $invoice->items()->create($line);

            foreach ($allocations as $allocation) {
                $grnItemId = (string) ($allocation['goods_received_note_item_id'] ?? '');
                $grnItem = GoodsReceivedNoteItem::query()->findOrFail($grnItemId);
                InvoiceGrnAllocation::create([
                    'invoice_item_id' => $item->id,
                    'goods_received_note_item_id' => $grnItem->id,
                    'goods_received_note_id' => $grnItem->goods_received_note_id,
                    'purchase_order_id' => $grnItem->goodsReceivedNote->purchase_order_id,
                    'purchase_order_item_id' => $grnItem->purchase_order_item_id,
                    'allocated_quantity' => (int) ($allocation['allocated_quantity'] ?? $allocation['quantity'] ?? 0),
                    'unit_cost' => '0.0000',
                    'tax_rate' => '0.0000',
                    'allocated_subtotal' => '0.0000',
                    'allocated_tax' => '0.0000',
                    'allocated_nonrecoverable_tax' => '0.0000',
                    'allocated_freight' => '0.0000',
                    'matched_amount' => '0.0000',
                ]);
            }
        }
    }

    private function lockedInvoice(Invoice $invoice): Invoice
    {
        return Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    private function activeSupplier(string $supplierId, bool $lock = false): Supplier
    {
        $query = Supplier::query()->whereKey($supplierId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $supplier = $query->firstOrFail();

        if (! $supplier->isActive()) {
            throw new InvalidProcurementStateException('Inactive suppliers cannot receive new bills.');
        }

        return $supplier;
    }

    private function assertAdmin(User $actor): void
    {
        if (! $actor->isAdmin()) {
            throw new InvalidProcurementStateException('Only an administrator can manage supplier bills.');
        }
    }

    private function assertReplay(Invoice $invoice, string $requestHash): void
    {
        if ($invoice->request_hash !== null && ! hash_equals($invoice->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different supplier bill.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestHash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function normalizeSupplierNumber(string $number): string
    {
        return Str::lower(trim((string) preg_replace('/\s+/', ' ', $number)));
    }

    private function normalizeRate(string $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 4, '.', ''), '0'), '.');
    }

    private function reason(string $reason, string $action): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidProcurementStateException("A reason is required for a supplier bill {$action}.");
        }

        return $reason;
    }

    /** @return array<string, mixed> */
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

    /** @return array<string, mixed> */
    private function productSnapshot(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'uom' => data_get($product, 'unitOfMeasure.abbreviation') ?? data_get($product, 'unitOfMeasure.name'),
            'is_inventory_tracked' => $product->is_inventory_tracked,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Invoice $invoice): array
    {
        $invoice->loadMissing(['items', 'items.grnAllocations']);

        return [
            'reference' => $invoice->reference,
            'supplier_id' => $invoice->supplier_id,
            'supplier_invoice_number' => $invoice->supplier_invoice_number,
            'bill_type' => $invoice->bill_type,
            'issue_date' => $invoice->issue_date->toDateString(),
            'due_date' => $invoice->due_date->toDateString(),
            'payment_terms_days' => $invoice->payment_terms_days,
            'status' => $invoice->status,
            'total' => $invoice->amount,
            'items' => $invoice->items->map(fn (InvoiceItem $item): array => [
                'line_number' => $item->line_number,
                'product_id' => $item->product_id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'tax_rate' => $item->tax_rate,
                'tax_recoverable' => $item->tax_recoverable,
                'freight_amount' => $item->freight_amount,
                'total_amount' => $item->total_amount,
                'allocations' => $item->grnAllocations->map(fn (InvoiceGrnAllocation $allocation): array => [
                    'goods_received_note_id' => $allocation->goods_received_note_id,
                    'goods_received_note_item_id' => $allocation->goods_received_note_item_id,
                    'allocated_quantity' => $allocation->allocated_quantity,
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $oldValues
     */
    private function audit(Invoice $invoice, string $action, User $actor, array $newValues, array $oldValues = []): void
    {
        ActivityLog::create([
            'actor_id' => $actor->id,
            'actor_type' => 'admin',
            'action' => $action,
            'subject_type' => Invoice::class,
            'subject_id' => $invoice->id,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues,
            'occurred_at' => now(),
        ]);
    }

    private function fromKobo(int $kobo): string
    {
        return $this->calculator->fromKobo($kobo);
    }

    private function signedDecimal(int $kobo): string
    {
        return $this->calculator->fromKobo($kobo);
    }
}
