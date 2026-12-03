<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.supplier-credits.manage') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'supplier_id' => ['required', 'string', Rule::exists('suppliers', 'id')->where('status', 'active')],
            'supplier_credit_number' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['price_credit', 'return'])],
            'source_id' => ['required', 'string', Rule::when($this->string('type')->toString() === 'price_credit', Rule::exists('invoices', 'id'), Rule::exists('goods_received_notes', 'id'))],
            'credit_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.invoice_item_id' => ['required_if:type,price_credit', 'prohibited_if:type,return', 'nullable', 'string', 'exists:invoice_items,id'],
            'items.*.goods_received_note_item_id' => ['required_if:type,return', 'prohibited_if:type,price_credit', 'nullable', 'string', 'exists:goods_received_note_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'items.*.unit_amount' => ['required_if:type,price_credit', 'prohibited_if:type,return', 'nullable', 'string', 'regex:/^(?!0+(?:\.0+)?$)\d{1,12}(\.\d{1,4})?$/'],
            'items.*.description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
