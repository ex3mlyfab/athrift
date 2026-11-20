<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\GoodsReceivedNote;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\Sale;
use Athrift\Shared\Domain\Money;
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
    ) {}

    /**
     * Debit inventory, credit supplier payables.
     */
    public function recordGRN(GoodsReceivedNote $grn): void
    {
        $total = $grn->items->sum(
            fn ($item): float => (float) $item->quantity * (float) $item->unit_cost
        );

        if ($total <= 0) {
            return;
        }

        $amount = Money::ofNaira($total)->toDecimal();

        $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Goods received from supplier: '.$grn->supplier->name,
            lines: [
                JournalLine::debit('inventory', $amount, memo: 'GRN '.$grn->grn_number),
                JournalLine::credit('payable.suppliers', $amount, memo: 'GRN '.$grn->grn_number),
            ],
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
     */
    public function recordSaleReturn(
        Sale $sale,
        float $amount,
        float $cogsReturned = 0.0,
        string $refundPurpose = 'cash.bank',
        ?string $returnKey = null,
    ): void {
        if (! in_array($refundPurpose, ['cash.bank', 'receivable.members'], true)) {
            throw new InvalidArgumentException('A sale return must refund cash or clear a member receivable.');
        }

        if ($sale->sale_type === 'CREDIT' && $refundPurpose !== 'receivable.members') {
            throw new InvalidArgumentException('Credit sale returns must be applied against the member receivable.');
        }

        $actorId = auth('admin')->id() ?? auth()->id();
        $key = 'sale.return:'.$sale->id.':'.($returnKey ?? 'full');
        $memberId = $sale->member_id;

        if ($amount > 0) {
            $value = Money::ofNaira($amount)->toDecimal();

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Sale return for sale '.$sale->id,
                lines: [
                    JournalLine::debit('revenue.sales', $value, $memberId, 'Sale return'),
                    JournalLine::credit($refundPurpose, $value, $memberId, 'Sale return'),
                ],
                idempotencyKey: $key,
                source: $sale,
                actorId: $actorId,
            ));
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
     * Recognise a supplier bill: debit its expense/inventory purpose, credit payables.
     */
    public function recordBillReceived(Invoice $invoice): void
    {
        $amount = (float) $invoice->amount;

        if ($amount <= 0) {
            return;
        }

        $purpose = $invoice->purpose ?: 'expense.admin';
        $value = Money::ofNaira($amount)->toDecimal();

        $this->ledger->post(new JournalPayload(
            date: $invoice->issue_date ?? now(),
            memo: 'Supplier bill '.$invoice->reference,
            lines: [
                JournalLine::debit($purpose, $value, memo: 'Bill '.$invoice->reference),
                JournalLine::credit('payable.suppliers', $value, memo: 'Bill '.$invoice->reference),
            ],
            idempotencyKey: 'bill.received:'.$invoice->id,
            source: $invoice,
            actorId: auth('admin')->id() ?? auth()->id(),
        ));
    }

    /**
     * Debit supplier payables (or an expense purpose), credit the paying account.
     */
    public function recordPaymentVoucher(PaymentVoucher $voucher): void
    {
        $amount = (float) $voucher->amount;

        if ($amount <= 0) {
            return;
        }

        $paidFromPurpose = $this->mappings->purposeForAccount($voucher->account_id);
        $value = Money::ofNaira($amount)->toDecimal();
        $isExpense = $voucher->expense_purpose !== null;

        $this->ledger->post(new JournalPayload(
            date: $voucher->paid_at ?? now(),
            memo: 'Payment voucher '.$voucher->voucher_number,
            lines: [
                JournalLine::debit($isExpense ? $voucher->expense_purpose : 'payable.suppliers', $value),
                JournalLine::credit($paidFromPurpose, $value),
            ],
            idempotencyKey: ($isExpense ? 'voucher.expense:' : 'supplier.payment:').$voucher->id,
            source: $voucher,
            actorId: auth('admin')->id() ?? auth()->id(),
        ));
    }
}
