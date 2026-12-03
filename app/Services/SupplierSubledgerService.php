<?php

namespace App\Services;

use App\Accounting\JournalLine;
use App\Enums\PaymentVoucherStatus;
use App\Models\JournalEntry;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierAdvanceTransaction;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierCreditTransaction;
use App\Models\SupplierPayable;
use App\Models\SupplierPayableAdjustment;
use App\Models\SupplierPaymentAllocation;
use App\Models\SupplierWhtRemittanceItem;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SupplierSubledgerService
{
    /**
     * @return Collection<int, array{supplier_id: string, document_type: string, document_number: string, document_date: string, due_date: string, outstanding_kobo: int}>
     */
    public function payablesAsOf(CarbonInterface $asOf, ?string $supplierId = null): Collection
    {
        $date = CarbonImmutable::instance($asOf)->toDateString();
        $payables = SupplierPayable::query()
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)->whereDate('transaction_date', '<=', $date))
            ->get(['id', 'supplier_id', 'document_type', 'document_number', 'document_date', 'due_date', 'original_amount']);

        if ($payables->isEmpty()) {
            return new Collection;
        }

        /** @var array<string, array{supplier_id: string, document_type: string, document_number: string, document_date: string, due_date: string, outstanding_kobo: int}> $balances */
        $balances = $payables->mapWithKeys(fn (SupplierPayable $payable): array => [
            $payable->id => [
                'supplier_id' => $payable->supplier_id,
                'document_type' => $payable->document_type,
                'document_number' => $payable->document_number,
                'document_date' => $payable->document_date->toDateString(),
                'due_date' => $payable->due_date->toDateString(),
                'outstanding_kobo' => $payable->originalKobo(),
            ],
        ])->all();
        $payableIds = array_keys($balances);

        $adjustments = SupplierPayableAdjustment::query()
            ->whereIn('supplier_payable_id', $payableIds)
            ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)->whereDate('transaction_date', '<=', $date))
            ->selectRaw('supplier_payable_id, SUM(CASE WHEN direction = \'credit\' THEN amount ELSE -amount END) as movement')
            ->groupBy('supplier_payable_id')
            ->toBase()
            ->get();

        foreach ($adjustments as $adjustment) {
            $balances[$adjustment->supplier_payable_id]['outstanding_kobo'] += $this->kobo((string) $adjustment->movement);
        }

        $allocations = $this->paymentAllocationsAsOf($payableIds, $date)
            ->selectRaw('supplier_payable_id, SUM(amount) as movement')
            ->groupBy('supplier_payable_id')
            ->toBase()
            ->get();

        foreach ($allocations as $allocation) {
            $balances[$allocation->supplier_payable_id]['outstanding_kobo'] -= $this->kobo((string) $allocation->movement);
        }

        foreach ([SupplierAdvanceApplication::class, SupplierCreditApplication::class] as $model) {
            $applications = $model::query()
                ->whereIn('supplier_payable_id', $payableIds)
                ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)->whereDate('transaction_date', '<=', $date))
                ->selectRaw('supplier_payable_id, SUM(amount) as movement')
                ->groupBy('supplier_payable_id')
                ->toBase()
                ->get();

            foreach ($applications as $application) {
                $balances[$application->supplier_payable_id]['outstanding_kobo'] -= $this->kobo((string) $application->movement);
            }
        }

        /** @var Collection<int, array{supplier_id: string, document_type: string, document_number: string, document_date: string, due_date: string, outstanding_kobo: int}> $rows */
        $rows = collect($balances)->filter(fn (array $balance): bool => $balance['outstanding_kobo'] !== 0)->values();

        return $rows;
    }

    /**
     * @return Collection<int, array{supplier_id: string, outstanding_kobo: int}>
     */
    public function payableBalances(CarbonInterface $asOf, ?string $supplierId = null): Collection
    {
        return $this->payablesAsOf($asOf, $supplierId)
            ->groupBy('supplier_id')
            ->map(fn (Collection $rows): array => [
                'supplier_id' => (string) $rows->first()['supplier_id'],
                'outstanding_kobo' => (int) $rows->sum('outstanding_kobo'),
            ])
            ->values();
    }

    /**
     * @return Collection<int, array{supplier_id: string, balance_kobo: int}>
     */
    public function advanceBalances(CarbonInterface $asOf, ?string $supplierId = null): Collection
    {
        $date = CarbonImmutable::instance($asOf)->toDateString();
        $balances = [];

        foreach ([SupplierAdvanceTransaction::class, SupplierCreditTransaction::class] as $model) {
            $rows = $model::query()
                ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
                ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)->whereDate('transaction_date', '<=', $date))
                ->selectRaw("supplier_id, SUM(CASE WHEN direction = 'debit' THEN amount ELSE -amount END) as balance")
                ->groupBy('supplier_id')
                ->toBase()
                ->get();

            foreach ($rows as $row) {
                $balances[$row->supplier_id] = ($balances[$row->supplier_id] ?? 0) + $this->kobo((string) $row->balance);
            }
        }

        /** @var Collection<int, array{supplier_id: string, balance_kobo: int}> $rows */
        $rows = collect($balances)
            ->map(fn (int $balance, string $id): array => ['supplier_id' => $id, 'balance_kobo' => $balance])
            ->values();

        return $rows;
    }

    /**
     * @return Collection<int, array{supplier_id: string, balance_kobo: int}>
     */
    public function whtBalances(CarbonInterface $asOf, ?string $supplierId = null): Collection
    {
        $date = CarbonImmutable::instance($asOf)->toDateString();
        $end = CarbonImmutable::instance($asOf)->endOfDay();
        $balances = [];

        $withheld = $this->paymentAllocationsAsOf(null, $date, $supplierId)
            ->join('payment_vouchers', 'payment_vouchers.id', '=', 'supplier_payment_allocations.payment_voucher_id')
            ->selectRaw('payment_vouchers.supplier_id, SUM(supplier_payment_allocations.wht_amount) as balance')
            ->groupBy('payment_vouchers.supplier_id')
            ->toBase()
            ->get();

        foreach ($withheld as $row) {
            $balances[$row->supplier_id] = ($balances[$row->supplier_id] ?? 0) + $this->kobo((string) $row->balance);
        }

        $remitted = SupplierWhtRemittanceItem::query()
            ->when($supplierId !== null, fn ($query) => $query->whereHas('remittance', fn ($remittances) => $remittances->where('supplier_id', $supplierId)))
            ->join('supplier_wht_remittances', 'supplier_wht_remittances.id', '=', 'supplier_wht_remittance_items.supplier_wht_remittance_id')
            ->whereHas('remittance.journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES)->whereDate('transaction_date', '<=', $date))
            ->selectRaw('supplier_wht_remittances.supplier_id, SUM(supplier_wht_remittance_items.amount) as balance')
            ->groupBy('supplier_wht_remittances.supplier_id')
            ->toBase()
            ->get();

        foreach ($remitted as $row) {
            $balances[$row->supplier_id] = ($balances[$row->supplier_id] ?? 0) - $this->kobo((string) $row->balance);
        }

        /** @var Collection<int, array{supplier_id: string, balance_kobo: int}> $rows */
        $rows = collect($balances)
            ->map(fn (int $balance, string $id): array => ['supplier_id' => $id, 'balance_kobo' => $balance])
            ->filter(fn (array $row): bool => $row['balance_kobo'] !== 0)
            ->values();

        return $rows;
    }

    public function decimal(int $kobo): string
    {
        return Money::ofKobo($kobo)->toDecimal();
    }

    /**
     * @param  list<string>|null  $payableIds
     * @return Builder<SupplierPaymentAllocation>
     */
    private function paymentAllocationsAsOf(?array $payableIds, string $date, ?string $supplierId = null): Builder
    {
        $end = CarbonImmutable::parse($date)->endOfDay();

        return SupplierPaymentAllocation::query()
            ->when($payableIds !== null, fn ($query) => $query->whereIn('supplier_payable_id', $payableIds))
            ->when($supplierId !== null, fn ($query) => $query->whereHas('paymentVoucher', fn ($vouchers) => $vouchers->where('supplier_id', $supplierId)))
            ->where(function ($query) use ($date, $end): void {
                $query->whereNull('reversal_of_id')
                    ->whereHas('paymentVoucher', fn ($vouchers) => $vouchers
                        ->whereIn('status', [PaymentVoucherStatus::Paid->value, PaymentVoucherStatus::Reversed->value])
                        ->whereDate('paid_at', '<=', $date));

                $query->orWhere(fn ($reversals) => $reversals
                    ->whereNotNull('reversal_of_id')
                    ->whereDate('supplier_payment_allocations.created_at', '<=', $end));
            });
    }

    private function kobo(string $amount): int
    {
        return JournalLine::toKobo($amount);
    }
}
