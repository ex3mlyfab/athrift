<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReverseSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.supplier-payments.reverse') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
