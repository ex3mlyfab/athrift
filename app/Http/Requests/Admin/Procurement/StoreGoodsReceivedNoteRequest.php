<?php

namespace App\Http\Requests\Admin\Procurement;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoodsReceivedNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('admin');

        return $actor instanceof User && $actor->can('commerce.grn.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'purchase_order_id' => ['nullable', 'string', 'exists:purchase_orders,id'],
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
            'store_id' => ['required', 'string', 'exists:stores,id'],
            'received_date' => ['required', 'date'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'freight_amount' => ['nullable', 'string', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'additional_nonrecoverable_tax_amount' => ['nullable', 'string', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'nonrecoverable_tax_amount' => ['nullable', 'string', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.purchase_order_item_id' => ['nullable', 'string', 'exists:purchase_order_items,id'],
            'items.*.product_id' => ['required', 'string', 'exists:products,id'],
            'items.*.accepted_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.rejected_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.rejection_reason' => ['nullable', 'string', 'max:2000'],
            'items.*.unit_cost' => [Rule::requiredIf(fn (): bool => blank($this->input('purchase_order_id'))), 'nullable', 'string', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'items.*.tax_rate' => ['nullable', 'string', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/'],
            'items.*.tax_recoverable' => ['nullable', 'boolean'],
            'items.*.expiry_date' => ['nullable', 'date'],
        ];
    }
}
