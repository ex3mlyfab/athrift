<?php

namespace App\Services;

use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\SupplierBankStatus;
use App\Models\ActivityLog;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SupplierMasterService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Supplier
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($data, $actor): Supplier {
            $bankDetails = $this->normalizeBankDetails($data['bank_details'] ?? null);
            $supplier = Supplier::create([
                ...$this->profileAttributes($data),
                'code' => $this->normalizeCode($data['code'] ?? null),
                'bank_details' => $bankDetails,
                'bank_details_status' => $bankDetails === null ? SupplierBankStatus::Missing->value : SupplierBankStatus::Pending->value,
                'bank_details_updated_by' => $bankDetails === null ? null : $actor->id,
                'bank_details_changed_at' => $bankDetails === null ? null : now(),
            ]);

            ActivityLog::create([
                'actor_id' => $actor->id,
                'actor_type' => 'admin',
                'action' => 'supplier.created',
                'subject_type' => Supplier::class,
                'subject_id' => $supplier->id,
                'new_values' => $this->safeSnapshot($supplier),
                'occurred_at' => now(),
            ]);

            return $supplier;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data, User $actor): Supplier
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($supplier, $data, $actor): Supplier {
            $locked = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            $before = $this->safeSnapshot($locked);
            $locked->update($this->profileAttributes($data));
            $after = $this->safeSnapshot($locked->fresh());

            if (array_key_exists('bank_details', $data)) {
                $this->updateBanking($locked, ['bank_details' => $data['bank_details']], $actor);
                $after = $this->safeSnapshot($locked->fresh());
            }

            ActivityLog::create([
                'actor_id' => $actor->id,
                'actor_type' => 'admin',
                'action' => 'supplier.updated',
                'subject_type' => Supplier::class,
                'subject_id' => $locked->id,
                'old_values' => $before,
                'new_values' => $after,
                'occurred_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBanking(Supplier $supplier, array $data, User $actor): Supplier
    {
        $this->assertAdmin($actor);

        return DB::transaction(function () use ($supplier, $data, $actor): Supplier {
            $locked = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            $bankDetails = $this->normalizeBankDetails($data['bank_details'] ?? null);

            if ($locked->bank_details === $bankDetails) {
                return $locked;
            }

            $before = $locked->maskedBankDetails();
            $locked->update([
                'bank_details' => $bankDetails,
                'bank_details_status' => $bankDetails === null ? SupplierBankStatus::Missing->value : SupplierBankStatus::Pending->value,
                'bank_details_updated_by' => $actor->id,
                'bank_details_approved_by' => null,
                'bank_details_approved_at' => null,
                'bank_details_changed_at' => now(),
            ]);

            ActivityLog::create([
                'actor_id' => $actor->id,
                'actor_type' => 'admin',
                'action' => 'supplier.banking.changed',
                'subject_type' => Supplier::class,
                'subject_id' => $locked->id,
                'old_values' => ['bank_details' => $before],
                'new_values' => ['bank_details' => $locked->maskedBankDetails()],
                'occurred_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function approveBanking(Supplier $supplier, User $approver): Supplier
    {
        $this->assertAdmin($approver);

        return DB::transaction(function () use ($supplier, $approver): Supplier {
            $locked = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();

            if ($locked->bank_details === null || $locked->bank_details === []) {
                throw new InvalidProcurementStateException('There are no bank details to approve.');
            }

            if ($locked->bank_details_status !== SupplierBankStatus::Pending->value) {
                throw new InvalidProcurementStateException('Only pending bank details can be approved.');
            }

            if ($locked->bank_details_updated_by === $approver->id) {
                throw new InvalidProcurementStateException('Bank details must be approved by a different administrator.');
            }

            $locked->update([
                'bank_details_status' => SupplierBankStatus::Approved->value,
                'bank_details_approved_by' => $approver->id,
                'bank_details_approved_at' => now(),
            ]);

            ActivityLog::create([
                'actor_id' => $approver->id,
                'actor_type' => 'admin',
                'action' => 'supplier.banking.approved',
                'subject_type' => Supplier::class,
                'subject_id' => $locked->id,
                'new_values' => [
                    'bank_details' => $locked->maskedBankDetails(),
                    'approved_by' => $approver->id,
                ],
                'occurred_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    private function assertAdmin(User $actor): void
    {
        if (! $actor->isAdmin()) {
            throw new InvalidProcurementStateException('Only an administrator can manage suppliers.');
        }
    }

    private function normalizeCode(mixed $code): string
    {
        if (is_string($code) && trim($code) !== '') {
            return strtoupper(trim($code));
        }

        do {
            $generated = 'SUP-'.strtoupper(Str::random(10));
        } while (Supplier::where('code', $generated)->exists());

        return $generated;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function profileAttributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'contact_person' => $data['contact_person'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'tax_id' => $data['tax_id'] ?? null,
            'status' => $data['status'],
            'payment_terms_days' => $data['payment_terms_days'] ?? 30,
            'credit_limit' => $data['credit_limit'] ?? null,
            'default_vat_rate' => $data['default_vat_rate'] ?? 0,
            'default_wht_rate' => $data['default_wht_rate'] ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeBankDetails(mixed $details): ?array
    {
        if ($details === null || $details === []) {
            return null;
        }

        if (! is_array($details)) {
            throw new InvalidProcurementStateException('Bank details must be an object.');
        }

        $hasValue = count(array_filter($details, fn (mixed $value): bool => is_string($value) && trim($value) !== '')) > 0;

        if (! $hasValue) {
            return null;
        }

        $normalized = [
            'bank_name' => trim((string) ($details['bank_name'] ?? '')),
            'account_name' => trim((string) ($details['account_name'] ?? '')),
            'account_number' => trim((string) ($details['account_number'] ?? '')),
        ];

        if (in_array('', $normalized, true)) {
            throw new InvalidProcurementStateException('Bank name, account name, and account number must be supplied together.');
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function safeSnapshot(Supplier $supplier): array
    {
        return [
            'code' => $supplier->code,
            'name' => $supplier->name,
            'legal_name' => $supplier->legal_name,
            'status' => $supplier->status,
            'payment_terms_days' => $supplier->payment_terms_days,
            'credit_limit' => $supplier->credit_limit,
            'default_vat_rate' => $supplier->default_vat_rate,
            'default_wht_rate' => $supplier->default_wht_rate,
            'bank_details' => $supplier->maskedBankDetails(),
            'bank_details_status' => $supplier->bank_details_status,
        ];
    }
}
