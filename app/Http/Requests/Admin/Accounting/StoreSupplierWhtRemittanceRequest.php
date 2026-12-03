<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\AccountMapping;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierWhtRemittanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.supplier-wht.remit') ?? false;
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
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
            'account_id' => ['required', 'string', Rule::exists('accounts', 'id')->whereIn('id', $paymentAccountIds)->where('is_active', true)->where('is_postable', true)],
            'reference' => ['required', 'string', 'max:255'],
            'remitted_at' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.supplier_payment_allocation_id' => ['required', 'string', 'exists:supplier_payment_allocations,id'],
            'items.*.amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/'],
        ];
    }
}
