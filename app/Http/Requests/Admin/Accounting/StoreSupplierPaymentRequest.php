<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\AccountMapping;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.supplier-payments.prepare') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $paymentAccountIds = AccountMapping::query()
            ->whereIn('purpose', (array) config('procurement.payment_account_purposes'))
            ->pluck('account_id')
            ->all();

        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'supplier_id' => ['required', 'string', Rule::exists('suppliers', 'id')->whereIn('status', ['active', 'inactive'])],
            'account_id' => ['required', 'string', Rule::exists('accounts', 'id')->whereIn('id', $paymentAccountIds)->where('is_active', true)->where('is_postable', true)],
            'payment_method' => ['required', 'string', Rule::in(['bank_transfer', 'cash'])],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/', 'max:999999999999.9999'],
            'wht_rate' => ['nullable', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/'],
            'description' => ['required', 'string', 'max:5000'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.supplier_payable_id' => ['required', 'string', 'exists:supplier_payables,id'],
            'allocations.*.amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/'],
        ];
    }
}
