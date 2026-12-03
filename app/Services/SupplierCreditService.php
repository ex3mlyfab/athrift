<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierCreditItem;
use App\Models\SupplierCreditTransaction;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierCreditService
{
    private const RESERVED_STATUSES = ['pending_approval', 'approved', 'partially_applied', 'applied', 'partially_refunded', 'refunded'];

    public function __construct(
        private readonly AccountingService $accounting,
        private readonly SupplierPayableService $payables,
        private readonly InventoryService $inventory,
        private readonly LedgerService $ledger,
        private readonly AccountMappingResolver $mappings,
        private readonly SupplierAdvanceService $advances,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SupplierCredit
    {
        $this->authorize($actor, 'accounting.supplier-credits.manage');

        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->requestHash($data);

        return DB::transaction(function () use ($data, $actor, $idempotencyKey, $requestHash): SupplierCredit {
            $existing = SupplierCredit::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing->request_hash, $requestHash, 'supplier credit');

                return $existing;
            }

            $supplier = Supplier::query()->whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();

            if (! $supplier->isActive()) {
                throw new InvalidProcurementStateException('Only an active supplier can issue a new credit document.');
            }

            $source = $this->lockedSource((string) $data['type'], (string) $data['source_id']);

            if ($source->supplier_id !== $supplier->id) {
                throw new InvalidProcurementStateException('The credit source must belong to the selected supplier.');
            }

            $this->assertSourceState($source);
            $this->assertUniqueSupplierNumber($supplier, (string) $data['supplier_credit_number']);
            /** @var list<array<string, mixed>> $rawItems */
            $rawItems = (array) $data['items'];
            $items = $this->buildItems($source, (string) $data['type'], $rawItems);
            $amountKobo = array_sum(array_column($items, 'amount_kobo'));

            if ($amountKobo <= 0) {
                throw new InvalidProcurementStateException('A supplier credit must be greater than zero.');
            }

            $credit = SupplierCredit::create([
                'credit_number' => 'CRD-'.strtoupper(Str::random(10)),
                'supplier_credit_number' => $data['supplier_credit_number'],
                'supplier_id' => $supplier->id,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->id,
                'type' => $data['type'],
                'credit_date' => $data['credit_date'],
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'currency' => 'NGN',
                'reason' => $data['reason'],
                'source_snapshot' => $this->sourceSnapshot($source),
                'status' => 'draft',
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'prepared_by' => $actor->id,
            ]);

            foreach ($items as $item) {
                $credit->items()->create($item['attributes']);
            }

            $this->audit($supplier, $credit, 'supplier.credit.created', $actor, ['amount' => $credit->amount]);

            return $credit->fresh(['items']);
        });
    }

    public function submit(SupplierCredit $credit, User $actor): SupplierCredit
    {
        $this->authorize($actor, 'accounting.supplier-credits.manage');

        return DB::transaction(function () use ($credit, $actor): SupplierCredit {
            $supplier = Supplier::query()->whereKey($credit->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft') {
                throw new InvalidProcurementStateException('Only draft supplier credits can be submitted.');
            }

            $locked->update([
                'status' => 'pending_approval',
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            $this->audit($supplier, $locked, 'supplier.credit.submitted', $actor);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function approve(SupplierCredit $credit, array $data, User $actor): SupplierCredit
    {
        $this->authorize($actor, 'accounting.supplier-credits.approve');

        return DB::transaction(function () use ($credit, $data, $actor): SupplierCredit {
            $supplier = Supplier::query()->whereKey($credit->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending_approval') {
                throw new InvalidProcurementStateException('Only submitted supplier credits can be approved.');
            }

            if ($locked->prepared_by === $actor->id || $locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('A different administrator must approve the supplier credit.');
            }

            $source = $this->lockedSource($locked->type, $locked->source_id);
            $this->assertSourceIdentity($locked, $source);
            $this->assertSourceState($source);
            $locked->load('items');
            $this->revalidateItems($locked, $source);
            $overrideReason = trim((string) ($data['override_reason'] ?? ''));
            $this->assertSourceCapacity($locked, $source, $overrideReason);

            if ($locked->type === 'return') {
                $this->confirmReturnInventory($locked, $actor);
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'override_reason' => $overrideReason !== '' ? $overrideReason : null,
                'override_approved_by' => $overrideReason !== '' ? $actor->id : null,
            ]);
            $locked->unsetRelation('items')->load('items');
            $journal = $this->accounting->recordSupplierCreditApproval($locked);
            $locked->update(['journal_entry_id' => $journal->id]);
            SupplierCreditTransaction::create([
                'supplier_credit_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'approval',
                'direction' => 'debit',
                'amount' => $locked->amount,
                'balance_after' => $locked->amount,
                'journal_entry_id' => $journal->id,
                'idempotency_key' => 'supplier.credit.approval:'.$locked->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $this->audit($supplier, $locked, 'supplier.credit.approved', $actor, [
                'journal_entry_id' => $journal->id,
                'override_reason' => $overrideReason ?: null,
            ]);

            return $locked;
        });
    }

    public function cancel(SupplierCredit $credit, User $actor, string $reason): SupplierCredit
    {
        $this->authorize($actor, 'accounting.supplier-credits.manage');

        if (trim($reason) === '') {
            throw new InvalidProcurementStateException('A cancellation reason is required.');
        }

        return DB::transaction(function () use ($credit, $actor, $reason): SupplierCredit {
            $supplier = Supplier::query()->whereKey($credit->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['draft', 'pending_approval'], true)) {
                throw new InvalidProcurementStateException('Only an unapproved supplier credit can be cancelled.');
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->audit($supplier, $locked, 'supplier.credit.cancelled', $actor, ['reason' => $reason]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function reverse(SupplierCredit $credit, array $data, User $actor): SupplierCredit
    {
        $this->authorize($actor, 'accounting.supplier-credits.approve');

        if (trim((string) $data['reason']) === '') {
            throw new InvalidProcurementStateException('A reversal reason is required.');
        }

        return DB::transaction(function () use ($credit, $data, $actor): SupplierCredit {
            $supplier = Supplier::query()->whereKey($credit->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved' || $locked->applications()->exists() || $locked->availableKobo() !== $locked->amountKobo()) {
                throw new InvalidProcurementStateException('Only a fully unused approved supplier credit can be reversed.');
            }

            if ($locked->approved_by === $actor->id || $locked->prepared_by === $actor->id) {
                throw new InvalidProcurementStateException('A supplier credit cannot be reversed by its preparer or approver.');
            }

            if ($locked->journal_entry_id === null) {
                throw new InvalidProcurementStateException('The supplier credit journal is missing.');
            }

            $locked->load('items');

            if ($locked->type === 'return') {
                foreach ($locked->items as $item) {
                    $this->inventory->restoreSupplierReturn($item, $actor);
                }
            }

            $reversal = $this->ledger->reverse($locked->journalEntry, (string) $data['reason'], $actor);
            SupplierCreditTransaction::create([
                'supplier_credit_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'reversal',
                'direction' => 'credit',
                'amount' => $locked->amount,
                'balance_after' => '0.0000',
                'journal_entry_id' => $reversal->id,
                'idempotency_key' => 'supplier.credit.reversal:'.$locked->id,
                'reason' => $data['reason'],
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $locked->update([
                'status' => 'reversed',
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
                'reversal_reason' => $data['reason'],
                'reversal_journal_entry_id' => $reversal->id,
            ]);
            $this->audit($supplier, $locked, 'supplier.credit.reversed', $actor, [
                'reason' => $data['reason'],
                'journal_entry_id' => $reversal->id,
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(SupplierCredit $credit, array $data, User $actor): SupplierCreditApplication
    {
        $this->authorize($actor, 'accounting.supplier-credits.apply');

        return DB::transaction(function () use ($credit, $data, $actor): SupplierCreditApplication {
            $idempotencyKey = (string) $data['idempotency_key'];
            $requestHash = $this->requestHash($data, $credit->id);
            $existing = SupplierCreditApplication::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing->request_hash, $requestHash, 'credit application');

                return $existing;
            }

            Supplier::query()->whereKey($credit->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();
            $this->assertApplicationState($locked);
            $amountKobo = JournalLine::toKobo((string) $data['amount']);
            $availableKobo = $locked->availableKobo();

            if ($amountKobo <= 0 || $amountKobo > $availableKobo) {
                throw new InvalidProcurementStateException('The application exceeds the available supplier credit balance.');
            }

            $application = new SupplierCreditApplication([
                'application_number' => 'CRDAPP-'.strtoupper(Str::random(10)),
                'supplier_credit_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'supplier_payable_id' => $data['supplier_payable_id'],
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $application->id = (string) Str::ulid();
            $application->setRelation('credit', $locked);
            $journal = $this->accounting->recordSupplierCreditApplication($application);
            $application = SupplierCreditApplication::query()->forceCreate([
                ...$application->getAttributes(),
                'journal_entry_id' => $journal->id,
            ]);
            $application->setRelation('credit', $locked);
            $this->payables->settleFromCredit($application);
            SupplierCreditTransaction::create([
                'supplier_credit_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'application',
                'direction' => 'credit',
                'amount' => $application->amount,
                'balance_after' => Money::ofKobo($availableKobo - $amountKobo)->toDecimal(),
                'supplier_credit_application_id' => $application->id,
                'journal_entry_id' => $journal->id,
                'idempotency_key' => 'supplier.credit.application:'.$application->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $this->refreshStatus($locked);
            $this->audit($locked->supplier, $locked, 'supplier.credit.applied', $actor, [
                'application_id' => $application->id,
                'supplier_payable_id' => $application->supplier_payable_id,
                'amount' => $application->amount,
                'journal_entry_id' => $journal->id,
            ]);

            return $application;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function refund(SupplierCredit $credit, array $data, User $actor): SupplierCreditTransaction
    {
        $this->authorize($actor, 'accounting.supplier-credits.apply');

        return DB::transaction(function () use ($credit, $data, $actor): SupplierCreditTransaction {
            $idempotencyKey = (string) $data['idempotency_key'];
            $requestHash = $this->requestHash($data, $credit->id);
            $existing = SupplierCreditTransaction::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                if ($existing->type !== 'refund') {
                    throw new IdempotencyConflictException('The idempotency key was already used for a different supplier credit transaction.');
                }

                $this->assertReplay($existing->request_hash, $requestHash, 'credit refund');

                return $existing;
            }

            Supplier::query()->whereKey($credit->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();
            $this->assertApplicationState($locked);
            $this->lockCashAccount((string) $data['account_id']);
            $amountKobo = JournalLine::toKobo((string) $data['amount']);
            $availableKobo = $locked->availableKobo();

            if ($amountKobo <= 0 || $amountKobo > $availableKobo) {
                throw new InvalidProcurementStateException('The refund exceeds the unapplied supplier credit balance.');
            }

            $transaction = new SupplierCreditTransaction([
                'supplier_credit_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'refund',
                'direction' => 'credit',
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'balance_after' => Money::ofKobo($availableKobo - $amountKobo)->toDecimal(),
                'account_id' => $data['account_id'],
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'reason' => $data['reason'],
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $transaction->id = (string) Str::ulid();
            $journal = $this->accounting->recordSupplierCreditRefund($transaction);
            $transaction = SupplierCreditTransaction::query()->forceCreate([
                ...$transaction->getAttributes(),
                'journal_entry_id' => $journal->id,
            ]);
            $this->refreshStatus($locked);
            $this->audit($locked->supplier, $locked, 'supplier.credit.refunded', $actor, [
                'transaction_id' => $transaction->id,
                'amount' => $transaction->amount,
                'reason' => $transaction->reason,
                'journal_entry_id' => $journal->id,
            ]);

            return $transaction;
        });
    }

    /**
     * @return array{register_kobo: int, ledger_kobo: int, difference_kobo: int}
     */
    public function reconcileSupplier(string $supplierId): array
    {
        $registerKobo = $this->advances->reconcileSupplier($supplierId)['register_kobo'];
        $ledgerKobo = $this->ledger->supplierBalanceKobo($supplierId, 'advance.suppliers');

        return [
            'register_kobo' => $registerKobo,
            'ledger_kobo' => $ledgerKobo,
            'difference_kobo' => $registerKobo - $ledgerKobo,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rawItems
     * @return list<array<string, mixed>>
     */
    private function buildItems(Invoice|GoodsReceivedNote $source, string $type, array $rawItems): array
    {
        $sourceItemIds = array_map(static fn (array $item): string => (string) ($type === 'return' ? $item['goods_received_note_item_id'] : $item['invoice_item_id']), $rawItems);

        if (count($sourceItemIds) !== count(array_unique($sourceItemIds))) {
            throw new InvalidProcurementStateException('Each source document line may appear only once in a supplier credit.');
        }

        $sourceItems = $type === 'return'
            ? GoodsReceivedNoteItem::query()->whereKey($sourceItemIds)->where('goods_received_note_id', $source->id)->lockForUpdate()->get()->keyBy('id')
            : InvoiceItem::query()->whereKey($sourceItemIds)->where('invoice_id', $source->id)->lockForUpdate()->get()->keyBy('id');
        $items = [];

        foreach ($rawItems as $index => $rawItem) {
            $sourceItemId = $sourceItemIds[$index];
            $sourceItem = $sourceItems->get($sourceItemId);

            if ($sourceItem === null) {
                throw new InvalidProcurementStateException('Every credit line must reference a line on the selected source document.');
            }

            $quantity = (int) $rawItem['quantity'];
            $unitAmountKobo = 0;

            if ($type === 'return') {
                /** @var GoodsReceivedNoteItem $sourceItem */
                $sourceItem = $sourceItems->get($sourceItemId);
                $sourceQuantity = (int) $sourceItem->accepted_quantity;

                if ($quantity <= 0 || $quantity > $sourceQuantity) {
                    throw new InvalidProcurementStateException('The credit quantity exceeds the source line quantity.');
                }

                $amountKobo = $this->proportionalKobo($sourceItem->totalKobo(), $quantity, $sourceQuantity);
                $vatKobo = min($amountKobo, $this->proportionalKobo($sourceItem->taxKobo(), $quantity, $sourceQuantity));
                $inventoryKobo = $this->proportionalKobo($sourceItem->landedCostKobo(), $quantity, $sourceQuantity);
                $batch = $sourceItem->batch;

                if ($batch === null || (int) $batch->quantity_current < $quantity) {
                    throw new InvalidProcurementStateException('Only stock still on hand in the original goods receipt batch can be returned.');
                }

                $batchId = $batch->id;
                $description = (string) ($sourceItem->product_snapshot['name'] ?? 'Supplier return');
            } else {
                /** @var InvoiceItem $sourceItem */
                $sourceItem = $sourceItems->get($sourceItemId);
                $sourceQuantity = (int) $sourceItem->quantity;

                if ($quantity <= 0 || $quantity > $sourceQuantity) {
                    throw new InvalidProcurementStateException('The credit quantity exceeds the source line quantity.');
                }

                $unitAmountKobo = JournalLine::toKobo((string) $rawItem['unit_amount']);
                $amountKobo = $unitAmountKobo * $quantity;
                $vatKobo = $source->totalKobo() > 0
                    ? min($amountKobo, $this->proportionalKobo($sourceItem->taxKobo(), $amountKobo, $sourceItem->totalKobo()))
                    : 0;
                $inventoryKobo = 0;
                $batchId = null;
                $description = (string) ($rawItem['description'] ?? $sourceItem->description);
            }

            if ($amountKobo <= 0) {
                throw new InvalidProcurementStateException('Every supplier credit line must be greater than zero.');
            }

            $varianceKobo = $amountKobo - $vatKobo - $inventoryKobo;
            $items[] = [
                'amount_kobo' => $amountKobo,
                'attributes' => [
                    'invoice_item_id' => $type === 'price_credit' ? $sourceItem->id : null,
                    'goods_received_note_item_id' => $type === 'return' ? $sourceItem->id : null,
                    'product_batch_id' => $batchId,
                    'description' => $description,
                    'quantity' => $quantity,
                    'unit_amount' => Money::ofKobo($type === 'price_credit' ? $unitAmountKobo : intdiv($amountKobo, $quantity))->toDecimal(),
                    'subtotal' => Money::ofKobo($amountKobo - $vatKobo)->toDecimal(),
                    'vat_amount' => Money::ofKobo($vatKobo)->toDecimal(),
                    'inventory_amount' => Money::ofKobo($inventoryKobo)->toDecimal(),
                    'variance_amount' => $this->signedDecimal($varianceKobo),
                    'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                ],
            ];
        }

        return $items;
    }

    private function revalidateItems(SupplierCredit $credit, Invoice|GoodsReceivedNote $source): void
    {
        $seen = [];

        foreach ($credit->items as $item) {
            if ($credit->type === 'return') {
                /** @var GoodsReceivedNoteItem|null $sourceItem */
                $sourceItem = GoodsReceivedNoteItem::query()->whereKey($item->goods_received_note_item_id)->where('goods_received_note_id', $source->id)->lockForUpdate()->first();
                $sourceItemId = $item->goods_received_note_item_id;
            } else {
                /** @var InvoiceItem|null $sourceItem */
                $sourceItem = InvoiceItem::query()->whereKey($item->invoice_item_id)->where('invoice_id', $source->id)->lockForUpdate()->first();
                $sourceItemId = $item->invoice_item_id;
            }

            if ($sourceItem === null || $sourceItemId === null || isset($seen[$sourceItemId])) {
                throw new InvalidProcurementStateException('A supplier credit line no longer matches its source document.');
            }

            $seen[$sourceItemId] = true;

            if ($credit->type === 'return') {
                /** @var GoodsReceivedNoteItem $sourceItem */
                $sourceQuantity = (int) $sourceItem->accepted_quantity;
            } else {
                /** @var InvoiceItem $sourceItem */
                $sourceQuantity = (int) $sourceItem->quantity;
            }

            if ($item->quantity <= 0 || $item->quantity > $sourceQuantity || $item->amountKobo() <= 0) {
                throw new InvalidProcurementStateException('A supplier credit line exceeds its source quantity or value.');
            }

            $priorQuantity = SupplierCreditItem::query()
                ->where($credit->type === 'return' ? 'goods_received_note_item_id' : 'invoice_item_id', $sourceItemId)
                ->whereHas('credit', fn ($query) => $query->where('source_type', $source->getMorphClass())->where('source_id', $source->id)->where('id', '!=', $credit->id)->whereIn('status', self::RESERVED_STATUSES))
                ->sum('quantity');

            if ((int) $priorQuantity + $item->quantity > $sourceQuantity) {
                throw new InvalidProcurementStateException('Cumulative credited quantity exceeds the source line quantity.');
            }

            if ($credit->type === 'return') {
                /** @var GoodsReceivedNoteItem $sourceItem */
                $batch = $sourceItem->batch;

                if ($batch === null || $item->product_batch_id !== $batch->id || (int) $batch->quantity_current < $item->quantity) {
                    throw new InvalidProcurementStateException('Only stock still on hand in the original goods receipt batch can be returned.');
                }
            }
        }
    }

    private function assertSourceCapacity(SupplierCredit $credit, Invoice|GoodsReceivedNote $source, string $overrideReason): void
    {
        $priorKobo = SupplierCredit::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->id)
            ->where('id', '!=', $credit->id)
            ->whereIn('status', self::RESERVED_STATUSES)
            ->get(['amount'])
            ->sum(fn (SupplierCredit $existing): int => $existing->amountKobo());
        $excess = $priorKobo + $credit->amountKobo() > $source->totalKobo();

        foreach ($credit->items as $item) {
            $sourceItem = $credit->type === 'return'
                ? GoodsReceivedNoteItem::query()->whereKey($item->goods_received_note_item_id)->firstOrFail()
                : InvoiceItem::query()->whereKey($item->invoice_item_id)->firstOrFail();
            $column = $credit->type === 'return' ? 'goods_received_note_item_id' : 'invoice_item_id';
            $priorLineKobo = SupplierCreditItem::query()
                ->where($column, $sourceItem->id)
                ->whereHas('credit', fn ($query) => $query->where('source_type', $source->getMorphClass())->where('source_id', $source->id)->where('id', '!=', $credit->id)->whereIn('status', self::RESERVED_STATUSES))
                ->get(['amount'])
                ->sum(fn (SupplierCreditItem $existing): int => $existing->amountKobo());
            $excess = $excess || $priorLineKobo + $item->amountKobo() > $sourceItem->totalKobo();
        }

        if ($excess && $overrideReason === '') {
            throw new InvalidProcurementStateException('Cumulative credits exceed the source value; a finance-approved override reason is required.');
        }
    }

    private function confirmReturnInventory(SupplierCredit $credit, User $actor): void
    {
        foreach ($credit->items as $item) {
            $valueKobo = $this->inventory->returnSupplierStock($item, $actor);
            $item->update([
                'inventory_amount' => Money::ofKobo($valueKobo)->toDecimal(),
                'variance_amount' => $this->signedDecimal($item->amountKobo() - $item->vatKobo() - $valueKobo),
            ]);
        }
    }

    private function lockedSource(string $type, string $sourceId): Invoice|GoodsReceivedNote
    {
        if ($type === 'price_credit') {
            return Invoice::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
        }

        if ($type === 'return') {
            return GoodsReceivedNote::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
        }

        throw new InvalidProcurementStateException('Unknown supplier credit type.');
    }

    private function assertSourceIdentity(SupplierCredit $credit, Invoice|GoodsReceivedNote $source): void
    {
        if ($credit->source_type !== $source->getMorphClass() || $credit->source_id !== $source->id || $credit->supplier_id !== $source->supplier_id) {
            throw new InvalidProcurementStateException('The supplier credit no longer matches its source document.');
        }
    }

    private function assertSourceState(Invoice|GoodsReceivedNote $source): void
    {
        $valid = $source instanceof Invoice
            ? in_array($source->status, ['posted', 'partially_paid', 'paid'], true)
            : $source->isConfirmed();

        if (! $valid) {
            throw new InvalidProcurementStateException('Only posted invoices or confirmed goods receipts can be credited.');
        }
    }

    private function assertUniqueSupplierNumber(Supplier $supplier, string $number): void
    {
        if (trim($number) === '' || SupplierCredit::query()->where('supplier_id', $supplier->id)->where('supplier_credit_number', $number)->exists()) {
            throw new InvalidProcurementStateException('The supplier credit number must be unique for this supplier.');
        }
    }

    private function assertApplicationState(SupplierCredit $credit): void
    {
        if (! in_array($credit->status, ['approved', 'partially_applied', 'partially_refunded'], true)) {
            throw new InvalidProcurementStateException('Only an approved supplier credit with an available balance can be used.');
        }
    }

    private function refreshStatus(SupplierCredit $credit): void
    {
        $transactions = $credit->transactions()->get();
        $availableKobo = $transactions->sum(fn (SupplierCreditTransaction $transaction): int => $transaction->direction === 'debit'
            ? $transaction->amountKobo()
            : -$transaction->amountKobo());
        $appliedKobo = $transactions->where('type', 'application')->sum(fn (SupplierCreditTransaction $transaction): int => $transaction->amountKobo());
        $refundedKobo = $transactions->where('type', 'refund')->sum(fn (SupplierCreditTransaction $transaction): int => $transaction->amountKobo());
        $status = match (true) {
            $availableKobo === 0 && $refundedKobo > 0 => 'refunded',
            $availableKobo === 0 => 'applied',
            $refundedKobo > 0 => 'partially_refunded',
            $appliedKobo > 0 => 'partially_applied',
            default => 'approved',
        };
        $credit->update(['status' => $status]);
    }

    private function lockCashAccount(string $accountId): Account
    {
        $account = Account::query()->whereKey($accountId)->lockForUpdate()->firstOrFail();
        $purpose = $this->mappings->purposeForAccount($account->id);
        $this->mappings->resolve($purpose);

        if (! $account->is_active || ! $account->is_postable || ! in_array($purpose, (array) config('procurement.payment_account_purposes'), true)) {
            throw new InvalidProcurementStateException('Supplier credit refunds must use an active mapped bank or cash account.');
        }

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    private function sourceSnapshot(Invoice|GoodsReceivedNote $source): array
    {
        if ($source instanceof Invoice) {
            return [
                'type' => 'invoice',
                'id' => $source->id,
                'reference' => $source->reference,
                'supplier_invoice_number' => $source->supplier_invoice_number,
                'issue_date' => $source->issue_date->toDateString(),
                'status' => $source->status,
                'total' => $source->amount,
            ];
        }

        return [
            'type' => 'grn',
            'id' => $source->id,
            'grn_number' => $source->grn_number,
            'received_date' => $source->received_date->toDateString(),
            'status' => $source->status,
            'total' => $source->total,
        ];
    }

    private function proportionalKobo(int $totalKobo, int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new InvalidProcurementStateException('The source line has no quantity to credit.');
        }

        return intdiv(($totalKobo * $numerator) + intdiv($denominator, 2), $denominator);
    }

    private function signedDecimal(int $kobo): string
    {
        if ($kobo < 0) {
            return '-'.Money::ofKobo(abs($kobo))->toDecimal();
        }

        return Money::ofKobo($kobo)->toDecimal();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestHash(array $data, ?string $creditId = null): string
    {
        return hash('sha256', json_encode([
            'supplier_credit_id' => $creditId,
            'supplier_id' => $data['supplier_id'] ?? null,
            'supplier_credit_number' => $data['supplier_credit_number'] ?? null,
            'source_id' => $data['source_id'] ?? null,
            'type' => $data['type'] ?? null,
            'credit_date' => $data['credit_date'] ?? null,
            'reason' => $data['reason'] ?? null,
            'items' => $data['items'] ?? null,
            'supplier_payable_id' => $data['supplier_payable_id'] ?? null,
            'account_id' => $data['account_id'] ?? null,
            'amount_kobo' => isset($data['amount']) ? JournalLine::toKobo((string) $data['amount']) : null,
        ], JSON_THROW_ON_ERROR));
    }

    private function assertReplay(?string $existingHash, string $requestHash, string $document): void
    {
        if ($existingHash !== null && ! hash_equals($existingHash, $requestHash)) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different '.$document.'.');
        }
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw new InvalidProcurementStateException('You do not have permission to perform this supplier credit action.');
        }
    }

    /** @param array<string, mixed> $context */
    private function audit(Supplier $supplier, SupplierCredit $credit, string $action, User $actor, array $context = []): void
    {
        ActivityLog::create([
            'actor_id' => $actor->id,
            'actor_type' => 'admin',
            'action' => $action,
            'subject_type' => SupplierCredit::class,
            'subject_id' => $credit->id,
            'new_values' => [
                'supplier_id' => $supplier->id,
                'credit_number' => $credit->credit_number,
                'status' => $credit->status,
                ...$context,
            ],
            'occurred_at' => now(),
        ]);
    }
}
