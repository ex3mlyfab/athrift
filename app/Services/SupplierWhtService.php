<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PaymentVoucherStatus;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Supplier;
use App\Models\SupplierPaymentAllocation;
use App\Models\SupplierWhtRemittance;
use App\Models\SupplierWhtRemittanceItem;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierWhtService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly AccountMappingResolver $mappings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function remit(array $data, User $actor): SupplierWhtRemittance
    {
        $this->authorize($actor);
        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->requestHash($data);

        return DB::transaction(function () use ($data, $actor, $idempotencyKey, $requestHash): SupplierWhtRemittance {
            $existing = SupplierWhtRemittance::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                $this->assertReplay($existing, $requestHash);

                return $existing;
            }

            $supplier = Supplier::query()->whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();
            $existing = SupplierWhtRemittance::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing, $requestHash);

                return $existing;
            }

            $this->lockCashAccount((string) $data['account_id']);
            $lines = $this->validatedItems($data, $supplier->id);
            $amountKobo = array_sum($lines);

            if ($amountKobo <= 0) {
                throw new InvalidProcurementStateException('A withholding tax remittance must be greater than zero.');
            }

            $remittance = new SupplierWhtRemittance([
                'remittance_number' => 'WHT-'.strtoupper(Str::random(10)),
                'supplier_id' => $supplier->id,
                'account_id' => $data['account_id'],
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'currency' => 'NGN',
                'reference' => (string) $data['reference'],
                'remitted_at' => $data['remitted_at'],
                'remitted_by' => $actor->id,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'created_at' => now(),
            ]);
            $remittance->id = (string) Str::ulid();
            $journal = $this->accounting->recordSupplierWhtRemittance($remittance, $actor);

            SupplierWhtRemittance::forceCreate([
                'id' => $remittance->id,
                ...$remittance->getAttributes(),
                'journal_entry_id' => $journal->id,
            ]);

            foreach ($lines as $allocationId => $lineKobo) {
                SupplierWhtRemittanceItem::create([
                    'supplier_wht_remittance_id' => $remittance->id,
                    'supplier_payment_allocation_id' => $allocationId,
                    'amount' => Money::ofKobo($lineKobo)->toDecimal(),
                    'created_at' => now(),
                ]);
            }

            ActivityLog::create([
                'actor_id' => $actor->id,
                'actor_type' => 'admin',
                'action' => 'supplier.wht.remitted',
                'subject_type' => SupplierWhtRemittance::class,
                'subject_id' => $remittance->id,
                'new_values' => [
                    'supplier_id' => $supplier->id,
                    'amount_kobo' => $amountKobo,
                    'journal_entry_id' => $journal->id,
                ],
                'occurred_at' => now(),
            ]);

            return SupplierWhtRemittance::query()->with(['supplier', 'account', 'journalEntry', 'items'])->findOrFail($remittance->id);
        });
    }

    /**
     * @return Collection<int, array{id: string, payment_voucher_id: string, voucher_number: string, supplier_id: string, supplier_name: string, payable_id: string, document_number: string, withheld: string, remitted: string, remaining: string}>
     */
    public function outstandingItems(?string $supplierId = null): Collection
    {
        return SupplierPaymentAllocation::query()
            ->whereNull('reversal_of_id')
            ->where('wht_amount', '>', 0)
            ->whereHas('paymentVoucher', fn ($query) => $query->where('status', PaymentVoucherStatus::Paid->value))
            ->when($supplierId !== null, fn ($query) => $query->whereHas('paymentVoucher', fn ($vouchers) => $vouchers->where('supplier_id', $supplierId)))
            ->with([
                'paymentVoucher:id,voucher_number,supplier_id',
                'paymentVoucher.supplier:id,name',
                'supplierPayable:id,document_number',
                'whtRemittanceItems',
            ])
            ->get()
            ->map(function (SupplierPaymentAllocation $allocation): ?array {
                $remittedKobo = $allocation->whtRemittanceItems->sum(fn (SupplierWhtRemittanceItem $item): int => $item->amountKobo());
                $remainingKobo = $allocation->whtKobo() - $remittedKobo;

                if ($remainingKobo <= 0) {
                    return null;
                }

                return [
                    'id' => $allocation->id,
                    'payment_voucher_id' => $allocation->payment_voucher_id,
                    'voucher_number' => $allocation->paymentVoucher->voucher_number,
                    'supplier_id' => $allocation->paymentVoucher->supplier_id,
                    'supplier_name' => $allocation->paymentVoucher->supplier->name,
                    'payable_id' => $allocation->supplier_payable_id,
                    'document_number' => $allocation->supplierPayable->document_number,
                    'withheld' => Money::ofKobo($allocation->whtKobo())->toDecimal(),
                    'remitted' => Money::ofKobo($remittedKobo)->toDecimal(),
                    'remaining' => Money::ofKobo($remainingKobo)->toDecimal(),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private function validatedItems(array $data, string $supplierId): array
    {
        $requested = [];

        foreach ((array) $data['items'] as $item) {
            $allocationId = (string) $item['supplier_payment_allocation_id'];
            $amountKobo = JournalLine::toKobo((string) $item['amount']);

            if (isset($requested[$allocationId]) || $amountKobo <= 0) {
                throw new InvalidProcurementStateException('Each withholding allocation must be remitted once with a positive amount.');
            }

            $requested[$allocationId] = $amountKobo;
        }

        if ($requested === []) {
            throw new InvalidProcurementStateException('Select at least one withholding allocation to remit.');
        }

        ksort($requested);
        $allocations = SupplierPaymentAllocation::query()
            ->whereKey(array_keys($requested))
            ->with('paymentVoucher')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $validated = [];

        foreach ($requested as $allocationId => $amountKobo) {
            $allocation = $allocations->get($allocationId);

            if ($allocation === null || $allocation->amountKobo() <= 0 || $allocation->paymentVoucher->supplier_id !== $supplierId || $allocation->paymentVoucher->status !== PaymentVoucherStatus::Paid->value) {
                throw new InvalidProcurementStateException('A selected withholding allocation is unavailable for remittance.');
            }

            $remittedKobo = JournalLine::toKobo((string) $allocation->whtRemittanceItems()->sum('amount'));
            $remainingKobo = $allocation->whtKobo() - $remittedKobo;

            if ($amountKobo > $remainingKobo) {
                throw new InvalidProcurementStateException('The remittance exceeds the withholding available on a payment allocation.');
            }

            $validated[$allocationId] = $amountKobo;
        }

        return $validated;
    }

    private function assertReplay(SupplierWhtRemittance $remittance, string $requestHash): void
    {
        if (! hash_equals($remittance->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different withholding tax remittance.');
        }
    }

    private function lockCashAccount(string $accountId): Account
    {
        $account = Account::query()->whereKey($accountId)->where('is_active', true)->where('is_postable', true)->lockForUpdate()->firstOrFail();
        $purpose = $this->mappings->purposeForAccount($account->id);
        $this->mappings->resolve($purpose);

        if (! in_array($purpose, (array) config('procurement.payment_account_purposes'), true)) {
            throw new InvalidProcurementStateException('Withholding tax remittances must use a mapped bank or cash account.');
        }

        return $account;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestHash(array $data): string
    {
        $items = array_map(static fn (array $item): array => [
            'supplier_payment_allocation_id' => $item['supplier_payment_allocation_id'],
            'amount_kobo' => JournalLine::toKobo((string) $item['amount']),
        ], (array) $data['items']);
        usort($items, static fn (array $left, array $right): int => $left['supplier_payment_allocation_id'] <=> $right['supplier_payment_allocation_id']);

        return hash('sha256', json_encode([
            'supplier_id' => $data['supplier_id'],
            'account_id' => $data['account_id'],
            'reference' => $data['reference'],
            'remitted_at' => $data['remitted_at'],
            'items' => $items,
        ], JSON_THROW_ON_ERROR));
    }

    private function authorize(User $actor): void
    {
        if (! $actor->isAdmin() || ! $actor->can('accounting.supplier-wht.remit')) {
            throw new InvalidProcurementStateException('You are not authorised to remit supplier withholding tax.');
        }
    }
}
