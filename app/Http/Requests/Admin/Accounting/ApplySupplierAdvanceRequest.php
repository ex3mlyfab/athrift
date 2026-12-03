<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApplySupplierAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.supplier-advances.apply') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'supplier_payable_id' => ['required', 'string', 'exists:supplier_payables,id'],
            'amount' => ['required', 'string', 'regex:/^(?!0+(?:\.0+)?$)\d{1,12}(\.\d{1,4})?$/'],
        ];
    }
}
