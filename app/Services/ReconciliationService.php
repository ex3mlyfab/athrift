<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\ProductBatch;
use App\Models\UserSavingsAccount;

/**
 * Compares subledger balances with their general-ledger control accounts.
 *
 * Every value is compared in integer kobo so decimal casts cannot create
 * phantom differences.
 */
class ReconciliationService
{
    public const MODULES = ['savings', 'loans', 'inventory', 'dividends'];

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AccountMappingResolver $mappings,
        private readonly LoanServicingService $loans,
    ) {}

    /**
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    public function check(?string $module = null): array
    {
        $rows = [];

        if ($module === null || $module === 'savings') {
            $rows = [...$rows, ...$this->checkSavings()];
        }

        if ($module === null || $module === 'loans') {
            $rows = [...$rows, ...$this->checkLoans()];
        }

        if ($module === null || $module === 'inventory') {
            $rows = [...$rows, ...$this->checkInventory()];
        }

        if ($module === null || $module === 'dividends') {
            $rows = [...$rows, ...$this->checkDividends()];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, string>>  $mismatches
     */
    public function record(array $mismatches): void
    {
        foreach ($mismatches as $mismatch) {
            ActivityLog::create([
                'actor_type' => 'system',
                'action' => 'reconciliation.mismatch',
                'new_values' => $mismatch,
                'metadata' => ['module' => $mismatch['module']],
                'occurred_at' => now(),
            ]);
        }
    }

    /**
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkSavings(): array
    {
        $accountId = $this->mappings->resolve('savings.control')->id;

        /** @var array<string, int> $expected */
        $expected = UserSavingsAccount::query()
            ->selectRaw('user_id, SUM(balance) as total')
            ->groupBy('user_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->user_id => $this->kobo((string) $row->total)])
            ->all();

        /** @var array<string, int> $actual */
        $actual = LedgerLine::query()
            ->posted()
            ->where('account_id', $accountId)
            ->whereNotNull('member_id')
            ->selectRaw("member_id, SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END) as balance")
            ->groupBy('member_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->member_id => $this->kobo((string) $row->balance)])
            ->all();

        $rows = [];

        foreach (array_unique([...array_keys($expected), ...array_keys($actual)]) as $memberId) {
            $expectedKobo = $expected[$memberId] ?? 0;
            $actualKobo = $actual[$memberId] ?? 0;

            if ($expectedKobo !== $actualKobo) {
                $rows[] = $this->row(
                    'savings',
                    'member:'.$memberId,
                    $expectedKobo,
                    $actualKobo,
                    'Savings account balance differs from the savings.control subledger for this member.',
                );
            }
        }

        return $rows;
    }

    /**
     * Compares the principal-only loan receivable control against outstanding principal.
     *
     * `loans.balance` includes interest, while `loan.receivable` tracks principal,
     * so outstanding principal is the correct domain-side figure.
     *
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkLoans(): array
    {
        $actualKobo = $this->kobo($this->ledger->balance('loan.receivable'));

        $expectedKobo = 0;

        Loan::query()
            ->whereIn('status', ['active', 'defaulted'])
            ->get()
            ->each(function (Loan $loan) use (&$expectedKobo): void {
                $expectedKobo += $this->kobo((string) $this->loans->outstandingPrincipal($loan));
            });

        if ($expectedKobo === $actualKobo) {
            return [];
        }

        return [$this->row(
            'loans',
            'control',
            $expectedKobo,
            $actualKobo,
            'Outstanding loan principal differs from the loan.receivable control balance.',
        )];
    }

    /**
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkInventory(): array
    {
        $expectedKobo = 0;

        ProductBatch::query()
            ->where('quantity_current', '>', 0)
            ->get()
            ->each(function (ProductBatch $batch) use (&$expectedKobo): void {
                $expectedKobo += (int) round((float) $batch->quantity_current * (float) $batch->unit_cost * 100);
            });

        $actualKobo = $this->kobo($this->ledger->balance('inventory'));

        if ($expectedKobo === $actualKobo) {
            return [];
        }

        return [$this->row(
            'inventory',
            'control',
            $expectedKobo,
            $actualKobo,
            'Batch quantity at cost differs from the inventory control balance.',
        )];
    }

    /**
     * No dividend register exists yet; any payable balance is unsubstantiated.
     *
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkDividends(): array
    {
        $actualKobo = $this->kobo($this->ledger->balance('dividend.payable'));

        if ($actualKobo === 0) {
            return [];
        }

        return [$this->row(
            'dividends',
            'control',
            0,
            $actualKobo,
            'Dividends payable has a balance but no dividend register substantiates it.',
        )];
    }

    /**
     * @return array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}
     */
    private function row(string $module, string $subject, int $expectedKobo, int $actualKobo, string $message): array
    {
        return [
            'module' => $module,
            'subject' => $subject,
            'expected' => $this->naira($expectedKobo),
            'actual' => $this->naira($actualKobo),
            'difference' => $this->naira($actualKobo - $expectedKobo),
            'message' => $message,
        ];
    }

    private function kobo(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function naira(int $kobo): string
    {
        return number_format($kobo / 100, 2, '.', '');
    }
}
