<?php

namespace App\Http\Requests\Admin\Procurement;

use Illuminate\Contracts\Validation\ValidationRule;

class RevisePurchaseOrderRequest extends StorePurchaseOrderRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
