<?php

namespace App\Services;

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PaymentVoucherStatus;
use App\Models\Account;
use App\Models\GoodsReceivedNote;
use App\Models\PaymentVoucher;
use App\Models\SupplierPayable;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierPaymentVoucherService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly AccountMappingResolver $mappings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PaymentVoucher
    {
        if (! $actor->isAdmin()) {
            throw new InvalidProcurementStateException('Only an administrator can record an expense voucher.');
        }

        if (isset($data['supplier_id']) || isset($data['grn_id']) || ! isset($data['expense_purpose'])) {
            throw new InvalidProcurementStateException('Supplier payments must use the controlled supplier payment workflow.');
        }

        $idempotencyKey = (string) $data['idempotency_key'];
        $requestHash = $this->requestHash($data);
        $amountKobo = JournalLine::toKobo((string) $data['amount']);

        if ($amountKobo <= 0) {
            throw new InvalidProcurementStateException('An expense voucher amount must be greater than zero.');
        }

        return DB::transaction(function () use ($data, $actor, $idempotencyKey, $requestHash, $amountKobo): PaymentVoucher {
            $existing = PaymentVoucher::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();

            if ($existing !== null) {
                $this->assertReplay($existing, $requestHash);

                return $existing;
            }

            $account = Account::whereKey($data['account_id'])->lockForUpdate()->firstOrFail();
            $paidFromPurpose = $this->mappings->purposeForAccount($account->id);
            $this->mappings->resolve($paidFromPurpose);

            if (! in_array($paidFromPurpose, (array) config('procurement.payment_account_purposes'), true)) {
                throw new InvalidProcurementStateException('Expense vouchers must be paid from a mapped bank or cash account.');
            }

            $voucher = PaymentVoucher::create([
                'voucher_number' => 'PV-'.strtoupper(Str::random(8)),
                'account_id' => $account->id,
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'net_total' => Money::ofKobo($amountKobo)->toDecimal(),
                'currency' => 'NGN',
                'description' => (string) $data['description'],
                'expense_purpose' => (string) $data['expense_purpose'],
                'status' => PaymentVoucherStatus::Paid->value,
                'prepared_by' => $actor->id,
                'paid_at' => $data['paid_at'] ?? now()->toDateString(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
            ]);

            $this->accounting->recordPaymentVoucher($voucher);

            return $voucher;
        });
    }

    /**
     * @return Collection<int, array{id: string, supplier_id: string, grn_number: string, total: string, outstanding: string}>
     */
    public function outstandingGrns(): Collection
    {
        return GoodsReceivedNote::query()
            ->where('status', 'confirmed')
            ->with([
                'supplierPayable',
                'paymentVouchers' => fn ($query) => $query->where('status', PaymentVoucherStatus::Paid->value),
            ])
            ->get()
            ->map(function (GoodsReceivedNote $grn): ?array {
                $outstanding = $this->grnOutstandingKobo($grn);

                if ($outstanding <= 0) {
                    return null;
                }

                return [
                    'id' => $grn->id,
                    'supplier_id' => $grn->supplier_id,
                    'grn_number' => $grn->grn_number,
                    'total' => Money::ofKobo($grn->totalKobo())->toDecimal(),
                    'outstanding' => Money::ofKobo($outstanding)->toDecimal(),
                ];
            })
            ->filter()
            ->values();
    }

    private function grnOutstandingKobo(GoodsReceivedNote $grn): int
    {
        $payable = $grn->relationLoaded('supplierPayable')
            ? $grn->supplierPayable
            : SupplierPayable::query()
                ->where('source_type', $grn->getMorphClass())
                ->where('source_id', $grn->id)
                ->first();

        if ($payable !== null) {
            return $payable->outstandingKobo();
        }

        $paidKobo = $grn->relationLoaded('paymentVouchers')
            ? $grn->paymentVouchers
                ->where('status', PaymentVoucherStatus::Paid->value)
                ->sum(fn (PaymentVoucher $voucher): int => JournalLine::toKobo((string) $voucher->amount))
            : PaymentVoucher::query()
                ->where('grn_id', $grn->id)
                ->where('status', PaymentVoucherStatus::Paid->value)
                ->pluck('amount')
                ->sum(fn (string $amount): int => JournalLine::toKobo($amount));

        return max(0, $grn->totalKobo() - $paidKobo);
    }

    private function assertReplay(PaymentVoucher $voucher, string $requestHash): void
    {
        if ($voucher->expense_purpose === null || $voucher->request_hash === null || ! hash_equals($voucher->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('The idempotency key was already used for a different expense voucher.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestHash(array $data): string
    {
        return hash('sha256', json_encode([
            'expense_purpose' => $data['expense_purpose'],
            'account_id' => $data['account_id'],
            'amount_kobo' => JournalLine::toKobo((string) $data['amount']),
            'description' => $data['description'],
            'paid_at' => $data['paid_at'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }
}
