<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\AccountMapping;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.vouchers.manage') ?? false;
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
            'supplier_id' => ['prohibited'],
            'grn_id' => ['prohibited'],
            'expense_purpose' => ['required', 'string', Rule::in(array_keys((array) config('procurement.voucher_expense_purposes')))],
            'account_id' => ['required', 'string', Rule::exists('accounts', 'id')->whereIn('id', $paymentAccountIds)],
            'amount' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/', 'max:999999999999.9999'],
            'description' => ['required', 'string', 'max:5000'],
            'paid_at' => ['nullable', 'date'],
        ];
    }
}
