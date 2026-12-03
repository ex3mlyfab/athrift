<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\JournalLine;
use App\Models\LedgerLine;
use App\Models\Supplier;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class SupplierReconciliationService
{
    private const PURPOSES = [
        'suppliers' => 'payable.suppliers',
        'supplier_advances' => 'advance.suppliers',
        'supplier_wht' => 'tax.supplier_wht_payable',
    ];

    public function __construct(
        private readonly AccountMappingResolver $mappings,
        private readonly SupplierSubledgerService $subledger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function report(CarbonInterface $asOf, ?string $supplierId = null): array
    {
        $date = CarbonImmutable::instance($asOf)->toDateString();
        $registers = [
            'suppliers' => $this->subledger->payableBalances($asOf, $supplierId)->keyBy('supplier_id'),
            'supplier_advances' => $this->subledger->advanceBalances($asOf, $supplierId)->keyBy('supplier_id'),
            'supplier_wht' => $this->subledger->whtBalances($asOf, $supplierId)->keyBy('supplier_id'),
        ];
        $accounts = [];
        $supplierLedgers = [];
        $unassigned = [];

        foreach (self::PURPOSES as $module => $purpose) {
            $account = $this->mappings->resolve($purpose);
            $registerKobo = (int) $registers[$module]->sum($module === 'suppliers' ? 'outstanding_kobo' : 'balance_kobo');
            $ledgerKobo = $this->ledgerBalance($account->id, $date);
            $differenceKobo = $ledgerKobo - $registerKobo;

            $accounts[$module] = [
                'purpose' => $purpose,
                'account_code' => $account->code,
                'account_name' => $account->name,
                'subledger' => $this->decimal($registerKobo),
                'ledger' => $this->decimal($ledgerKobo),
                'difference' => $this->decimal($differenceKobo),
                'difference_kobo' => $differenceKobo,
                'balanced' => $differenceKobo === 0,
            ];

            $supplierLedgers[$module] = $this->supplierLedgerBalances($account->id, $date, $supplierId);
            $unassigned[$module] = $this->decimal($this->ledgerBalance($account->id, $date, false));
        }

        $supplierIds = [];

        foreach ($registers as $rows) {
            $supplierIds = [...$supplierIds, ...$rows->keys()->all()];
        }

        foreach ($supplierLedgers as $balances) {
            $supplierIds = [...$supplierIds, ...array_keys($balances)];
        }

        if ($supplierId !== null) {
            $supplierIds[] = $supplierId;
        }

        $supplierIds = array_values(array_unique($supplierIds));
        $suppliers = Supplier::query()->whereKey($supplierIds)->get(['id', 'code', 'name'])->keyBy('id');
        $rows = [];

        foreach ($supplierIds as $id) {
            $row = [
                'supplier_id' => $id,
                'supplier_code' => $suppliers->get($id)?->code,
                'supplier_name' => $suppliers->get($id)->name ?? 'Unregistered supplier',
            ];
            $supplierBalanced = true;

            foreach (self::PURPOSES as $module => $purpose) {
                $registerKobo = match ($module) {
                    'suppliers' => $registers['suppliers']->get($id, ['outstanding_kobo' => 0])['outstanding_kobo'],
                    'supplier_advances' => $registers['supplier_advances']->get($id, ['balance_kobo' => 0])['balance_kobo'],
                    'supplier_wht' => $registers['supplier_wht']->get($id, ['balance_kobo' => 0])['balance_kobo'],
                };
                $ledgerKobo = $supplierLedgers[$module][$id] ?? 0;
                $differenceKobo = $ledgerKobo - $registerKobo;
                $row[$module] = [
                    'subledger' => $this->decimal($registerKobo),
                    'ledger' => $this->decimal($ledgerKobo),
                    'difference' => $this->decimal($differenceKobo),
                    'difference_kobo' => $differenceKobo,
                    'balanced' => $differenceKobo === 0,
                ];
                $supplierBalanced = $supplierBalanced && $differenceKobo === 0;
            }

            $row['balanced'] = $supplierBalanced;
            $rows[] = $row;
        }

        return [
            'as_of' => $date,
            'accounts' => $accounts,
            'unassigned' => $unassigned,
            'suppliers' => $rows,
            'balanced' => collect($accounts)->every(fn (array $account): bool => $account['balanced'])
                && collect($rows)->every(fn (array $row): bool => $row['balanced']),
        ];
    }

    /**
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    public function mismatches(CarbonInterface $asOf): array
    {
        $report = $this->report($asOf);
        $rows = [];
        $messages = [
            'suppliers' => 'Outstanding supplier payables differ from the payable.suppliers control account.',
            'supplier_advances' => 'Supplier advance and credit balances differ from the advance.suppliers control account.',
            'supplier_wht' => 'Unremitted supplier withholding tax differs from the tax.supplier_wht_payable control account.',
        ];

        foreach (self::PURPOSES as $module => $purpose) {
            $account = $report['accounts'][$module];

            if (! $account['balanced']) {
                $rows[] = $this->row($module, 'control', $account['subledger'], $account['ledger'], $messages[$module]);
            }
        }

        foreach ($report['suppliers'] as $supplier) {
            foreach (self::PURPOSES as $module => $purpose) {
                $balance = $supplier[$module];

                if (! $balance['balanced']) {
                    $rows[] = $this->row(
                        $module,
                        'supplier:'.$supplier['supplier_id'],
                        $balance['subledger'],
                        $balance['ledger'],
                        $messages[$module].' Supplier: '.$supplier['supplier_name'].'.',
                    );
                }
            }
        }

        return $rows;
    }

    /**
     * @return array<string, int>
     */
    private function supplierLedgerBalances(string $accountId, string $date, ?string $supplierId): array
    {
        $sign = $this->mappings->purposeForAccount($accountId) === 'advance.suppliers' ? 1 : -1;
        $expression = $sign === 1
            ? "SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END)"
            : "SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END)";

        $balances = [];

        foreach (LedgerLine::query()
            ->posted()
            ->where('account_id', $accountId)
            ->whereNotNull('supplier_id')
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereHas('journalEntry', fn ($query) => $query->whereDate('transaction_date', '<=', $date))
            ->selectRaw("supplier_id, {$expression} as balance")
            ->groupBy('supplier_id')
            ->toBase()
            ->get() as $line) {
            $balances[$line->supplier_id] = JournalLine::toKobo((string) $line->balance);
        }

        return $balances;
    }

    private function ledgerBalance(string $accountId, string $date, ?bool $assigned = null): int
    {
        $purpose = $this->mappings->purposeForAccount($accountId);
        $sign = $purpose === 'advance.suppliers' ? 1 : -1;
        $expression = $sign === 1
            ? "SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END)"
            : "SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END)";
        $query = LedgerLine::query()
            ->posted()
            ->where('account_id', $accountId)
            ->whereHas('journalEntry', fn ($query) => $query->whereDate('transaction_date', '<=', $date));

        if ($assigned === true) {
            $query->whereNotNull('supplier_id');
        } elseif ($assigned === false) {
            $query->whereNull('supplier_id');
        }

        return JournalLine::toKobo((string) $query->selectRaw("{$expression} as balance")->value('balance'));
    }

    /**
     * @return array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}
     */
    private function row(string $module, string $subject, string $expected, string $actual, string $message): array
    {
        $difference = JournalLine::toKobo($actual) - JournalLine::toKobo($expected);

        return [
            'module' => $module,
            'subject' => $subject,
            'expected' => $expected,
            'actual' => $actual,
            'difference' => $this->decimal($difference),
            'message' => $message,
        ];
    }

    private function decimal(int $kobo): string
    {
        return Money::ofKobo($kobo)->toDecimal();
    }
}
