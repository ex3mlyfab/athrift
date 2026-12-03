<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PaymentVoucherStatus;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\SupplierPaymentAllocation;
use App\Models\SupplierPaymentAttempt;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierPaymentService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly AccountMappingResolver $mappings,
        private readonly SupplierPayableService $payables,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PaymentVoucher
    {
        $this->authorize($actor, 'accounting.supplier-payments.prepare');

        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->requestHash($data);
        $amountKobo = JournalLine::toKobo((string) $data['amount']);

        if ($amountKobo <= 0) {
            throw new InvalidProcurementStateException('A supplier payment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($data, $actor, $idempotencyKey, $requestHash, $amountKobo): PaymentVoucher {
            $existing = PaymentVoucher::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                $this->assertReplay($existing, $requestHash, 'supplier payment');

                return $existing;
            }

            $supplier = $this->lockSupplier((string) $data['supplier_id']);
            $existing = PaymentVoucher::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing, $requestHash, 'supplier payment');

                return $existing;
            }

            $this->lockCashAccount((string) $data['account_id']);
            $allocations = $this->validatedAllocations($data, $supplier, $amountKobo);
            $whtRate = $this->whtRate($data, $supplier);
            $whtKobo = 0;

            foreach ($allocations as $allocation) {
                $whtKobo += $this->withholdingKobo($allocation['amount_kobo'], $whtRate);
            }

            $voucher = PaymentVoucher::create([
                'voucher_number' => 'SP-'.strtoupper(Str::random(10)),
                'supplier_id' => $supplier->id,
                'account_id' => $data['account_id'],
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'wht_rate' => $this->rateDecimal($whtRate),
                'wht_total' => Money::ofKobo($whtKobo)->toDecimal(),
                'net_total' => Money::ofKobo($amountKobo - $whtKobo)->toDecimal(),
                'currency' => 'NGN',
                'description' => (string) $data['description'],
                'payment_method' => (string) $data['payment_method'],
                'payment_reference' => $this->nullableString($data['payment_reference'] ?? null),
                'payment_date' => $data['payment_date'],
                'status' => PaymentVoucherStatus::Draft->value,
                'prepared_by' => $actor->id,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
            ]);

            foreach ($allocations as $allocation) {
                SupplierPaymentAllocation::create([
                    'payment_voucher_id' => $voucher->id,
                    'supplier_payable_id' => $allocation['supplier_payable_id'],
                    'amount' => Money::ofKobo($allocation['amount_kobo'])->toDecimal(),
                    'wht_amount' => Money::ofKobo($this->withholdingKobo($allocation['amount_kobo'], $whtRate))->toDecimal(),
                    'idempotency_key' => 'supplier.payment.allocation:'.$voucher->id.':'.$allocation['supplier_payable_id'],
                    'created_at' => now(),
                ]);
            }

            $this->audit($voucher, $actor, 'supplier.payment.prepared', [
                'gross_kobo' => $amountKobo,
                'wht_kobo' => $whtKobo,
                'net_kobo' => $amountKobo - $whtKobo,
            ]);

            return $voucher;
        });
    }

    public function submit(PaymentVoucher $voucher, User $actor): PaymentVoucher
    {
        $this->authorize($actor, 'accounting.supplier-payments.prepare');

        return DB::transaction(function () use ($voucher, $actor): PaymentVoucher {
            $this->lockSupplier($voucher->supplier_id);
            $locked = PaymentVoucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentVoucherStatus::Draft->value) {
                throw new InvalidProcurementStateException('Only draft supplier payments can be submitted.');
            }

            $locked->update([
                'status' => PaymentVoucherStatus::PendingApproval->value,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            $this->audit($locked, $actor, 'supplier.payment.submitted');

            return $locked;
        });
    }

    public function approve(PaymentVoucher $voucher, User $actor): PaymentVoucher
    {
        $this->authorize($actor, 'accounting.supplier-payments.approve');

        return DB::transaction(function () use ($voucher, $actor): PaymentVoucher {
            $this->lockSupplier($voucher->supplier_id);
            $locked = PaymentVoucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentVoucherStatus::PendingApproval->value) {
                throw new InvalidProcurementStateException('Only submitted supplier payments can be approved.');
            }

            if ($locked->prepared_by === $actor->id || $locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('A different administrator must approve the supplier payment.');
            }

            $this->lockCashAccount($locked->account_id);
            $this->assertAllocationCapacity($locked);
            $locked->update([
                'status' => PaymentVoucherStatus::Approved->value,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);
            $this->audit($locked, $actor, 'supplier.payment.approved', [
                'wht_rate' => $locked->wht_rate,
                'wht_kobo' => $locked->whtKobo(),
                'net_kobo' => $locked->netKobo(),
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function confirm(PaymentVoucher $voucher, array $data, User $actor): PaymentVoucher
    {
        $this->authorize($actor, 'accounting.supplier-payments.confirm');
        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->confirmationHash($data);

        return DB::transaction(function () use ($voucher, $data, $actor, $idempotencyKey, $requestHash): PaymentVoucher {
            $existingAttempt = SupplierPaymentAttempt::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existingAttempt !== null) {
                $this->assertAttemptReplay($existingAttempt, $voucher, 'confirm', $requestHash, 'successful');

                return $voucher->fresh(['attempts', 'journalEntry']);
            }

            $this->lockSupplier($voucher->supplier_id);
            $locked = PaymentVoucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $existingAttempt = $this->lockAttempt($idempotencyKey);

            if ($existingAttempt !== null) {
                $this->assertAttemptReplay($existingAttempt, $locked, 'confirm', $requestHash, 'successful');

                return $locked->fresh(['attempts', 'journalEntry']);
            }

            if (! in_array($locked->status, [PaymentVoucherStatus::Approved->value, PaymentVoucherStatus::Failed->value], true)) {
                throw new InvalidProcurementStateException('Only approved supplier payments with no successful confirmation can be confirmed.');
            }

            if ($locked->prepared_by === $actor->id || $locked->approved_by === $actor->id || $locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('A third administrator must confirm the supplier payment.');
            }

            $this->lockCashAccount($locked->account_id);
            $this->assertAllocationCapacity($locked);
            $reference = $this->nullableString($data['payment_reference'] ?? null) ?? $locked->payment_reference;

            if ($locked->payment_method === 'bank_transfer' && $reference === null) {
                throw new InvalidProcurementStateException('A bank transfer requires a payment reference.');
            }

            $paidAt = isset($data['paid_at']) ? Carbon::createFromTimestamp(Carbon::parse((string) $data['paid_at'])->getTimestamp()) : Carbon::now();
            $attemptId = (string) Str::ulid();
            $locked->status = PaymentVoucherStatus::Paid->value;
            $locked->payment_reference = $reference;
            $locked->paid_at = $paidAt;
            $journal = $this->accounting->recordSupplierPayment($locked, $actor, 'supplier.payment.confirm:'.$attemptId);
            $this->payables->settlePaymentAllocations($locked, $actor, $journal);
            $locked->update([
                'status' => PaymentVoucherStatus::Paid->value,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
                'paid_at' => $paidAt,
                'payment_reference' => $reference,
                'journal_entry_id' => $journal->id,
            ]);
            $this->recordAttempt($locked, $actor, 'confirm', $idempotencyKey, $requestHash, 'successful', $reference, null, $journal, $attemptId);
            $this->audit($locked, $actor, 'supplier.payment.confirmed', [
                'journal_entry_id' => $journal->id,
                'gross_kobo' => $locked->amountKobo(),
                'net_kobo' => $locked->netKobo(),
                'wht_kobo' => $locked->whtKobo(),
            ]);

            return $locked->fresh(['attempts', 'journalEntry']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function fail(PaymentVoucher $voucher, array $data, User $actor): PaymentVoucher
    {
        $this->authorize($actor, 'accounting.supplier-payments.confirm');
        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->failureHash($data);

        return DB::transaction(function () use ($voucher, $data, $actor, $idempotencyKey, $requestHash): PaymentVoucher {
            $existingAttempt = SupplierPaymentAttempt::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existingAttempt !== null) {
                $this->assertAttemptReplay($existingAttempt, $voucher, 'confirm', $requestHash, 'failed');

                return $voucher->fresh('attempts');
            }

            $this->lockSupplier($voucher->supplier_id);
            $locked = PaymentVoucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $existingAttempt = $this->lockAttempt($idempotencyKey);

            if ($existingAttempt !== null) {
                $this->assertAttemptReplay($existingAttempt, $locked, 'confirm', $requestHash, 'failed');

                return $locked->fresh('attempts');
            }

            if (! in_array($locked->status, [PaymentVoucherStatus::Approved->value, PaymentVoucherStatus::Failed->value], true)) {
                throw new InvalidProcurementStateException('Only an unpaid approved supplier payment can record a failed attempt.');
            }

            if ($locked->prepared_by === $actor->id || $locked->approved_by === $actor->id || $locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('A third administrator must record the payment attempt.');
            }

            $reference = $this->nullableString($data['payment_reference'] ?? null) ?? $locked->payment_reference;

            if ($locked->payment_method === 'bank_transfer' && $reference === null) {
                throw new InvalidProcurementStateException('A bank transfer attempt requires a payment reference.');
            }

            $locked->update([
                'status' => PaymentVoucherStatus::Failed->value,
                'payment_reference' => $reference,
            ]);
            $this->recordAttempt($locked, $actor, 'confirm', $idempotencyKey, $requestHash, 'failed', $reference, (string) $data['failure_reason']);
            $this->audit($locked, $actor, 'supplier.payment.failed', [
                'payment_reference' => $reference,
                'failure_reason' => $data['failure_reason'],
            ]);

            return $locked->fresh('attempts');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function reverse(PaymentVoucher $voucher, array $data, User $actor): PaymentVoucher
    {
        $this->authorize($actor, 'accounting.supplier-payments.reverse');
        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->reversalHash($data);

        return DB::transaction(function () use ($voucher, $data, $actor, $idempotencyKey, $requestHash): PaymentVoucher {
            $existingAttempt = SupplierPaymentAttempt::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existingAttempt !== null) {
                $this->assertAttemptReplay($existingAttempt, $voucher, 'reverse', $requestHash, 'successful');

                return $voucher->fresh(['attempts', 'reversalJournalEntry']);
            }

            $this->lockSupplier($voucher->supplier_id, allowBlocked: true);
            $locked = PaymentVoucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $existingAttempt = $this->lockAttempt($idempotencyKey);

            if ($existingAttempt !== null) {
                $this->assertAttemptReplay($existingAttempt, $locked, 'reverse', $requestHash, 'successful');

                return $locked->fresh(['attempts', 'reversalJournalEntry']);
            }

            if ($locked->status !== PaymentVoucherStatus::Paid->value || $locked->journal_entry_id === null) {
                throw new InvalidProcurementStateException('Only confirmed supplier payments can be reversed.');
            }

            if (in_array($actor->id, [$locked->prepared_by, $locked->approved_by, $locked->confirmed_by, $locked->submitted_by], true)) {
                throw new InvalidProcurementStateException('An administrator outside the preparation and approval chain must reverse the payment.');
            }

            $allocations = $locked->paymentAllocations()->whereNull('reversal_of_id')->lockForUpdate()->get();

            if ($allocations->isEmpty()) {
                throw new InvalidProcurementStateException('The supplier payment has no allocations to reverse.');
            }

            foreach ($allocations as $allocation) {
                if ($allocation->whtRemittanceItems()->exists()) {
                    throw new InvalidProcurementStateException('A supplier payment with remitted withholding tax cannot be reversed.');
                }
            }

            $attemptId = (string) Str::ulid();
            $journal = $this->accounting->recordSupplierPaymentReversal($locked, $actor, 'supplier.payment.reverse:'.$attemptId);
            $this->payables->reversePaymentAllocations($locked, $actor, $journal);

            foreach ($allocations as $allocation) {
                SupplierPaymentAllocation::create([
                    'payment_voucher_id' => $locked->id,
                    'supplier_payable_id' => $allocation->supplier_payable_id,
                    'amount' => '-'.Money::ofKobo($allocation->amountKobo())->toDecimal(),
                    'wht_amount' => '-'.Money::ofKobo($allocation->whtKobo())->toDecimal(),
                    'reversal_of_id' => $allocation->id,
                    'idempotency_key' => 'supplier.payment.allocation.reversal:'.$attemptId.':'.$allocation->id,
                    'created_at' => now(),
                ]);
            }

            $locked->update([
                'status' => PaymentVoucherStatus::Reversed->value,
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
                'reversal_reason' => (string) $data['reason'],
                'reversal_journal_entry_id' => $journal->id,
            ]);
            $this->recordAttempt($locked, $actor, 'reverse', $idempotencyKey, $requestHash, 'successful', $locked->payment_reference, null, $journal, $attemptId);
            $this->audit($locked, $actor, 'supplier.payment.reversed', [
                'journal_entry_id' => $journal->id,
                'reason' => $data['reason'],
            ]);

            return $locked->fresh(['attempts', 'reversalJournalEntry']);
        });
    }

    /**
     * @return Collection<int, SupplierPayable>
     */
    public function openPayables(string $supplierId): Collection
    {
        return SupplierPayable::query()
            ->where('supplier_id', $supplierId)
            ->open()
            ->with('source')
            ->orderBy('due_date')
            ->orderBy('document_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{supplier_payable_id: string, amount_kobo: int}>
     */
    private function validatedAllocations(array $data, Supplier $supplier, int $amountKobo): array
    {
        $lines = [];
        $totalKobo = 0;

        foreach ((array) $data['allocations'] as $line) {
            $payableId = (string) $line['supplier_payable_id'];
            $lineKobo = JournalLine::toKobo((string) $line['amount']);

            if (isset($lines[$payableId])) {
                throw new InvalidProcurementStateException('A supplier payable may appear only once in a payment.');
            }

            if ($lineKobo <= 0) {
                throw new InvalidProcurementStateException('Every supplier payment allocation must be greater than zero.');
            }

            $lines[$payableId] = [
                'supplier_payable_id' => $payableId,
                'amount_kobo' => $lineKobo,
            ];
            $totalKobo += $lineKobo;
        }

        if ($lines === [] || $totalKobo !== $amountKobo) {
            throw new InvalidProcurementStateException('The payment allocations must reconcile exactly to the gross payment amount.');
        }

        $payables = SupplierPayable::query()
            ->whereKey(array_keys($lines))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($lines as $payableId => $line) {
            $payable = $payables->get($payableId);

            if ($payable === null || $payable->supplier_id !== $supplier->id || ! in_array($payable->status, ['open', 'partially_settled'], true)) {
                throw new InvalidProcurementStateException('An allocated supplier payable is unavailable for payment.');
            }

            if ($line['amount_kobo'] > $payable->outstandingKobo()) {
                throw new InvalidProcurementStateException('The payment exceeds an allocated payable outstanding balance.');
            }
        }

        ksort($lines);

        return array_values($lines);
    }

    private function assertAllocationCapacity(PaymentVoucher $voucher): void
    {
        if ($voucher->supplier_id === null) {
            throw new InvalidProcurementStateException('A supplier payment must identify its supplier.');
        }

        $allocations = $voucher->paymentAllocations()->whereNull('reversal_of_id')->orderBy('supplier_payable_id')->get();
        $payables = SupplierPayable::query()
            ->whereKey($allocations->pluck('supplier_payable_id')->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($allocations->sum(fn (SupplierPaymentAllocation $allocation): int => $allocation->amountKobo()) !== $voucher->amountKobo()) {
            throw new InvalidProcurementStateException('The payment allocations do not reconcile to the gross amount.');
        }

        foreach ($allocations as $allocation) {
            $payable = $payables->get($allocation->supplier_payable_id);

            if ($payable === null || $payable->supplier_id !== $voucher->supplier_id || ! in_array($payable->status, ['open', 'partially_settled'], true)) {
                throw new InvalidProcurementStateException('An allocated supplier payable is no longer available for payment.');
            }

            if ($allocation->amountKobo() > $payable->outstandingKobo()) {
                throw new InvalidProcurementStateException('The payment exceeds an allocated payable outstanding balance.');
            }
        }
    }

    private function lockSupplier(?string $supplierId, bool $allowBlocked = false): Supplier
    {
        if ($supplierId === null) {
            throw new InvalidProcurementStateException('A supplier payment must identify its supplier.');
        }

        $supplier = Supplier::query()->whereKey($supplierId)->lockForUpdate()->firstOrFail();

        if (! $allowBlocked && $supplier->status === 'blocked') {
            throw new InvalidProcurementStateException('Blocked suppliers cannot receive new payments.');
        }

        return $supplier;
    }

    private function lockCashAccount(string $accountId): Account
    {
        $account = Account::query()->whereKey($accountId)->where('is_active', true)->where('is_postable', true)->lockForUpdate()->firstOrFail();
        $purpose = $this->mappings->purposeForAccount($account->id);
        $this->mappings->resolve($purpose);

        if (! in_array($purpose, (array) config('procurement.payment_account_purposes'), true)) {
            throw new InvalidProcurementStateException('Supplier payments must use a mapped bank or cash account.');
        }

        return $account;
    }

    /** @param array<string, mixed> $data */
    private function whtRate(array $data, Supplier $supplier): int
    {
        $rate = $data['wht_rate'] ?? null;
        $value = is_string($rate) && $rate !== ''
            ? $rate
            : (string) $supplier->default_wht_rate;
        $units = $this->rateUnits($value);

        if ($units < 0 || $units > 1_000_000) {
            throw new InvalidProcurementStateException('The withholding tax rate must be between zero and one hundred percent.');
        }

        return $units;
    }

    private function rateUnits(string $value): int
    {
        if (preg_match('/^(\d+)(?:\.(\d{1,4}))?$/', trim($value), $matches) !== 1) {
            throw new InvalidProcurementStateException('The withholding tax rate is invalid.');
        }

        return (int) $matches[1] * 1_000_000 + (int) str_pad($matches[2] ?? '', 4, '0') * 100;
    }

    private function rateDecimal(int $units): string
    {
        $rate = intdiv($units, 100);

        return intdiv($rate, 10_000).'.'.str_pad((string) ($rate % 10_000), 4, '0', STR_PAD_LEFT);
    }

    private function withholdingKobo(int $amountKobo, int $rateUnits): int
    {
        if ($rateUnits === 0) {
            return 0;
        }

        $whole = intdiv($amountKobo, 1_000_000) * $rateUnits;
        $remainder = intdiv((($amountKobo % 1_000_000) * $rateUnits) + 500_000, 1_000_000);

        return min($amountKobo, $whole + $remainder);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestHash(array $data): string
    {
        $allocations = array_map(static fn (array $line): array => [
            'supplier_payable_id' => $line['supplier_payable_id'],
            'amount_kobo' => JournalLine::toKobo((string) $line['amount']),
        ], (array) $data['allocations']);
        usort($allocations, static fn (array $left, array $right): int => $left['supplier_payable_id'] <=> $right['supplier_payable_id']);

        return hash('sha256', json_encode([
            'supplier_id' => $data['supplier_id'],
            'account_id' => $data['account_id'],
            'payment_method' => $data['payment_method'],
            'payment_reference' => $this->nullableString($data['payment_reference'] ?? null),
            'payment_date' => $data['payment_date'],
            'amount_kobo' => JournalLine::toKobo((string) $data['amount']),
            'wht_rate' => $data['wht_rate'] ?? 'supplier_default',
            'description' => $data['description'],
            'allocations' => $allocations,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function confirmationHash(array $data): string
    {
        return hash('sha256', json_encode([
            'payment_reference' => $this->nullableString($data['payment_reference'] ?? null),
            'paid_at' => isset($data['paid_at']) ? Carbon::parse((string) $data['paid_at'])->toDateTimeString() : null,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function failureHash(array $data): string
    {
        return hash('sha256', json_encode([
            'payment_reference' => $this->nullableString($data['payment_reference'] ?? null),
            'failure_reason' => $data['failure_reason'],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function reversalHash(array $data): string
    {
        return hash('sha256', json_encode(['reason' => $data['reason']], JSON_THROW_ON_ERROR));
    }

    private function recordAttempt(
        PaymentVoucher $voucher,
        User $actor,
        string $type,
        string $idempotencyKey,
        string $requestHash,
        string $status,
        ?string $reference,
        ?string $failureReason,
        ?JournalEntry $journal = null,
        ?string $attemptId = null,
    ): void {
        $attemptNumber = (int) SupplierPaymentAttempt::query()->where('payment_voucher_id', $voucher->id)->max('attempt_number') + 1;
        $attributes = [
            'payment_voucher_id' => $voucher->id,
            'attempt_type' => $type,
            'attempt_number' => $attemptNumber,
            'idempotency_key' => $idempotencyKey,
            'request_hash' => $requestHash,
            'status' => $status,
            'payment_reference' => $reference,
            'failure_reason' => $failureReason,
            'created_by' => $actor->id,
            'journal_entry_id' => $journal?->id,
            'created_at' => now(),
        ];

        if ($attemptId !== null) {
            SupplierPaymentAttempt::forceCreate(['id' => $attemptId, ...$attributes]);

            return;
        }

        SupplierPaymentAttempt::create($attributes);
    }

    private function assertReplay(PaymentVoucher $voucher, string $requestHash, string $subject): void
    {
        if ($voucher->supplier_id === null || $voucher->request_hash === null || ! hash_equals($voucher->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different '.$subject.'.');
        }
    }

    private function lockAttempt(string $idempotencyKey): ?SupplierPaymentAttempt
    {
        return SupplierPaymentAttempt::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
    }

    private function assertAttemptReplay(SupplierPaymentAttempt $attempt, PaymentVoucher $voucher, string $type, string $requestHash, string $status): void
    {
        if ($attempt->payment_voucher_id !== $voucher->id || $attempt->attempt_type !== $type || $attempt->status !== $status || ! hash_equals($attempt->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('The payment attempt key was already used for a different request.');
        }
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->isAdmin() || ! $actor->can($permission)) {
            throw new InvalidProcurementStateException('You are not authorised to perform this supplier payment action.');
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function audit(PaymentVoucher $voucher, User $actor, string $action, array $values = []): void
    {
        ActivityLog::create([
            'actor_id' => $actor->id,
            'actor_type' => 'admin',
            'action' => $action,
            'subject_type' => PaymentVoucher::class,
            'subject_id' => $voucher->id,
            'new_values' => $values,
            'occurred_at' => now(),
        ]);
    }
}
