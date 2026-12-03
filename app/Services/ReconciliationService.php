<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
use App\Models\DividendAllocation;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\MemberReceivable;
use App\Models\MembershipExitRequest;
use App\Models\ProductBatch;
use App\Models\ShareTransaction;
use App\Models\UserSavingsAccount;
use Carbon\CarbonInterface;

/**
 * Compares subledger balances with their general-ledger control accounts.
 *
 * Every value is compared in integer kobo so decimal casts cannot create
 * phantom differences.
 */
class ReconciliationService
{
    public const MODULES = ['savings', 'loans', 'inventory', 'dividends', 'shares', 'exits', 'receivables', 'suppliers', 'supplier_advances', 'supplier_wht'];

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AccountMappingResolver $mappings,
        private readonly LoanServicingService $loans,
        private readonly SupplierReconciliationService $supplierReconciliation,
    ) {}

    /**
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    public function check(?string $module = null, ?CarbonInterface $asOf = null): array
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

        if ($module === null || $module === 'shares') {
            $rows = [...$rows, ...$this->checkShares()];
        }

        if ($module === null || $module === 'exits') {
            $rows = [...$rows, ...$this->checkExits()];
        }

        if ($module === null || $module === 'receivables') {
            $rows = [...$rows, ...$this->checkReceivables()];
        }

        if (in_array($module, ['suppliers', 'supplier_advances', 'supplier_wht', null], true)) {
            foreach ($this->supplierReconciliation->mismatches($asOf ?? today()) as $mismatch) {
                if ($module === null || $mismatch['module'] === $module) {
                    $rows[] = $mismatch;
                }
            }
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
                $expectedKobo += $batch->currentValueKobo();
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
     * Compare the dividend payable control against pending allocations.
     *
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkDividends(): array
    {
        $rows = [];

        $expectedKobo = $this->kobo((string) DividendAllocation::query()
            ->where('status', DividendAllocation::STATUS_PENDING)
            ->sum('amount'));

        $actualKobo = $this->kobo($this->ledger->balance('dividend.payable'));

        if ($expectedKobo !== $actualKobo) {
            $rows[] = $this->row(
                'dividends',
                'control',
                $expectedKobo,
                $actualKobo,
                'Pending dividend allocations differ from the dividend.payable control balance.',
            );
        }

        $expectedWhtKobo = $this->kobo((string) DividendAllocation::query()
            ->where('status', DividendAllocation::STATUS_PAID)
            ->where('wht_amount', '>', 0)
            ->whereHas('dividend', fn ($query) => $query->whereNull('wht_remitted_at'))
            ->sum('wht_amount'));

        $actualWhtKobo = $this->kobo($this->ledger->balance('dividend.wht_payable'));

        if ($expectedWhtKobo !== $actualWhtKobo) {
            $rows[] = $this->row(
                'dividends',
                'wht',
                $expectedWhtKobo,
                $actualWhtKobo,
                'Withheld dividend tax awaiting remittance differs from the dividend.wht_payable control balance.',
            );
        }

        return $rows;
    }

    /**
     * Compare the share capital control against the share register.
     *
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkShares(): array
    {
        $purchasedKobo = $this->kobo((string) ShareTransaction::query()
            ->where('type', ShareTransaction::TYPE_PURCHASE)
            ->sum('amount'));

        $refundedKobo = $this->kobo((string) ShareTransaction::query()
            ->where('type', ShareTransaction::TYPE_REFUND)
            ->sum('amount'));

        $expectedKobo = $purchasedKobo - $refundedKobo;
        $actualKobo = $this->kobo($this->ledger->balance('equity.share_capital'));

        if ($expectedKobo === $actualKobo) {
            return [];
        }

        return [$this->row(
            'shares',
            'control',
            $expectedKobo,
            $actualKobo,
            'Share register purchases net of refunds differ from the equity.share_capital control balance.',
        )];
    }

    /**
     * Compare the members payable control against approved exits not yet paid.
     *
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkExits(): array
    {
        $expectedKobo = 0;

        MembershipExitRequest::query()
            ->where('status', 'approved')
            ->get()
            ->each(function (MembershipExitRequest $request) use (&$expectedKobo): void {
                $expectedKobo += $this->kobo((string) $request->net_payout)
                    + $this->kobo((string) $request->share_refund);
            });

        $actualKobo = $this->kobo($this->ledger->balance('payable.members'));

        if ($expectedKobo === $actualKobo) {
            return [];
        }

        return [$this->row(
            'exits',
            'control',
            $expectedKobo,
            $actualKobo,
            'Approved payouts awaiting transfer differ from the payable.members control balance.',
        )];
    }

    /**
     * Compare each member's open charges with their receivable.members balance.
     *
     * Credit sales, loan fees, uncollected penalties and fines all debit the
     * same control account, so the check nets the whole register per member.
     *
     * @return list<array{module: string, subject: string, expected: string, actual: string, difference: string, message: string}>
     */
    private function checkReceivables(): array
    {
        $accountId = $this->mappings->resolve('receivable.members')->id;

        /** @var array<string, int> $expected */
        $expected = MemberReceivable::query()
            ->selectRaw('user_id, SUM(amount - settled_amount) as total')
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
            ->selectRaw("member_id, SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END) as balance")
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
                    'receivables',
                    'member:'.$memberId,
                    $expectedKobo,
                    $actualKobo,
                    'Open member receivables differ from the receivable.members control balance for this member.',
                );
            }
        }

        return $rows;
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
