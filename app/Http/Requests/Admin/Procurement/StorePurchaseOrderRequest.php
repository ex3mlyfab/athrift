<?php

namespace App\Http\Requests\Admin\Procurement;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('admin');

        return $actor instanceof User && $actor->can('procurement.orders.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
            'store_id' => ['required', 'string', 'exists:stores,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'currency' => ['required', 'string', 'in:NGN'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.id' => ['nullable', 'string', 'exists:purchase_order_items,id'],
            'lines.*.product_id' => ['required', 'string', 'exists:products,id'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.uom' => ['nullable', 'string', 'max:100'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_cost' => ['required', 'string', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'lines.*.tax_rate' => ['nullable', 'string', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/'],
        ];
    }
}
