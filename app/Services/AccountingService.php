<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PaymentVoucherStatus;
use App\Models\GoodsReceivedNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SupplierAdvance;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierAdvanceTransaction;
use App\Models\SupplierCredit;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierCreditItem;
use App\Models\SupplierCreditTransaction;
use App\Models\SupplierWhtRemittance;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Thin facade over LedgerService for existing callers.
 *
 * Each method maps a business event to a balanced, purpose-addressed posting
 * with a deterministic idempotency key so duplicate triggers are no-ops.
 */
class AccountingService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AccountMappingResolver $mappings,
        private readonly MemberReceivableService $receivables,
    ) {}

    /**
     * Debit inventory, credit supplier payables.
     */
    public function recordGRN(GoodsReceivedNote $grn): void
    {
        $inventoryKobo = 0;
        $taxKobo = 0;
        $totalKobo = 0;

        foreach ($grn->items as $item) {
            $inventoryKobo += $item->landedCostKobo();
            $taxKobo += $item->taxKobo();
            $totalKobo += $item->totalKobo();
        }

        if ($totalKobo <= 0) {
            return;
        }

        $lines = [];

        if ($inventoryKobo > 0) {
            $lines[] = JournalLine::debit('inventory', Money::ofKobo($inventoryKobo)->toDecimal(), memo: 'GRN '.$grn->grn_number, supplierId: $grn->supplier_id);
        }

        if ($taxKobo > 0) {
            $lines[] = JournalLine::debit('tax.input_vat', Money::ofKobo($taxKobo)->toDecimal(), memo: 'Recoverable VAT for GRN '.$grn->grn_number, supplierId: $grn->supplier_id);
        }

        $lines[] = JournalLine::credit('payable.suppliers', Money::ofKobo($totalKobo)->toDecimal(), memo: 'GRN '.$grn->grn_number, supplierId: $grn->supplier_id);

        $this->ledger->post(new JournalPayload(
            date: $grn->received_date ?? now(),
            memo: 'Goods received from supplier: '.$grn->supplier->name,
            lines: $lines,
            idempotencyKey: 'grn.received:'.$grn->id,
            source: $grn,
            actorId: $grn->confirmed_by_id,
        ));
    }

    /**
     * Record sale revenue and, when known, the matching cost of goods sold.
     */
    public function recordSale(Sale $sale, float $totalCogs): void
    {
        $actorId = auth('admin')->id() ?? auth()->id();
        $total = (float) $sale->total_amount;

        if ($total > 0) {
            $amount = Money::ofNaira($total)->toDecimal();
            $delivery = min($total, max(0.0, (float) $sale->delivery_fee));
            $goods = round($total - $delivery, 2);

            $debitPurpose = match ($sale->sale_type) {
                'LOAN' => 'loan.receivable',
                'CREDIT' => 'receivable.members',
                default => 'cash.bank',
            };

            $lines = [
                JournalLine::debit($debitPurpose, $amount, $sale->member_id, 'Sale proceeds'),
            ];

            if ($goods > 0) {
                $lines[] = JournalLine::credit('revenue.sales', Money::ofNaira($goods)->toDecimal(), $sale->member_id, 'Sale proceeds');
            }

            if ($delivery > 0) {
                $lines[] = JournalLine::credit('revenue.delivery', Money::ofNaira($delivery)->toDecimal(), $sale->member_id, 'Delivery fee');
            }

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Sale '.$sale->id,
                lines: $lines,
                idempotencyKey: 'sale:'.$sale->id,
                source: $sale,
                actorId: $actorId,
            ));

            if ($debitPurpose === 'receivable.members') {
                $this->receivables->chargeCreditSale($sale);
            }
        }

        if ($totalCogs > 0) {
            $cogs = Money::ofNaira($totalCogs)->toDecimal();

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Cost of goods sold for sale '.$sale->id,
                lines: [
                    JournalLine::debit('expense.cogs', $cogs),
                    JournalLine::credit('inventory', $cogs),
                ],
                idempotencyKey: 'sale:'.$sale->id.':cogs',
                source: $sale,
                actorId: $actorId,
            ));
        }
    }

    /**
     * Reverse recognised revenue for a returned sale and restock its cost.
     *
     * Delivery income is reversed separately so a full refund does not leave
     * the delivery fee recognised after the customer has been made whole.
     */
    public function recordSaleReturn(
        Sale $sale,
        float $amount,
        float $cogsReturned = 0.0,
        string $refundPurpose = 'cash.bank',
        ?string $returnKey = null,
        float $deliveryReturned = 0.0,
    ): void {
        if (! in_array($refundPurpose, ['cash.bank', 'receivable.members', 'loan.receivable'], true)) {
            throw new InvalidArgumentException('A sale return must refund cash, savings, a member receivable or a loan.');
        }

        if (
            $sale->sale_type === 'CREDIT'
            && ! in_array($sale->payment_status, ['paid', 'partial'], true)
            && $refundPurpose !== 'receivable.members'
        ) {
            throw new InvalidArgumentException('Unpaid credit sale returns must be applied against the member receivable.');
        }

        $actorId = auth('admin')->id() ?? auth()->id();
        $key = 'sale.return:'.$sale->id.':'.($returnKey ?? 'full');
        $memberId = $sale->member_id;

        if ($amount > 0) {
            $delivery = min($amount, max(0.0, $deliveryReturned));
            $goods = round($amount - $delivery, 2);

            $lines = [];

            if ($goods > 0) {
                $lines[] = JournalLine::debit('revenue.sales', Money::ofNaira($goods)->toDecimal(), $memberId, 'Sale return');
            }

            if ($delivery > 0) {
                $lines[] = JournalLine::debit('revenue.delivery', Money::ofNaira($delivery)->toDecimal(), $memberId, 'Delivery refund');
            }

            $lines[] = JournalLine::credit($refundPurpose, Money::ofNaira($amount)->toDecimal(), $memberId, 'Sale return');

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Sale return for sale '.$sale->id,
                lines: $lines,
                idempotencyKey: $key,
                source: $sale,
                actorId: $actorId,
            ));

            if ($refundPurpose === 'receivable.members') {
                $this->receivables->applyReturn($sale, $amount, $key);
            }
        }

        if ($cogsReturned > 0) {
            $cogs = Money::ofNaira($cogsReturned)->toDecimal();

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Inventory return for sale '.$sale->id,
                lines: [
                    JournalLine::debit('inventory', $cogs, memo: 'Sale return'),
                    JournalLine::credit('expense.cogs', $cogs, memo: 'Sale return'),
                ],
                idempotencyKey: $key.':inventory',
                source: $sale,
                actorId: $actorId,
            ));
        }
    }

    /**
     * Clear a member credit receivable when a credit sale is paid.
     */
    public function recordCreditSettlement(SalePayment $payment): void
    {
        $sale = $payment->sale;

        if ($sale->sale_type !== 'CREDIT') {
            return;
        }

        $amount = (float) $payment->amount;

        if ($amount <= 0) {
            return;
        }

        $value = Money::ofNaira($amount)->toDecimal();

        DB::transaction(function () use ($payment, $sale, $value): void {
            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Credit settlement for order '.$sale->order_no,
                lines: [
                    JournalLine::debit('cash.bank', $value, null, 'Credit settlement'),
                    JournalLine::credit('receivable.members', $value, $sale->member_id, 'Credit settlement'),
                ],
                idempotencyKey: 'credit.settlement:'.$payment->id,
                source: $payment,
                actorId: auth('admin')->id() ?? auth()->id(),
            ));

            $this->receivables->applySettlement($payment);
        });
    }

    /**
     * Recognise a direct supplier bill: debit expense and recoverable VAT, credit payables.
     */
    public function recordBillReceived(Invoice $invoice): void
    {
        $amountKobo = $invoice->totalKobo();

        if ($amountKobo <= 0) {
            return;
        }

        $purpose = $invoice->purpose ?: 'expense.admin';

        if ($invoice->bill_type === 'stock' || $purpose === 'inventory') {
            throw new InvalidProcurementStateException('Inventory bills must be matched to a confirmed GRN before posting.');
        }

        if ($invoice->supplier_id === null) {
            throw new InvalidProcurementStateException('A supplier bill must identify its supplier.');
        }

        $taxKobo = $invoice->taxKobo();
        $expenseKobo = $invoice->landedCostKobo() > 0
            ? $invoice->landedCostKobo()
            : $amountKobo - $taxKobo;

        if ($expenseKobo < 0 || $expenseKobo + $taxKobo !== $amountKobo) {
            throw new InvalidProcurementStateException('The supplier bill totals are inconsistent.');
        }

        $lines = [];

        if ($expenseKobo > 0) {
            $lines[] = JournalLine::debit($purpose, Money::ofKobo($expenseKobo)->toDecimal(), memo: 'Bill '.$invoice->reference, supplierId: $invoice->supplier_id);
        }

        if ($taxKobo > 0) {
            $lines[] = JournalLine::debit('tax.input_vat', Money::ofKobo($taxKobo)->toDecimal(), memo: 'Recoverable VAT for bill '.$invoice->reference, supplierId: $invoice->supplier_id);
        }

        $lines[] = JournalLine::credit('payable.suppliers', Money::ofKobo($amountKobo)->toDecimal(), memo: 'Bill '.$invoice->reference, supplierId: $invoice->supplier_id);

        $this->ledger->post(new JournalPayload(
            date: $invoice->issue_date ?? now(),
            memo: 'Supplier bill '.$invoice->reference,
            lines: $lines,
            idempotencyKey: 'supplier.bill.posted:'.$invoice->id,
            source: $invoice,
            actorId: $invoice->posted_by ?? auth('admin')->id() ?? auth()->id(),
        ));
    }

    public function recordInvoiceVariance(Invoice $invoice): ?JournalEntry
    {
        if ($invoice->bill_type !== 'stock') {
            throw new InvalidProcurementStateException('Only matched stock invoices can post a purchase variance.');
        }

        $matchedLandedKobo = 0;
        $matchedTaxKobo = 0;

        foreach ($invoice->grnAllocations as $allocation) {
            $matchedLandedKobo += JournalLine::toKobo((string) $allocation->allocated_subtotal)
                + JournalLine::toKobo((string) $allocation->allocated_nonrecoverable_tax)
                + JournalLine::toKobo((string) $allocation->allocated_freight);
            $matchedTaxKobo += JournalLine::toKobo((string) $allocation->allocated_tax);
        }

        $landedVarianceKobo = $invoice->landedCostKobo() - $matchedLandedKobo;
        $taxVarianceKobo = $invoice->taxKobo() - $matchedTaxKobo;
        $totalVarianceKobo = $landedVarianceKobo + $taxVarianceKobo;

        if ($totalVarianceKobo !== $invoice->varianceKobo()) {
            throw new InvalidProcurementStateException('The supplier invoice variance does not match its GRN allocations.');
        }

        if ($landedVarianceKobo === 0 && $taxVarianceKobo === 0) {
            return null;
        }

        $lines = [];

        if ($landedVarianceKobo !== 0) {
            $lines[] = $landedVarianceKobo > 0
                ? JournalLine::debit('expense.purchase_variance', Money::ofKobo($landedVarianceKobo)->toDecimal(), memo: 'Purchase price variance for '.$invoice->reference, supplierId: $invoice->supplier_id)
                : JournalLine::credit('expense.purchase_variance', Money::ofKobo(abs($landedVarianceKobo))->toDecimal(), memo: 'Purchase price variance for '.$invoice->reference, supplierId: $invoice->supplier_id);
        }

        if ($taxVarianceKobo !== 0) {
            $lines[] = $taxVarianceKobo > 0
                ? JournalLine::debit('tax.input_vat', Money::ofKobo($taxVarianceKobo)->toDecimal(), memo: 'VAT variance for '.$invoice->reference, supplierId: $invoice->supplier_id)
                : JournalLine::credit('tax.input_vat', Money::ofKobo(abs($taxVarianceKobo))->toDecimal(), memo: 'VAT variance for '.$invoice->reference, supplierId: $invoice->supplier_id);
        }

        if ($totalVarianceKobo !== 0) {
            $lines[] = $totalVarianceKobo > 0
                ? JournalLine::credit('payable.suppliers', Money::ofKobo($totalVarianceKobo)->toDecimal(), memo: 'Invoice true-up '.$invoice->reference, supplierId: $invoice->supplier_id)
                : JournalLine::debit('payable.suppliers', Money::ofKobo(abs($totalVarianceKobo))->toDecimal(), memo: 'Invoice true-up '.$invoice->reference, supplierId: $invoice->supplier_id);
        }

        return $this->ledger->post(new JournalPayload(
            date: $invoice->issue_date ?? now(),
            memo: 'Supplier invoice variance '.$invoice->reference,
            lines: $lines,
            idempotencyKey: 'supplier.invoice.variance:'.$invoice->id,
            source: $invoice,
            actorId: $invoice->posted_by ?? auth('admin')->id() ?? auth()->id(),
        ));
    }

    public function recordSupplierAdvancePrepayment(SupplierAdvance $advance): JournalEntry
    {
        $amountKobo = $advance->amountKobo();

        if ($amountKobo <= 0 || $advance->status !== 'paid') {
            throw new InvalidProcurementStateException('Only paid supplier advances can be posted.');
        }

        $value = Money::ofKobo($amountKobo)->toDecimal();

        return $this->ledger->post(new JournalPayload(
            date: $advance->payment_date,
            memo: 'Supplier advance '.$advance->advance_number,
            lines: [
                JournalLine::debit('advance.suppliers', $value, memo: 'Prepayment '.$advance->advance_number, supplierId: $advance->supplier_id),
                JournalLine::credit($this->paymentPurpose($advance->account_id), $value, memo: 'Prepayment '.$advance->advance_number, supplierId: $advance->supplier_id),
            ],
            idempotencyKey: 'supplier.advance.prepayment:'.$advance->id,
            source: $advance,
            actorId: $advance->approved_by,
        ));
    }

    public function recordSupplierAdvanceApplication(SupplierAdvanceApplication $application): JournalEntry
    {
        $amountKobo = $application->amountKobo();

        if ($amountKobo <= 0) {
            throw new InvalidProcurementStateException('An advance application must be greater than zero.');
        }

        $value = Money::ofKobo($amountKobo)->toDecimal();

        return $this->ledger->post(new JournalPayload(
            date: $application->created_at,
            memo: 'Supplier advance application '.$application->application_number,
            lines: [
                JournalLine::debit('payable.suppliers', $value, memo: 'Apply '.$application->application_number, supplierId: $application->advance->supplier_id),
                JournalLine::credit('advance.suppliers', $value, memo: 'Apply '.$application->application_number, supplierId: $application->advance->supplier_id),
            ],
            idempotencyKey: 'supplier.advance.application:'.$application->id,
            source: $application,
            actorId: $application->created_by,
        ));
    }

    public function recordSupplierAdvanceRefund(SupplierAdvanceTransaction $transaction): JournalEntry
    {
        $amountKobo = $transaction->amountKobo();

        if ($amountKobo <= 0 || $transaction->type !== 'refund' || $transaction->account_id === null) {
            throw new InvalidProcurementStateException('The supplier advance refund is incomplete.');
        }

        $value = Money::ofKobo($amountKobo)->toDecimal();

        return $this->ledger->post(new JournalPayload(
            date: $transaction->created_at,
            memo: 'Supplier advance refund '.$transaction->id,
            lines: [
                JournalLine::debit($this->paymentPurpose($transaction->account_id), $value, memo: 'Advance refund', supplierId: $transaction->supplier_id),
                JournalLine::credit('advance.suppliers', $value, memo: 'Advance refund', supplierId: $transaction->supplier_id),
            ],
            idempotencyKey: 'supplier.advance.refund:'.$transaction->id,
            source: $transaction,
            actorId: $transaction->created_by,
        ));
    }

    public function recordSupplierCreditApproval(SupplierCredit $credit): JournalEntry
    {
        $amountKobo = $credit->amountKobo();

        if ($amountKobo <= 0 || $credit->status !== 'approved') {
            throw new InvalidProcurementStateException('Only approved supplier credits can be posted.');
        }

        $vatKobo = $credit->items->sum(fn (SupplierCreditItem $item): int => $item->vatKobo());
        $inventoryKobo = $credit->items->sum(fn (SupplierCreditItem $item): int => $item->inventoryKobo());
        $varianceKobo = $amountKobo - $vatKobo - $inventoryKobo;
        $value = Money::ofKobo($amountKobo)->toDecimal();
        $lines = [JournalLine::debit('advance.suppliers', $value, memo: 'Supplier credit '.$credit->credit_number, supplierId: $credit->supplier_id)];

        if ($inventoryKobo > 0) {
            $lines[] = JournalLine::credit('inventory', Money::ofKobo($inventoryKobo)->toDecimal(), memo: 'Returned inventory', supplierId: $credit->supplier_id);
        }

        if ($vatKobo > 0) {
            $lines[] = JournalLine::credit('tax.input_vat', Money::ofKobo($vatKobo)->toDecimal(), memo: 'Supplier credit VAT', supplierId: $credit->supplier_id);
        }

        if ($varianceKobo > 0) {
            $lines[] = JournalLine::credit('expense.purchase_variance', Money::ofKobo($varianceKobo)->toDecimal(), memo: 'Supplier price credit', supplierId: $credit->supplier_id);
        } elseif ($varianceKobo < 0) {
            $lines[] = JournalLine::debit('expense.purchase_variance', Money::ofKobo(abs($varianceKobo))->toDecimal(), memo: 'Return cost true-up', supplierId: $credit->supplier_id);
        }

        return $this->ledger->post(new JournalPayload(
            date: $credit->credit_date,
            memo: 'Supplier credit '.$credit->credit_number,
            lines: $lines,
            idempotencyKey: 'supplier.credit.approved:'.$credit->id,
            source: $credit,
            actorId: $credit->approved_by,
        ));
    }

    public function recordSupplierCreditApplication(SupplierCreditApplication $application): JournalEntry
    {
        $amountKobo = $application->amountKobo();

        if ($amountKobo <= 0) {
            throw new InvalidProcurementStateException('A supplier credit application must be greater than zero.');
        }

        $value = Money::ofKobo($amountKobo)->toDecimal();

        return $this->ledger->post(new JournalPayload(
            date: $application->created_at,
            memo: 'Supplier credit application '.$application->application_number,
            lines: [
                JournalLine::debit('payable.suppliers', $value, memo: 'Apply '.$application->application_number, supplierId: $application->supplier_id),
                JournalLine::credit('advance.suppliers', $value, memo: 'Apply '.$application->application_number, supplierId: $application->supplier_id),
            ],
            idempotencyKey: 'supplier.credit.applied:'.$application->id,
            source: $application,
            actorId: $application->created_by,
        ));
    }

    public function recordSupplierCreditRefund(SupplierCreditTransaction $transaction): JournalEntry
    {
        $amountKobo = $transaction->amountKobo();

        if ($amountKobo <= 0 || $transaction->type !== 'refund' || $transaction->account_id === null) {
            throw new InvalidProcurementStateException('The supplier credit refund is incomplete.');
        }

        $value = Money::ofKobo($amountKobo)->toDecimal();

        return $this->ledger->post(new JournalPayload(
            date: $transaction->created_at,
            memo: 'Supplier credit refund '.$transaction->id,
            lines: [
                JournalLine::debit($this->paymentPurpose($transaction->account_id), $value, memo: 'Supplier credit refund', supplierId: $transaction->supplier_id),
                JournalLine::credit('advance.suppliers', $value, memo: 'Supplier credit refund', supplierId: $transaction->supplier_id),
            ],
            idempotencyKey: 'supplier.credit.refunded:'.$transaction->id,
            source: $transaction,
            actorId: $transaction->created_by,
        ));
    }

    private function paymentPurpose(string $accountId, string $context = 'Supplier credit refunds'): string
    {
        $purpose = $this->mappings->purposeForAccount($accountId);
        $this->mappings->resolve($purpose);

        if (! in_array($purpose, (array) config('procurement.payment_account_purposes'), true)) {
            throw new InvalidProcurementStateException($context.' must use a mapped bank or cash account.');
        }

        return $purpose;
    }

    /**
     * Debit supplier payables (or an expense purpose), credit the paying account.
     */
    public function recordPaymentVoucher(PaymentVoucher $voucher): void
    {
        $amountKobo = JournalLine::toKobo((string) $voucher->amount);

        if ($amountKobo <= 0) {
            return;
        }

        if ($voucher->status !== PaymentVoucherStatus::Paid->value) {
            throw new InvalidProcurementStateException('Only paid vouchers can be posted to the ledger.');
        }

        $paidFromPurpose = $this->mappings->purposeForAccount($voucher->account_id);

        if (! in_array($paidFromPurpose, (array) config('procurement.payment_account_purposes'), true)) {
            throw new InvalidProcurementStateException('Payment vouchers must be paid from a mapped bank or cash account.');
        }

        $value = Money::ofKobo($amountKobo)->toDecimal();
        $isExpense = $voucher->expense_purpose !== null;

        if ($isExpense && $voucher->supplier_id !== null) {
            throw new InvalidProcurementStateException('An expense voucher cannot also settle a supplier payable.');
        }

        if (! $isExpense && $voucher->supplier_id === null) {
            throw new InvalidProcurementStateException('A supplier payment must identify its supplier.');
        }

        $this->ledger->post(new JournalPayload(
            date: $voucher->paid_at ?? now(),
            memo: 'Payment voucher '.$voucher->voucher_number,
            lines: [
                JournalLine::debit($isExpense ? $voucher->expense_purpose : 'payable.suppliers', $value, supplierId: $voucher->supplier_id),
                JournalLine::credit($paidFromPurpose, $value, supplierId: $voucher->supplier_id),
            ],
            idempotencyKey: ($isExpense ? 'voucher.expense:' : 'supplier.payment:').$voucher->id,
            source: $voucher,
            actorId: auth('admin')->id() ?? auth()->id(),
        ));
    }

    public function recordSupplierPayment(PaymentVoucher $voucher, User $actor, string $idempotencyKey): JournalEntry
    {
        if ($voucher->status !== PaymentVoucherStatus::Paid->value || $voucher->supplier_id === null || $voucher->expense_purpose !== null) {
            throw new InvalidProcurementStateException('Only confirmed supplier payments can be posted.');
        }

        if ($voucher->amountKobo() <= 0 || $voucher->netKobo() + $voucher->whtKobo() !== $voucher->amountKobo()) {
            throw new InvalidProcurementStateException('The supplier payment gross, net cash, and withholding totals do not reconcile.');
        }

        $paidFromPurpose = $this->paymentPurpose($voucher->account_id, 'Payment vouchers');
        $gross = Money::ofKobo($voucher->amountKobo())->toDecimal();
        $lines = [JournalLine::debit('payable.suppliers', $gross, supplierId: $voucher->supplier_id)];

        if ($voucher->netKobo() > 0) {
            $lines[] = JournalLine::credit($paidFromPurpose, Money::ofKobo($voucher->netKobo())->toDecimal(), supplierId: $voucher->supplier_id);
        }

        if ($voucher->whtKobo() > 0) {
            $lines[] = JournalLine::credit('tax.supplier_wht_payable', Money::ofKobo($voucher->whtKobo())->toDecimal(), supplierId: $voucher->supplier_id);
        }

        return $this->ledger->post(new JournalPayload(
            date: $voucher->paid_at ?? now(),
            memo: 'Supplier payment '.$voucher->voucher_number,
            lines: $lines,
            idempotencyKey: $idempotencyKey,
            source: $voucher,
            actorId: $actor->id,
        ));
    }

    public function recordSupplierPaymentReversal(PaymentVoucher $voucher, User $actor, string $idempotencyKey): JournalEntry
    {
        if ($voucher->status !== PaymentVoucherStatus::Paid->value || $voucher->journal_entry_id === null || $voucher->supplier_id === null) {
            throw new InvalidProcurementStateException('Only confirmed supplier payments can be reversed.');
        }

        $paidFromPurpose = $this->paymentPurpose($voucher->account_id, 'Payment vouchers');
        $lines = [JournalLine::credit('payable.suppliers', Money::ofKobo($voucher->amountKobo())->toDecimal(), supplierId: $voucher->supplier_id)];

        if ($voucher->netKobo() > 0) {
            $lines[] = JournalLine::debit($paidFromPurpose, Money::ofKobo($voucher->netKobo())->toDecimal(), supplierId: $voucher->supplier_id);
        }

        if ($voucher->whtKobo() > 0) {
            $lines[] = JournalLine::debit('tax.supplier_wht_payable', Money::ofKobo($voucher->whtKobo())->toDecimal(), supplierId: $voucher->supplier_id);
        }

        return $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Supplier payment reversal '.$voucher->voucher_number,
            lines: $lines,
            idempotencyKey: $idempotencyKey,
            source: $voucher,
            actorId: $actor->id,
        ));
    }

    public function recordSupplierWhtRemittance(SupplierWhtRemittance $remittance, User $actor): JournalEntry
    {
        if ($remittance->amountKobo() <= 0) {
            throw new InvalidProcurementStateException('A withholding tax remittance must be greater than zero.');
        }

        $paidFromPurpose = $this->paymentPurpose($remittance->account_id, 'WHT remittances');

        return $this->ledger->post(new JournalPayload(
            date: $remittance->remitted_at ?? now(),
            memo: 'Supplier WHT remittance '.$remittance->remittance_number,
            lines: [
                JournalLine::debit('tax.supplier_wht_payable', Money::ofKobo($remittance->amountKobo())->toDecimal(), supplierId: $remittance->supplier_id),
                JournalLine::credit($paidFromPurpose, Money::ofKobo($remittance->amountKobo())->toDecimal(), supplierId: $remittance->supplier_id),
            ],
            idempotencyKey: 'supplier.wht.remitted:'.$remittance->id,
            source: $remittance,
            actorId: $actor->id,
        ));
    }
}
