<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\JournalLine;
use App\Enums\PurchaseOrderStatus;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ProcurementReportService
{
    public function __construct(
        private readonly SupplierSubledgerService $subledger,
        private readonly SupplierReconciliationService $reconciliation,
        private readonly AccountMappingResolver $mappings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(CarbonInterface $asOf): array
    {
        $aging = $this->apAging($asOf);
        $advances = $this->subledger->advanceBalances($asOf);
        $wht = $this->subledger->whtBalances($asOf);
        $commitments = $this->commitments($asOf);
        $exceptions = $this->matchExceptions('1970-01-01', $asOf->toDateString());

        return [
            'as_of' => $asOf->toDateString(),
            'accounts_payable' => $this->decimal($aging['total_kobo']),
            'overdue_accounts_payable' => $this->decimal($aging['totals']['1_30'] + $aging['totals']['31_60'] + $aging['totals']['61_90'] + $aging['totals']['over_90']),
            'supplier_advances' => $this->decimal((int) $advances->sum('balance_kobo')),
            'unremitted_wht' => $this->decimal((int) $wht->sum('balance_kobo')),
            'open_commitments' => $this->decimal($commitments['total_kobo']),
            'match_exceptions' => count($exceptions['rows']),
            'reconciliation_balanced' => $this->reconciliation->report($asOf)['balanced'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function apAging(CarbonInterface $asOf, ?string $supplierId = null): array
    {
        $buckets = ['current' => 0, '1_30' => 0, '31_60' => 0, '61_90' => 0, 'over_90' => 0];
        $payables = $this->subledger->payablesAsOf($asOf, $supplierId);
        $suppliers = Supplier::query()->whereKey($payables->pluck('supplier_id'))->pluck('name', 'id');
        $rows = [];

        foreach ($payables as $payable) {
            $due = CarbonImmutable::parse($payable['due_date']);
            $days = (int) $due->diffInDays(CarbonImmutable::instance($asOf)->startOfDay(), false);
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => '1_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => 'over_90',
            };
            $buckets[$bucket] += $payable['outstanding_kobo'];
            $rows[] = [
                ...$payable,
                'supplier_name' => $suppliers[$payable['supplier_id']] ?? 'Unregistered supplier',
                'bucket' => $bucket,
                'days_overdue' => max(0, $days),
                'outstanding' => $this->decimal($payable['outstanding_kobo']),
            ];
        }

        usort($rows, fn (array $left, array $right): int => [$left['due_date'], $left['document_number']] <=> [$right['due_date'], $right['document_number']]);

        return [
            'as_of' => $asOf->toDateString(),
            'rows' => $rows,
            'totals' => array_map(fn (int $kobo): string => $this->decimal($kobo), $buckets),
            'total_kobo' => array_sum($buckets),
            'total' => $this->decimal(array_sum($buckets)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function commitments(CarbonInterface $asOf, ?string $supplierId = null): array
    {
        $date = $asOf->toDateString();
        $orders = PurchaseOrder::query()
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->whereDate('order_date', '<=', $date)
            ->with(['supplier:id,code,name', 'items'])
            ->orderBy('expected_date')
            ->get();
        $itemIds = $orders->flatMap(fn (PurchaseOrder $order): array => $order->items->pluck('id')->all())->all();
        $received = GoodsReceivedNoteItem::query()
            ->whereIn('purchase_order_item_id', $itemIds)
            ->whereHas('goodsReceivedNote', fn ($query) => $query->where('status', 'confirmed')->whereDate('received_date', '<=', $date))
            ->selectRaw('purchase_order_item_id, SUM(accepted_quantity) as quantity')
            ->groupBy('purchase_order_item_id')
            ->pluck('quantity', 'purchase_order_item_id');
        $rows = [];
        $totalKobo = 0;

        foreach ($orders as $order) {
            $commitmentKobo = 0;

            foreach ($order->items as $item) {
                $remaining = max(0, $item->quantity - (int) ($received[$item->id] ?? 0));
                $commitmentKobo += $this->portion(JournalLine::toKobo((string) $item->line_total), $item->quantity, $remaining);
            }

            if ($commitmentKobo <= 0) {
                continue;
            }

            $totalKobo += $commitmentKobo;
            $rows[] = [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'supplier_id' => $order->supplier_id,
                'supplier_name' => $order->supplier->name,
                'status' => $order->status,
                'order_date' => $order->order_date->toDateString(),
                'expected_date' => $order->expected_date?->toDateString(),
                'ordered_total' => $this->decimal($order->totalKobo()),
                'commitment' => $this->decimal($commitmentKobo),
                'commitment_kobo' => $commitmentKobo,
            ];
        }

        return [
            'as_of' => $date,
            'rows' => $rows,
            'total' => $this->decimal($totalKobo),
            'total_kobo' => $totalKobo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function matchExceptions(?string $startDate, ?string $endDate, ?string $supplierId = null): array
    {
        [$start, $end] = $this->period($startDate, $endDate);
        $invoices = Invoice::query()
            ->supplierBills()
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereBetween('issue_date', [$start, $end])
            ->whereIn('status', ['pending_match', 'approved', 'posted', 'disputed'])
            ->where(function ($query): void {
                $query->whereIn('variance_status', ['variance', 'overridden'])
                    ->orWhere('status', 'disputed');
            })
            ->with('supplier:id,code,name')
            ->orderBy('issue_date')
            ->get();
        $rows = $invoices->map(fn (Invoice $invoice): array => [
            'id' => $invoice->id,
            'reference' => $invoice->reference,
            'supplier_invoice_number' => $invoice->supplier_invoice_number,
            'supplier_id' => $invoice->supplier_id,
            'supplier_name' => $invoice->supplier->name,
            'issue_date' => $invoice->issue_date->toDateString(),
            'status' => $invoice->status,
            'variance_status' => $invoice->variance_status,
            'amount' => $this->decimal($invoice->totalKobo()),
            'matched' => $this->decimal($invoice->matchedGrnKobo()),
            'variance' => $this->decimal($invoice->varianceKobo()),
            'exception' => $invoice->status === 'disputed' ? 'Disputed invoice' : ($invoice->variance_status === 'overridden' ? 'Approved variance override' : 'Match variance awaiting approval'),
        ])->all();

        return ['period' => ['start' => $start, 'end' => $end], 'rows' => $rows, 'count' => count($rows)];
    }

    /**
     * @return array<string, mixed>
     */
    public function spend(?string $startDate, ?string $endDate, ?string $supplierId = null): array
    {
        [$start, $end] = $this->period($startDate, $endDate);
        $invoices = Invoice::query()
            ->supplierBills()
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->where('status', 'posted')
            ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)
                ->whereDate('transaction_date', '>=', $start)
                ->whereDate('transaction_date', '<=', $end))
            ->with('supplier:id,code,name')
            ->get();
        $rows = $invoices->groupBy('supplier_id')->map(function (Collection $items): array {
            $supplier = $items->first()->supplier;

            return [
                'supplier_id' => $supplier->id,
                'supplier_code' => $supplier->code,
                'supplier_name' => $supplier->name,
                'invoice_count' => $items->count(),
                'spend' => $this->decimal((int) $items->sum(fn (Invoice $invoice): int => $invoice->totalKobo())),
            ];
        })->sortByDesc('spend')->values()->all();

        return [
            'period' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'total' => $this->decimal((int) $invoices->sum(fn (Invoice $invoice): int => $invoice->totalKobo())),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function variance(?string $startDate, ?string $endDate, ?string $supplierId = null): array
    {
        [$start, $end] = $this->period($startDate, $endDate);
        $invoices = Invoice::query()
            ->supplierBills()
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->where('status', 'posted')
            ->where('variance_amount', '!=', 0)
            ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)
                ->whereDate('transaction_date', '>=', $start)
                ->whereDate('transaction_date', '<=', $end))
            ->with('supplier:id,code,name')
            ->orderBy('issue_date')
            ->get();
        $rows = $invoices->map(fn (Invoice $invoice): array => [
            'id' => $invoice->id,
            'reference' => $invoice->reference,
            'supplier_id' => $invoice->supplier_id,
            'supplier_name' => $invoice->supplier->name,
            'issue_date' => $invoice->issue_date->toDateString(),
            'variance_status' => $invoice->variance_status,
            'variance' => $this->decimal($invoice->varianceKobo()),
            'variance_kobo' => $invoice->varianceKobo(),
        ])->all();
        $signedKobo = $invoices->sum(fn (Invoice $invoice): int => $invoice->varianceKobo());
        $absoluteKobo = $invoices->sum(fn (Invoice $invoice): int => abs($invoice->varianceKobo()));

        return [
            'period' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'signed_total' => $this->decimal($signedKobo),
            'absolute_total' => $this->decimal($absoluteKobo),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statement(Supplier $supplier, string $from, string $to): array
    {
        $account = $this->mappings->resolve('payable.suppliers');
        $opening = $this->statementBalance($account->id, $supplier->id, null, CarbonImmutable::parse($from)->subDay()->toDateString());
        $lines = LedgerLine::query()
            ->posted()
            ->where('account_id', $account->id)
            ->where('supplier_id', $supplier->id)
            ->whereHas('journalEntry', fn ($query) => $query
                ->whereDate('transaction_date', '>=', $from)
                ->whereDate('transaction_date', '<=', $to))
            ->with('journalEntry:id,reference,description,transaction_date,source_type,source_id,status')
            ->orderByDesc('recorded_at')
            ->get();
        $running = $opening;
        $entries = [];

        foreach ($lines->reverse() as $line) {
            $kobo = JournalLine::toKobo((string) $line->amount);
            $running += $line->type === 'credit' ? $kobo : -$kobo;
            $entries[] = [
                'date' => $line->journalEntry->transaction_date->toDateString(),
                'reference' => $line->journalEntry->reference,
                'description' => $line->memo ?? $line->journalEntry->description,
                'source_type' => $line->journalEntry->source_type,
                'debit_kobo' => $line->type === 'debit' ? $kobo : 0,
                'credit_kobo' => $line->type === 'credit' ? $kobo : 0,
                'debit' => $this->decimal($line->type === 'debit' ? $kobo : 0),
                'credit' => $this->decimal($line->type === 'credit' ? $kobo : 0),
                'balance_kobo' => $running,
                'balance' => $this->decimal($running),
            ];
        }

        $register = $this->subledger->payableBalances(CarbonImmutable::parse($to)->endOfDay(), $supplier->id)->first();
        $registerKobo = $register['outstanding_kobo'] ?? 0;

        return [
            'period' => ['start' => $from, 'end' => $to],
            'opening_kobo' => $opening,
            'opening' => $this->decimal($opening),
            'closing_kobo' => $running,
            'closing' => $this->decimal($running),
            'register_closing_kobo' => $registerKobo,
            'register_closing' => $this->decimal($registerKobo),
            'difference_kobo' => $running - $registerKobo,
            'entries' => $entries,
        ];
    }

    private function statementBalance(string $accountId, string $supplierId, ?string $from, string $to): int
    {
        $query = LedgerLine::query()
            ->posted()
            ->where('account_id', $accountId)
            ->where('supplier_id', $supplierId)
            ->whereHas('journalEntry', fn ($journal) => $journal->whereDate('transaction_date', '<=', $to));

        if ($from !== null) {
            $query->whereHas('journalEntry', fn ($journal) => $journal->whereDate('transaction_date', '>=', $from));
        }

        return JournalLine::toKobo((string) $query->selectRaw("SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END) as balance")->value('balance'));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function period(?string $startDate, ?string $endDate): array
    {
        $start = $startDate === null ? CarbonImmutable::today()->startOfMonth()->toDateString() : $startDate;
        $end = $endDate === null ? CarbonImmutable::today()->toDateString() : $endDate;

        return [$start, $end];
    }

    private function portion(int $totalKobo, int $quantity, int $portion): int
    {
        if ($quantity <= 0 || $portion <= 0) {
            return 0;
        }

        return intdiv(($totalKobo * $portion) + intdiv($quantity, 2), $quantity);
    }

    private function decimal(int $kobo): string
    {
        return Money::ofKobo($kobo)->toDecimal();
    }
}
