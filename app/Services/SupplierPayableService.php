<?php

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierInvoicePayable;
use App\Models\SupplierPayable;
use App\Models\SupplierPayableAdjustment;
use App\Models\SupplierPaymentAllocation;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SupplierPayableService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly LedgerService $ledger,
        private readonly SupplierInvoiceCalculator $invoices,
    ) {}

    public function recordInvoice(Invoice $invoice): SupplierPayable
    {
        return DB::transaction(function () use ($invoice): SupplierPayable {
            $existing = $this->existingPayable($invoice);

            if ($existing !== null) {
                $this->linkDirectInvoice($invoice, $existing);

                return $existing;
            }

            if ($invoice->supplier_id === null || $invoice->bill_type === 'stock') {
                throw new InvalidProcurementStateException('Only direct expense invoices create an invoice payable.');
            }

            Supplier::whereKey($invoice->supplier_id)->lockForUpdate()->firstOrFail();
            $this->accounting->recordBillReceived($invoice);
            $journal = JournalEntry::where('idempotency_key', 'supplier.bill.posted:'.$invoice->id)->first()
                ?? JournalEntry::where('idempotency_key', 'bill.received:'.$invoice->id)->firstOrFail();
            $amountKobo = $invoice->totalKobo();
            $amount = Money::ofKobo($amountKobo)->toDecimal();

            $payable = SupplierPayable::create([
                'supplier_id' => $invoice->supplier_id,
                'source_type' => $invoice->getMorphClass(),
                'source_id' => $invoice->id,
                'document_type' => 'invoice',
                'document_number' => $invoice->supplier_invoice_number ?: $invoice->reference,
                'document_date' => $invoice->issue_date,
                'due_date' => $invoice->due_date,
                'original_amount' => $amount,
                'recognized_amount' => $amount,
                'settled_amount' => '0.0000',
                'outstanding_amount' => $amount,
                'status' => 'open',
                'journal_entry_id' => $journal->id,
            ]);

            $this->linkDirectInvoice($invoice, $payable);
            $this->auditRecognition($payable, $journal, $invoice->posted_by ?? auth('admin')->id());

            return $payable;
        });
    }

    /**
     * @param  list<array{supplier_payable_id: string, matched_kobo: int, allocated_kobo: int}>  $allocations
     */
    public function applyInvoiceAllocations(Invoice $invoice, array $allocations, ?JournalEntry $varianceJournal): void
    {
        DB::transaction(function () use ($invoice, $allocations, $varianceJournal): void {
            Supplier::whereKey($invoice->supplier_id)->lockForUpdate()->firstOrFail();
            $payableIds = array_map(static fn (array $allocation): string => $allocation['supplier_payable_id'], $allocations);
            $payables = SupplierPayable::query()->whereKey($payableIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $matchedKobo = 0;
            $allocatedKobo = 0;

            foreach ($allocations as $allocation) {
                $payable = $payables->get($allocation['supplier_payable_id']);

                if ($payable === null || $payable->supplier_id !== $invoice->supplier_id || $payable->status === 'cancelled') {
                    throw new InvalidProcurementStateException('A matched supplier payable is unavailable for invoice posting.');
                }

                $matchKobo = $allocation['matched_kobo'];
                $invoiceKobo = $allocation['allocated_kobo'];
                $varianceKobo = $invoiceKobo - $matchKobo;
                $matchedKobo += $matchKobo;
                $allocatedKobo += $invoiceKobo;
                $link = SupplierInvoicePayable::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('supplier_payable_id', $payable->id)
                    ->first();

                if ($link !== null) {
                    if ($link->matchedKobo() !== $matchKobo || $link->allocatedKobo() !== $invoiceKobo) {
                        throw new InvalidProcurementStateException('The invoice payable allocation has changed.');
                    }

                    continue;
                }

                $recognizedKobo = $payable->recognizedKobo();

                if ($varianceKobo !== 0) {
                    if ($varianceJournal === null) {
                        throw new InvalidProcurementStateException('The supplier invoice variance journal is missing.');
                    }

                    $key = 'supplier.payable.adjustment:invoice.variance:'.$invoice->id.':'.$payable->id;
                    $adjustment = SupplierPayableAdjustment::query()->where('idempotency_key', $key)->first();

                    if ($adjustment === null) {
                        $amount = Money::ofKobo(abs($varianceKobo))->toDecimal();
                        SupplierPayableAdjustment::create([
                            'supplier_payable_id' => $payable->id,
                            'type' => 'invoice_variance',
                            'direction' => $varianceKobo > 0 ? 'credit' : 'debit',
                            'amount' => $amount,
                            'source_type' => $invoice->getMorphClass(),
                            'source_id' => $invoice->id,
                            'journal_entry_id' => $varianceJournal->id,
                            'idempotency_key' => $key,
                            'created_by' => $invoice->posted_by,
                            'created_at' => now(),
                        ]);
                        $recognizedKobo += $varianceKobo;
                    }
                }

                if ($recognizedKobo < 0) {
                    throw new InvalidProcurementStateException('An invoice variance cannot reduce a payable below zero.');
                }

                $outstandingKobo = $recognizedKobo - $payable->settledKobo();
                $payable->update([
                    'recognized_amount' => Money::ofKobo($recognizedKobo)->toDecimal(),
                    'outstanding_amount' => $this->signedDecimal($outstandingKobo),
                    'status' => $this->payableStatus($recognizedKobo, $payable->settledKobo()),
                ]);

                SupplierInvoicePayable::create([
                    'invoice_id' => $invoice->id,
                    'supplier_payable_id' => $payable->id,
                    'matched_amount' => Money::ofKobo($matchKobo)->toDecimal(),
                    'allocated_amount' => Money::ofKobo($invoiceKobo)->toDecimal(),
                    'variance_amount' => $this->signedDecimal($varianceKobo),
                ]);
            }

            if ($matchedKobo !== $invoice->matchedGrnKobo() || $allocatedKobo !== $invoice->totalKobo()) {
                throw new InvalidProcurementStateException('The invoice payable allocations do not reconcile to the invoice.');
            }

            $this->refreshInvoiceStatuses($payableIds);
        });
    }

    public function recordGrn(GoodsReceivedNote $grn): ?SupplierPayable
    {
        return DB::transaction(function () use ($grn): ?SupplierPayable {
            $existing = $this->existingPayable($grn);

            if ($existing !== null) {
                return $existing;
            }

            if ($grn->totalKobo() <= 0) {
                return null;
            }

            Supplier::whereKey($grn->supplier_id)->lockForUpdate()->firstOrFail();
            $this->accounting->recordGRN($grn);
            $journal = $this->journal('grn.received:'.$grn->id);
            $amount = Money::ofKobo($grn->totalKobo())->toDecimal();

            $payable = SupplierPayable::create([
                'supplier_id' => $grn->supplier_id,
                'source_type' => $grn->getMorphClass(),
                'source_id' => $grn->id,
                'document_type' => 'grn',
                'document_number' => $grn->grn_number,
                'document_date' => $grn->received_date,
                'due_date' => $grn->received_date->copy()->addDays($grn->payment_terms_days),
                'original_amount' => $amount,
                'recognized_amount' => $amount,
                'settled_amount' => '0.0000',
                'outstanding_amount' => $amount,
                'status' => 'open',
                'journal_entry_id' => $journal->id,
            ]);

            $this->auditRecognition($payable, $journal, $grn->confirmed_by_id);

            return $payable;
        });
    }

    public function reverseGrn(GoodsReceivedNote $grn, User $actor, ?JournalEntry $reversal): ?SupplierPayable
    {
        return DB::transaction(function () use ($grn, $actor, $reversal): ?SupplierPayable {
            $payable = SupplierPayable::query()
                ->where('source_type', $grn->getMorphClass())
                ->where('source_id', $grn->id)
                ->lockForUpdate()
                ->first();

            if ($payable === null) {
                return null;
            }

            if ($reversal === null) {
                throw new InvalidProcurementStateException('The supplier payable reversal journal is missing.');
            }

            $key = 'supplier.payable.adjustment:grn.reversal:'.$grn->id;
            $existing = SupplierPayableAdjustment::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return $payable;
            }

            if ($payable->settledKobo() !== 0 || SupplierPaymentAllocation::query()->where('supplier_payable_id', $payable->id)->exists()) {
                throw new InvalidProcurementStateException('A goods receipt with a supplier payment allocation cannot be reversed.');
            }

            $amount = Money::ofKobo($payable->recognizedKobo())->toDecimal();
            SupplierPayableAdjustment::create([
                'supplier_payable_id' => $payable->id,
                'type' => 'grn_reversal',
                'direction' => 'debit',
                'amount' => $amount,
                'source_type' => $grn->getMorphClass(),
                'source_id' => $grn->id,
                'journal_entry_id' => $reversal->id,
                'idempotency_key' => $key,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            $payable->update([
                'outstanding_amount' => '0.0000',
                'status' => 'cancelled',
            ]);

            ActivityLog::create([
                'actor_id' => $actor->id,
                'actor_type' => 'admin',
                'action' => 'supplier.payable.grn_reversed',
                'subject_type' => SupplierPayable::class,
                'subject_id' => $payable->id,
                'new_values' => [
                    'grn_id' => $grn->id,
                    'amount' => $amount,
                    'journal_entry_id' => $reversal->id,
                ],
                'occurred_at' => now(),
            ]);

            return $payable;
        });
    }

    /**
     * @return Collection<int, SupplierPaymentAllocation>
     */
    public function allocatePayment(PaymentVoucher $voucher): Collection
    {
        if ($voucher->expense_purpose !== null) {
            return new Collection;
        }

        return DB::transaction(function () use ($voucher): Collection {
            $existing = SupplierPaymentAllocation::query()
                ->where('payment_voucher_id', $voucher->id)
                ->orderBy('id')
                ->get();

            if ($existing->isNotEmpty()) {
                $this->refreshInvoiceStatuses(array_map(
                    static fn (SupplierPaymentAllocation $allocation): string => $allocation->supplier_payable_id,
                    $existing->all(),
                ));

                return $existing;
            }

            $query = SupplierPayable::query()
                ->where('supplier_id', $voucher->supplier_id)
                ->open();

            if ($voucher->grn_id !== null) {
                $query->where('source_type', $voucher->grn->getMorphClass())
                    ->where('source_id', $voucher->grn_id);
            }

            $payables = $query->orderBy('due_date')->orderBy('document_date')->orderBy('id')->lockForUpdate()->get();
            $remainingKobo = JournalLine::toKobo((string) $voucher->amount);
            $journal = $this->journal('supplier.payment:'.$voucher->id);
            /** @var Collection<int, SupplierPaymentAllocation> $allocations */
            $allocations = new Collection;

            foreach ($payables as $payable) {
                if ($remainingKobo <= 0) {
                    break;
                }

                $takeKobo = min($remainingKobo, $payable->outstandingKobo());

                if ($takeKobo <= 0) {
                    continue;
                }

                $amount = Money::ofKobo($takeKobo)->toDecimal();
                $allocation = SupplierPaymentAllocation::create([
                    'payment_voucher_id' => $voucher->id,
                    'supplier_payable_id' => $payable->id,
                    'amount' => $amount,
                    'wht_amount' => '0.0000',
                    'idempotency_key' => 'supplier.payment.allocation:'.$voucher->id.':'.$payable->id,
                    'created_at' => now(),
                ]);

                SupplierPayableAdjustment::create([
                    'supplier_payable_id' => $payable->id,
                    'type' => 'payment',
                    'direction' => 'debit',
                    'amount' => $amount,
                    'source_type' => $voucher->getMorphClass(),
                    'source_id' => $voucher->id,
                    'journal_entry_id' => $journal->id,
                    'idempotency_key' => 'supplier.payable.adjustment:'.$voucher->id.':'.$payable->id,
                    'created_by' => $voucher->prepared_by,
                    'created_at' => now(),
                ]);

                $settledKobo = $payable->settledKobo() + $takeKobo;
                $outstandingKobo = max(0, $payable->recognizedKobo() - $settledKobo);
                $payable->update([
                    'settled_amount' => Money::ofKobo($settledKobo)->toDecimal(),
                    'outstanding_amount' => Money::ofKobo($outstandingKobo)->toDecimal(),
                    'status' => $outstandingKobo === 0 ? 'settled' : 'partially_settled',
                ]);

                $allocations->push($allocation);
                $remainingKobo -= $takeKobo;
            }

            if ($remainingKobo > 0) {
                throw new InvalidProcurementStateException('The supplier payable register cannot allocate the full payment.');
            }

            $this->refreshInvoiceStatuses(array_map(
                static fn (SupplierPayable $payable): string => $payable->id,
                $payables->all(),
            ));

            ActivityLog::create([
                'actor_id' => $voucher->prepared_by,
                'actor_type' => 'admin',
                'action' => 'supplier.payment.allocated',
                'subject_type' => PaymentVoucher::class,
                'subject_id' => $voucher->id,
                'new_values' => [
                    'allocations' => $allocations->map(fn (SupplierPaymentAllocation $allocation): array => [
                        'supplier_payable_id' => $allocation->supplier_payable_id,
                        'amount' => $allocation->amount,
                    ])->all(),
                ],
                'occurred_at' => now(),
            ]);

            return $allocations;
        });
    }

    public function settlePaymentAllocations(PaymentVoucher $voucher, User $actor, JournalEntry $journal): void
    {
        DB::transaction(function () use ($voucher, $actor, $journal): void {
            if ($voucher->supplier_id === null) {
                throw new InvalidProcurementStateException('A supplier payment must identify its supplier.');
            }

            Supplier::whereKey($voucher->supplier_id)->lockForUpdate()->firstOrFail();
            $allocations = $voucher->paymentAllocations()->whereNull('reversal_of_id')->orderBy('supplier_payable_id')->get();
            $payables = SupplierPayable::query()
                ->whereKey($allocations->pluck('supplier_payable_id')->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($allocations->sum(fn (SupplierPaymentAllocation $allocation): int => $allocation->amountKobo()) !== $voucher->amountKobo()) {
                throw new InvalidProcurementStateException('The payment allocations do not reconcile to the voucher gross amount.');
            }

            foreach ($allocations as $allocation) {
                $payable = $payables->get($allocation->supplier_payable_id);

                if ($payable === null || $payable->supplier_id !== $voucher->supplier_id || ! in_array($payable->status, ['open', 'partially_settled'], true)) {
                    throw new InvalidProcurementStateException('An allocated supplier payable is no longer available for payment.');
                }

                if ($allocation->amountKobo() <= 0 || $allocation->amountKobo() > $payable->outstandingKobo()) {
                    throw new InvalidProcurementStateException('The payment exceeds an allocated payable outstanding balance.');
                }

                $amount = Money::ofKobo($allocation->amountKobo())->toDecimal();
                SupplierPayableAdjustment::create([
                    'supplier_payable_id' => $payable->id,
                    'type' => 'payment',
                    'direction' => 'debit',
                    'amount' => $amount,
                    'source_type' => $voucher->getMorphClass(),
                    'source_id' => $voucher->id,
                    'journal_entry_id' => $journal->id,
                    'idempotency_key' => 'supplier.payable.adjustment:'.$voucher->id.':'.$payable->id,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);

                $settledKobo = $payable->settledKobo() + $allocation->amountKobo();
                $outstandingKobo = $payable->recognizedKobo() - $settledKobo;
                $payable->update([
                    'settled_amount' => Money::ofKobo($settledKobo)->toDecimal(),
                    'outstanding_amount' => Money::ofKobo($outstandingKobo)->toDecimal(),
                    'status' => $this->payableStatus($payable->recognizedKobo(), $settledKobo),
                ]);
            }

            $this->refreshInvoiceStatuses($payables->keys()->all());
        });
    }

    public function reversePaymentAllocations(PaymentVoucher $voucher, User $actor, JournalEntry $journal): void
    {
        DB::transaction(function () use ($voucher, $actor, $journal): void {
            if ($voucher->supplier_id === null) {
                throw new InvalidProcurementStateException('A supplier payment must identify its supplier.');
            }

            Supplier::whereKey($voucher->supplier_id)->lockForUpdate()->firstOrFail();
            $allocations = $voucher->paymentAllocations()->whereNull('reversal_of_id')->orderBy('supplier_payable_id')->get();

            if ($allocations->isEmpty() || $voucher->paymentAllocations()->whereNotNull('reversal_of_id')->exists()) {
                throw new InvalidProcurementStateException('This supplier payment has no unreversed allocations.');
            }

            $payables = SupplierPayable::query()
                ->whereKey($allocations->pluck('supplier_payable_id')->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($allocations as $allocation) {
                $payable = $payables->get($allocation->supplier_payable_id);

                if ($payable === null || $payable->supplier_id !== $voucher->supplier_id) {
                    throw new InvalidProcurementStateException('An allocated supplier payable is unavailable for reversal.');
                }

                $amount = Money::ofKobo($allocation->amountKobo())->toDecimal();
                SupplierPayableAdjustment::create([
                    'supplier_payable_id' => $payable->id,
                    'type' => 'payment_reversal',
                    'direction' => 'credit',
                    'amount' => $amount,
                    'source_type' => $voucher->getMorphClass(),
                    'source_id' => $voucher->id,
                    'journal_entry_id' => $journal->id,
                    'idempotency_key' => 'supplier.payable.adjustment:reversal:'.$voucher->id.':'.$payable->id,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);

                $settledKobo = max(0, $payable->settledKobo() - $allocation->amountKobo());
                $payable->update([
                    'settled_amount' => Money::ofKobo($settledKobo)->toDecimal(),
                    'outstanding_amount' => Money::ofKobo($payable->recognizedKobo() - $settledKobo)->toDecimal(),
                    'status' => $this->payableStatus($payable->recognizedKobo(), $settledKobo),
                ]);
            }

            $this->refreshInvoiceStatuses($payables->keys()->all());
        });
    }

    public function settleFromAdvance(SupplierAdvanceApplication $application): SupplierPayable
    {
        return DB::transaction(function () use ($application): SupplierPayable {
            $payable = SupplierPayable::query()->whereKey($application->supplier_payable_id)->lockForUpdate()->firstOrFail();
            $advance = $application->advance;

            if ($payable->supplier_id !== $advance->supplier_id) {
                throw new InvalidProcurementStateException('An advance can only settle a payable from the same supplier.');
            }

            if (! in_array($payable->status, ['open', 'partially_settled'], true)) {
                throw new InvalidProcurementStateException('Only open supplier payables can be settled with an advance.');
            }

            $amountKobo = $application->amountKobo();

            if ($amountKobo <= 0 || $amountKobo > $payable->outstandingKobo()) {
                throw new InvalidProcurementStateException('The application exceeds the payable outstanding balance.');
            }

            $key = 'supplier.payable.adjustment:advance.application:'.$application->id;
            $adjustment = SupplierPayableAdjustment::query()->where('idempotency_key', $key)->first();

            if ($adjustment !== null) {
                return $payable;
            }

            if ($application->journal_entry_id === null) {
                throw new InvalidProcurementStateException('The advance application journal is missing.');
            }

            SupplierPayableAdjustment::create([
                'supplier_payable_id' => $payable->id,
                'type' => 'advance_application',
                'direction' => 'debit',
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'source_type' => $application->getMorphClass(),
                'source_id' => $application->id,
                'journal_entry_id' => $application->journal_entry_id,
                'idempotency_key' => $key,
                'created_by' => $application->created_by,
                'created_at' => now(),
            ]);

            $settledKobo = $payable->settledKobo() + $amountKobo;
            $outstandingKobo = max(0, $payable->recognizedKobo() - $settledKobo);
            $payable->update([
                'settled_amount' => Money::ofKobo($settledKobo)->toDecimal(),
                'outstanding_amount' => Money::ofKobo($outstandingKobo)->toDecimal(),
                'status' => $outstandingKobo === 0 ? 'settled' : 'partially_settled',
            ]);
            $this->refreshInvoiceStatuses([$payable->id]);

            return $payable;
        });
    }

    public function settleFromCredit(SupplierCreditApplication $application): SupplierPayable
    {
        return DB::transaction(function () use ($application): SupplierPayable {
            $payable = SupplierPayable::query()->whereKey($application->supplier_payable_id)->lockForUpdate()->firstOrFail();
            $credit = $application->credit;

            if ($payable->supplier_id !== $credit->supplier_id) {
                throw new InvalidProcurementStateException('A supplier credit can only settle a payable from the same supplier.');
            }

            if (! in_array($payable->status, ['open', 'partially_settled'], true)) {
                throw new InvalidProcurementStateException('Only open supplier payables can be settled with a supplier credit.');
            }

            $amountKobo = $application->amountKobo();

            if ($amountKobo <= 0 || $amountKobo > $payable->outstandingKobo()) {
                throw new InvalidProcurementStateException('The application exceeds the payable outstanding balance.');
            }

            $key = 'supplier.payable.adjustment:credit.application:'.$application->id;
            $adjustment = SupplierPayableAdjustment::query()->where('idempotency_key', $key)->first();

            if ($adjustment !== null) {
                return $payable;
            }

            if ($application->journal_entry_id === null) {
                throw new InvalidProcurementStateException('The supplier credit application journal is missing.');
            }

            SupplierPayableAdjustment::create([
                'supplier_payable_id' => $payable->id,
                'type' => 'credit_application',
                'direction' => 'debit',
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'source_type' => $application->getMorphClass(),
                'source_id' => $application->id,
                'journal_entry_id' => $application->journal_entry_id,
                'idempotency_key' => $key,
                'created_by' => $application->created_by,
                'created_at' => now(),
            ]);

            $settledKobo = $payable->settledKobo() + $amountKobo;
            $outstandingKobo = max(0, $payable->recognizedKobo() - $settledKobo);
            $payable->update([
                'settled_amount' => Money::ofKobo($settledKobo)->toDecimal(),
                'outstanding_amount' => Money::ofKobo($outstandingKobo)->toDecimal(),
                'status' => $outstandingKobo === 0 ? 'settled' : 'partially_settled',
            ]);
            $this->refreshInvoiceStatuses([$payable->id]);

            return $payable;
        });
    }

    public function outstandingKobo(string $supplierId): int
    {
        $total = SupplierPayable::query()->where('supplier_id', $supplierId)->sum('outstanding_amount');

        return JournalLine::toKobo((string) $total);
    }

    public function totalOutstandingKobo(): int
    {
        return JournalLine::toKobo((string) SupplierPayable::query()->sum('outstanding_amount'));
    }

    /**
     * @param  iterable<int, string>  $supplierIds
     * @return array<string, array{original_kobo: int, recognized_kobo: int, settled_kobo: int, outstanding_kobo: int}>
     */
    public function summaries(iterable $supplierIds): array
    {
        $rows = SupplierPayable::query()
            ->whereIn('supplier_id', $supplierIds)
            ->select('supplier_id')
            ->selectRaw('SUM(original_amount) as original_amount, SUM(recognized_amount) as recognized_amount, SUM(settled_amount) as settled_amount, SUM(outstanding_amount) as outstanding_amount')
            ->groupBy('supplier_id')
            ->get();

        $summaries = [];

        foreach ($rows as $row) {
            $summaries[$row->supplier_id] = [
                'original_kobo' => JournalLine::toKobo((string) $row->original_amount),
                'recognized_kobo' => JournalLine::toKobo((string) $row->recognized_amount),
                'settled_kobo' => JournalLine::toKobo((string) $row->settled_amount),
                'outstanding_kobo' => JournalLine::toKobo((string) $row->outstanding_amount),
            ];
        }

        return $summaries;
    }

    /**
     * @return array{opening_kobo: int, closing_kobo: int, current_outstanding_kobo: int, entries: list<array{date: string, type: string, reference: string, debit_kobo: int, credit_kobo: int, balance_kobo: int}>}
     */
    public function statement(Supplier $supplier, ?string $from = null, ?string $to = null): array
    {
        $fromDate = $from === null ? today()->startOfYear()->toDateString() : $from;
        $toDate = $to === null ? today()->toDateString() : $to;
        $openingKobo = $this->openingBalanceKobo($supplier, $fromDate);
        $entries = [];

        $documents = SupplierPayable::query()
            ->where('supplier_id', $supplier->id)
            ->whereBetween('document_date', [$fromDate, $toDate])
            ->orderBy('document_date')
            ->orderBy('id')
            ->get();

        foreach ($documents as $payable) {
            $entries[] = [
                'date' => $payable->document_date->toDateString(),
                'type' => $payable->document_type,
                'reference' => $payable->document_number,
                'debit_kobo' => 0,
                'credit_kobo' => $payable->recognizedKobo(),
            ];
        }

        $adjustments = SupplierPayableAdjustment::query()
            ->whereHas('supplierPayable', fn ($query) => $query->where('supplier_id', $supplier->id))
            ->whereBetween('created_at', [$fromDate.' 00:00:00', $toDate.' 23:59:59'])
            ->with('source')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($adjustments as $adjustment) {
            $entries[] = [
                'date' => $adjustment->created_at->toDateString(),
                'type' => $adjustment->type,
                'reference' => $this->adjustmentReference($adjustment),
                'debit_kobo' => $adjustment->direction === 'debit' ? $adjustment->amountKobo() : 0,
                'credit_kobo' => $adjustment->direction === 'credit' ? $adjustment->amountKobo() : 0,
            ];
        }

        usort($entries, fn (array $left, array $right): int => [$left['date'], $left['reference']] <=> [$right['date'], $right['reference']]);
        $runningKobo = $openingKobo;

        foreach ($entries as &$entry) {
            $runningKobo = $runningKobo + $entry['credit_kobo'] - $entry['debit_kobo'];
            $entry['balance_kobo'] = $runningKobo;
        }
        unset($entry);

        return [
            'opening_kobo' => $openingKobo,
            'closing_kobo' => $runningKobo,
            'current_outstanding_kobo' => $this->outstandingKobo($supplier->id),
            'entries' => $entries,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function aging(string $supplierId, ?Carbon $asOf = null): array
    {
        $asOfDate = ($asOf ?? today())->toDateString();
        $buckets = ['current' => 0, '1_30' => 0, '31_60' => 0, '61_90' => 0, 'over_90' => 0];
        $payables = SupplierPayable::query()->where('supplier_id', $supplierId)->open()->get();

        foreach ($payables as $payable) {
            $days = Carbon::parse($payable->due_date)->diffInDays(Carbon::parse($asOfDate), false);
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => '1_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => 'over_90',
            };
            $buckets[$bucket] += $payable->outstandingKobo();
        }

        return $buckets;
    }

    /**
     * @return array{register_kobo: int, ledger_kobo: int, difference_kobo: int}
     */
    public function reconcileSupplier(string $supplierId): array
    {
        $registerKobo = $this->outstandingKobo($supplierId);
        $ledgerKobo = $this->ledger->supplierBalanceKobo($supplierId, 'payable.suppliers');

        return [
            'register_kobo' => $registerKobo,
            'ledger_kobo' => $ledgerKobo,
            'difference_kobo' => $registerKobo - $ledgerKobo,
        ];
    }

    private function linkDirectInvoice(Invoice $invoice, SupplierPayable $payable): void
    {
        if ($invoice->bill_type === 'stock' || $payable->source_type !== $invoice->getMorphClass() || $payable->source_id !== $invoice->id || $payable->supplier_id !== $invoice->supplier_id) {
            throw new InvalidProcurementStateException('The direct invoice does not belong to this payable.');
        }

        SupplierInvoicePayable::query()->firstOrCreate(
            ['invoice_id' => $invoice->id, 'supplier_payable_id' => $payable->id],
            [
                'matched_amount' => '0.0000',
                'allocated_amount' => Money::ofKobo($invoice->totalKobo())->toDecimal(),
                'variance_amount' => '0.0000',
            ],
        );
    }

    /**
     * @param  array<int, string>  $payableIds
     */
    private function refreshInvoiceStatuses(array $payableIds): void
    {
        if ($payableIds === []) {
            return;
        }

        $payables = SupplierPayable::query()->whereKey($payableIds)->get()->keyBy('id');
        $links = SupplierInvoicePayable::query()
            ->whereIn('supplier_payable_id', $payableIds)
            ->orderBy('invoice_id')
            ->get()
            ->groupBy('supplier_payable_id');
        $invoices = Invoice::query()->whereIn('id', $links->flatten()->pluck('invoice_id')->unique())->get()->keyBy('id');

        foreach ($links as $payableId => $payableLinks) {
            $payable = $payables->get($payableId);

            if ($payable === null) {
                continue;
            }

            $weights = array_values($payableLinks->map(fn (SupplierInvoicePayable $link): int => $link->allocatedKobo())->all());
            $totalKobo = array_sum($weights);
            $recognizedKobo = max(0, $payable->recognizedKobo());
            $settledKobo = $recognizedKobo === 0
                ? $totalKobo
                : min(max(0, $payable->settledKobo()), $recognizedKobo);
            $settledShares = $this->invoices->allocate($settledKobo, $weights);

            foreach ($payableLinks as $index => $link) {
                $invoice = $invoices->get($link->invoice_id);

                if ($invoice === null || ! in_array($invoice->status, ['posted', 'partially_paid', 'paid'], true)) {
                    continue;
                }

                $status = $settledShares[$index] >= $link->allocatedKobo()
                    ? 'paid'
                    : ($settledShares[$index] > 0 ? 'partially_paid' : 'posted');
                $invoice->update(['status' => $status]);
            }
        }
    }

    private function payableStatus(int $recognizedKobo, int $settledKobo): string
    {
        if ($recognizedKobo - $settledKobo === 0) {
            return 'settled';
        }

        return $settledKobo > 0 ? 'partially_settled' : 'open';
    }

    private function signedDecimal(int $kobo): string
    {
        if ($kobo < 0) {
            return '-'.Money::ofKobo(abs($kobo))->toDecimal();
        }

        return Money::ofKobo($kobo)->toDecimal();
    }

    private function existingPayable(Invoice|GoodsReceivedNote $source): ?SupplierPayable
    {
        return SupplierPayable::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->id)
            ->first();
    }

    private function journal(string $idempotencyKey): JournalEntry
    {
        return JournalEntry::where('idempotency_key', $idempotencyKey)->firstOrFail();
    }

    private function auditRecognition(SupplierPayable $payable, JournalEntry $journal, int|string|null $actorId): void
    {
        ActivityLog::create([
            'actor_id' => $actorId === null ? null : (string) $actorId,
            'actor_type' => $actorId === null ? 'system' : 'admin',
            'action' => 'supplier.payable.recognized',
            'subject_type' => SupplierPayable::class,
            'subject_id' => $payable->id,
            'new_values' => [
                'supplier_id' => $payable->supplier_id,
                'document_type' => $payable->document_type,
                'document_number' => $payable->document_number,
                'amount' => $payable->recognized_amount,
                'journal_entry_id' => $journal->id,
            ],
            'occurred_at' => now(),
        ]);
    }

    private function openingBalanceKobo(Supplier $supplier, string $fromDate): int
    {
        $documents = SupplierPayable::query()
            ->where('supplier_id', $supplier->id)
            ->whereDate('document_date', '<', $fromDate)
            ->pluck('recognized_amount')
            ->sum(fn (string $amount): int => JournalLine::toKobo($amount));
        $adjustments = SupplierPayableAdjustment::query()
            ->whereHas('supplierPayable', fn ($query) => $query->where('supplier_id', $supplier->id))
            ->whereDate('created_at', '<', $fromDate)
            ->get();
        $debits = $adjustments->where('direction', 'debit')->sum(fn (SupplierPayableAdjustment $adjustment): int => $adjustment->amountKobo());
        $credits = $adjustments->where('direction', 'credit')->sum(fn (SupplierPayableAdjustment $adjustment): int => $adjustment->amountKobo());

        return $documents + $credits - $debits;
    }

    private function adjustmentReference(SupplierPayableAdjustment $adjustment): string
    {
        $source = $adjustment->source;

        if ($source instanceof PaymentVoucher) {
            return $source->voucher_number;
        }

        if ($source instanceof SupplierAdvanceApplication) {
            return $source->application_number;
        }

        if ($source instanceof SupplierCreditApplication) {
            return $source->application_number;
        }

        if ($source instanceof Invoice) {
            return $source->reference;
        }

        if ($source instanceof GoodsReceivedNote) {
            return $source->grn_number;
        }

        return $adjustment->type;
    }
}
