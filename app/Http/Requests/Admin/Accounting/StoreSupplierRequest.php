<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Enums\SupplierStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.suppliers.manage') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9-]+$/i', Rule::unique('suppliers', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in(array_column(SupplierStatus::cases(), 'value'))],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'default_vat_rate' => ['nullable', 'numeric', 'between:0,1'],
            'default_wht_rate' => ['nullable', 'numeric', 'between:0,1'],
            'bank_details' => ['nullable', 'array'],
            'bank_details.bank_name' => ['required_with:bank_details.account_number', 'string', 'max:255'],
            'bank_details.account_name' => ['required_with:bank_details.account_number', 'string', 'max:255'],
            'bank_details.account_number' => ['required_with:bank_details.bank_name', 'string', 'min:4', 'max:50'],
        ];
    }
}
