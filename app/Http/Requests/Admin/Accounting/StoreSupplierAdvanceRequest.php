<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\AccountMapping;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.supplier-advances.manage') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $accountIds = AccountMapping::query()
            ->whereIn('purpose', (array) config('procurement.payment_account_purposes'))
            ->pluck('account_id')
            ->all();

        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'supplier_id' => ['required', 'string', Rule::exists('suppliers', 'id')->where('status', 'active')],
            'account_id' => ['required', 'string', Rule::exists('accounts', 'id')->whereIn('id', $accountIds)->where('is_active', true)->where('is_postable', true)],
            'amount' => ['required', 'string', 'regex:/^(?!0+(?:\.0+)?$)\d{1,12}(\.\d{1,4})?$/'],
            'payment_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:5000'],
        ];
    }
}
