<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Supplier;
use App\Models\SupplierAdvance;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierAdvanceTransaction;
use App\Models\SupplierCreditTransaction;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierAdvanceService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly SupplierPayableService $payables,
        private readonly LedgerService $ledger,
        private readonly AccountMappingResolver $mappings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SupplierAdvance
    {
        $this->authorize($actor, 'accounting.supplier-advances.manage');

        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->requestHash($data);
        $amountKobo = JournalLine::toKobo((string) $data['amount']);

        if ($amountKobo <= 0) {
            throw new InvalidProcurementStateException('A supplier advance must be greater than zero.');
        }

        return DB::transaction(function () use ($data, $actor, $idempotencyKey, $requestHash, $amountKobo): SupplierAdvance {
            $existing = SupplierAdvance::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing->request_hash, $requestHash, 'supplier advance');

                return $existing;
            }

            $supplier = Supplier::query()->whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();

            if (! $supplier->isActive()) {
                throw new InvalidProcurementStateException('Only an active supplier can receive a new advance.');
            }

            $this->lockCashAccount($data['account_id']);

            return SupplierAdvance::create([
                'advance_number' => 'ADV-'.strtoupper(Str::random(10)),
                'supplier_id' => $supplier->id,
                'account_id' => $data['account_id'],
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'currency' => 'NGN',
                'payment_date' => $data['payment_date'],
                'description' => $data['description'],
                'supplier_snapshot' => $this->supplierSnapshot($supplier),
                'status' => 'draft',
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'prepared_by' => $actor->id,
            ]);
        });
    }

    public function submit(SupplierAdvance $advance, User $actor): SupplierAdvance
    {
        $this->authorize($actor, 'accounting.supplier-advances.manage');

        return DB::transaction(function () use ($advance, $actor): SupplierAdvance {
            $supplier = Supplier::query()->whereKey($advance->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft') {
                throw new InvalidProcurementStateException('Only draft supplier advances can be submitted.');
            }

            $locked->update([
                'status' => 'pending_approval',
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            $this->audit($supplier, $locked, 'supplier.advance.submitted', $actor);

            return $locked;
        });
    }

    public function approve(SupplierAdvance $advance, User $actor): SupplierAdvance
    {
        $this->authorize($actor, 'accounting.supplier-advances.approve');

        return DB::transaction(function () use ($advance, $actor): SupplierAdvance {
            $supplier = Supplier::query()->whereKey($advance->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending_approval') {
                throw new InvalidProcurementStateException('Only submitted supplier advances can be approved.');
            }

            if ($locked->prepared_by === $actor->id || $locked->submitted_by === $actor->id) {
                throw new InvalidProcurementStateException('A different administrator must approve the supplier advance.');
            }

            $this->lockCashAccount($locked->account_id);
            $locked->update([
                'status' => 'paid',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);
            $journal = $this->accounting->recordSupplierAdvancePrepayment($locked);
            $locked->update(['journal_entry_id' => $journal->id]);
            SupplierAdvanceTransaction::create([
                'supplier_advance_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'prepayment',
                'direction' => 'debit',
                'amount' => $locked->amount,
                'balance_after' => $locked->amount,
                'account_id' => $locked->account_id,
                'journal_entry_id' => $journal->id,
                'idempotency_key' => 'supplier.advance.prepayment:'.$locked->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $this->audit($supplier, $locked, 'supplier.advance.approved', $actor, ['journal_entry_id' => $journal->id]);

            return $locked;
        });
    }

    public function cancel(SupplierAdvance $advance, User $actor, string $reason): SupplierAdvance
    {
        $this->authorize($actor, 'accounting.supplier-advances.manage');

        if (trim($reason) === '') {
            throw new InvalidProcurementStateException('A cancellation reason is required.');
        }

        return DB::transaction(function () use ($advance, $actor, $reason): SupplierAdvance {
            $supplier = Supplier::query()->whereKey($advance->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['draft', 'pending_approval'], true)) {
                throw new InvalidProcurementStateException('Only an unapproved supplier advance can be cancelled.');
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->audit($supplier, $locked, 'supplier.advance.cancelled', $actor, ['reason' => $reason]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(SupplierAdvance $advance, array $data, User $actor): SupplierAdvanceApplication
    {
        $this->authorize($actor, 'accounting.supplier-advances.apply');

        return DB::transaction(function () use ($advance, $data, $actor): SupplierAdvanceApplication {
            $idempotencyKey = (string) $data['idempotency_key'];
            $requestHash = $this->requestHash($data, $advance->id);
            $existing = SupplierAdvanceApplication::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing->request_hash, $requestHash, 'advance application');

                return $existing;
            }

            Supplier::query()->whereKey($advance->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            $this->assertApplicationState($locked);
            $amountKobo = JournalLine::toKobo((string) $data['amount']);
            $availableKobo = $locked->availableKobo();

            if ($amountKobo <= 0 || $amountKobo > $availableKobo) {
                throw new InvalidProcurementStateException('The application exceeds the available supplier advance balance.');
            }

            $application = new SupplierAdvanceApplication([
                'application_number' => 'ADVAPP-'.strtoupper(Str::random(10)),
                'supplier_advance_id' => $locked->id,
                'supplier_payable_id' => $data['supplier_payable_id'],
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $application->id = (string) Str::ulid();
            $application->setRelation('advance', $locked);
            $journal = $this->accounting->recordSupplierAdvanceApplication($application);
            $application = SupplierAdvanceApplication::query()->forceCreate([
                ...$application->getAttributes(),
                'journal_entry_id' => $journal->id,
            ]);
            $application->setRelation('advance', $locked);
            $this->payables->settleFromAdvance($application);
            SupplierAdvanceTransaction::create([
                'supplier_advance_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'application',
                'direction' => 'credit',
                'amount' => $application->amount,
                'balance_after' => Money::ofKobo($availableKobo - $amountKobo)->toDecimal(),
                'supplier_advance_application_id' => $application->id,
                'supplier_payable_id' => $application->supplier_payable_id,
                'journal_entry_id' => $journal->id,
                'idempotency_key' => 'supplier.advance.application:'.$application->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $this->refreshStatus($locked);
            $this->audit($locked->supplier, $locked, 'supplier.advance.applied', $actor, [
                'application_id' => $application->id,
                'supplier_payable_id' => $application->supplier_payable_id,
                'amount' => $application->amount,
                'journal_entry_id' => $journal->id,
            ]);

            return $application;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function refund(SupplierAdvance $advance, array $data, User $actor): SupplierAdvanceTransaction
    {
        $this->authorize($actor, 'accounting.supplier-advances.apply');

        return DB::transaction(function () use ($advance, $data, $actor): SupplierAdvanceTransaction {
            $idempotencyKey = (string) $data['idempotency_key'];
            $requestHash = $this->requestHash($data, $advance->id);
            $existing = SupplierAdvanceTransaction::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                if ($existing->type !== 'refund') {
                    throw new IdempotencyConflictException('The idempotency key was already used for a different supplier advance transaction.');
                }

                $this->assertReplay($existing->request_hash, $requestHash, 'advance refund');

                return $existing;
            }

            Supplier::query()->whereKey($advance->supplier_id)->lockForUpdate()->firstOrFail();
            $locked = SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            $this->assertApplicationState($locked);
            $this->lockCashAccount($data['account_id']);
            $amountKobo = JournalLine::toKobo((string) $data['amount']);
            $availableKobo = $locked->availableKobo();

            if ($amountKobo <= 0 || $amountKobo > $availableKobo) {
                throw new InvalidProcurementStateException('The refund exceeds the unapplied supplier advance balance.');
            }

            $transaction = new SupplierAdvanceTransaction([
                'supplier_advance_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'type' => 'refund',
                'direction' => 'credit',
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'balance_after' => Money::ofKobo($availableKobo - $amountKobo)->toDecimal(),
                'account_id' => $data['account_id'],
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'reason' => $data['reason'],
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            $transaction->id = (string) Str::ulid();
            $journal = $this->accounting->recordSupplierAdvanceRefund($transaction);
            $transaction = SupplierAdvanceTransaction::query()->forceCreate([
                ...$transaction->getAttributes(),
                'journal_entry_id' => $journal->id,
            ]);
            $this->refreshStatus($locked);
            $this->audit($locked->supplier, $locked, 'supplier.advance.refunded', $actor, [
                'transaction_id' => $transaction->id,
                'amount' => $transaction->amount,
                'reason' => $transaction->reason,
                'journal_entry_id' => $journal->id,
            ]);

            return $transaction;
        });
    }

    /**
     * @return array{register_kobo: int, ledger_kobo: int, difference_kobo: int}
     */
    public function reconcileSupplier(string $supplierId): array
    {
        $registerKobo = SupplierAdvanceTransaction::query()
            ->where('supplier_id', $supplierId)
            ->get(['direction', 'amount'])
            ->sum(fn (SupplierAdvanceTransaction $transaction): int => $transaction->direction === 'debit'
                ? $transaction->amountKobo()
                : -$transaction->amountKobo());
        $registerKobo += SupplierCreditTransaction::query()
            ->where('supplier_id', $supplierId)
            ->get(['direction', 'amount'])
            ->sum(fn (SupplierCreditTransaction $transaction): int => $transaction->direction === 'debit'
                ? $transaction->amountKobo()
                : -$transaction->amountKobo());
        $ledgerKobo = $this->ledger->supplierBalanceKobo($supplierId, 'advance.suppliers');

        return [
            'register_kobo' => $registerKobo,
            'ledger_kobo' => $ledgerKobo,
            'difference_kobo' => $registerKobo - $ledgerKobo,
        ];
    }

    private function assertApplicationState(SupplierAdvance $advance): void
    {
        if (! in_array($advance->status, ['paid', 'partially_applied', 'partially_refunded'], true)) {
            throw new InvalidProcurementStateException('Only a paid supplier advance with an available balance can be used.');
        }
    }

    private function refreshStatus(SupplierAdvance $advance): void
    {
        $transactions = $advance->transactions()->get();
        $availableKobo = $transactions->sum(fn (SupplierAdvanceTransaction $transaction): int => $transaction->direction === 'debit'
            ? $transaction->amountKobo()
            : -$transaction->amountKobo());
        $appliedKobo = $transactions->where('type', 'application')->sum(fn (SupplierAdvanceTransaction $transaction): int => $transaction->amountKobo());
        $refundedKobo = $transactions->where('type', 'refund')->sum(fn (SupplierAdvanceTransaction $transaction): int => $transaction->amountKobo());
        $status = match (true) {
            $availableKobo === 0 && $refundedKobo > 0 => 'refunded',
            $availableKobo === 0 => 'applied',
            $refundedKobo > 0 => 'partially_refunded',
            $appliedKobo > 0 => 'partially_applied',
            default => 'paid',
        };
        $advance->update(['status' => $status]);
    }

    private function lockCashAccount(string $accountId): Account
    {
        $account = Account::query()->whereKey($accountId)->lockForUpdate()->firstOrFail();
        $purpose = $this->mappings->purposeForAccount($account->id);
        $this->mappings->resolve($purpose);

        if (! $account->is_active || ! $account->is_postable || ! in_array($purpose, (array) config('procurement.payment_account_purposes'), true)) {
            throw new InvalidProcurementStateException('Supplier advances must use an active mapped bank or cash account.');
        }

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierSnapshot(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'code' => $supplier->code,
            'name' => $supplier->name,
            'legal_name' => $supplier->legal_name,
            'tax_id' => $supplier->tax_id,
            'payment_terms_days' => $supplier->payment_terms_days,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestHash(array $data, ?string $advanceId = null): string
    {
        return hash('sha256', json_encode([
            'supplier_advance_id' => $advanceId,
            'supplier_id' => $data['supplier_id'] ?? null,
            'account_id' => $data['account_id'] ?? null,
            'supplier_payable_id' => $data['supplier_payable_id'] ?? null,
            'amount_kobo' => JournalLine::toKobo((string) $data['amount']),
            'payment_date' => $data['payment_date'] ?? null,
            'description' => $data['description'] ?? null,
            'reason' => $data['reason'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    private function assertReplay(?string $existingHash, string $requestHash, string $document): void
    {
        if ($existingHash !== null && ! hash_equals($existingHash, $requestHash)) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different '.$document.'.');
        }
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw new InvalidProcurementStateException('You do not have permission to perform this supplier advance action.');
        }
    }

    /** @param array<string, string|int|null> $context */
    private function audit(Supplier $supplier, SupplierAdvance $advance, string $action, User $actor, array $context = []): void
    {
        ActivityLog::create([
            'actor_id' => $actor->id,
            'actor_type' => 'admin',
            'action' => $action,
            'subject_type' => SupplierAdvance::class,
            'subject_id' => $advance->id,
            'new_values' => [
                'supplier_id' => $supplier->id,
                'advance_number' => $advance->advance_number,
                'status' => $advance->status,
                ...$context,
            ],
            'occurred_at' => now(),
        ]);
    }
}
