<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CancelSupplierAdvanceRequest extends FormRequest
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
        return [
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
