<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApproveBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.bills.approve') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'variance_override_reason' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
