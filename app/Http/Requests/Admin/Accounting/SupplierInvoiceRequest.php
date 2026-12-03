<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Invoice;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class SupplierInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('accounting.bills.manage') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $stock = $this->input('bill_type') === 'stock';
        $rules = [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'supplier_id' => [
                'required',
                'string',
                Rule::exists('suppliers', 'id')->where('status', 'active'),
            ],
            'supplier_invoice_number' => ['required', 'string', 'max:255'],
            'bill_type' => ['required', 'string', Rule::in(['direct', 'stock'])],
            'issue_date' => ['required', 'date'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'purpose' => [
                'required_if:bill_type,direct',
                'nullable',
                'string',
                Rule::in(array_keys((array) config('procurement.invoice_purposes'))),
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
            'reference' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => [
                'required_if:bill_type,stock',
                'nullable',
                'string',
                Rule::exists('products', 'id'),
            ],
            'items.*.description' => ['required', 'string', 'max:1000'],
            'items.*.sku' => ['nullable', 'string', 'max:100'],
            'items.*.uom' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'items.*.unit_cost' => ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/', 'max:999999999999.9999'],
            'items.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_recoverable' => ['required', 'boolean'],
            'items.*.additional_nonrecoverable_tax' => ['required', 'numeric', 'min:0', 'max:999999999999.9999'],
            'items.*.freight' => ['required', 'numeric', 'min:0', 'max:999999999999.9999'],
            'items.*.allocations' => $stock
                ? ['required', 'array', 'min:1', 'max:100']
                : ['prohibited'],
        ];

        if ($stock) {
            $rules['items.*.allocations.*.goods_received_note_item_id'] = [
                'required',
                'string',
                'distinct',
                Rule::exists('goods_received_note_items', 'id')->where(
                    fn (QueryBuilder $query): QueryBuilder => $query->whereIn(
                        'goods_received_note_id',
                        GoodsReceivedNote::query()
                            ->where('status', 'confirmed')
                            ->where('supplier_id', $this->input('supplier_id'))
                            ->select('id'),
                    ),
                ),
            ];
            $rules['items.*.allocations.*.allocated_quantity'] = [
                'required',
                'integer',
                'min:1',
                'max:4294967295',
            ];
        }

        return $rules;
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $supplierId = (string) $this->input('supplier_id');
            $supplierNumber = Str::lower(trim((string) preg_replace(
                '/\s+/',
                ' ',
                (string) $this->input('supplier_invoice_number'),
            )));
            $duplicate = Invoice::query()
                ->where('supplier_id', $supplierId)
                ->where('supplier_invoice_number_normalized', $supplierNumber);

            if (($ignore = $this->invoiceToIgnore()) !== null) {
                $duplicate->whereKeyNot($ignore);
            }

            $idempotencyKey = $this->input('idempotency_key');
            $replay = is_string($idempotencyKey) && $idempotencyKey !== ''
                ? Invoice::query()->where('idempotency_key', $idempotencyKey)->value('id')
                : null;

            if ($replay !== null) {
                $duplicate->whereKeyNot($replay);
            }

            if ($duplicate->exists()) {
                $validator->errors()->add(
                    'supplier_invoice_number',
                    'This supplier invoice number has already been recorded for the selected supplier.',
                );
            }

            if ($this->input('bill_type') !== 'stock') {
                return;
            }

            $items = $this->input('items', []);

            if (! is_array($items)) {
                return;
            }

            $grnItemIds = collect($items)
                ->flatMap(fn (mixed $item): array => is_array($item)
                    ? array_column($item['allocations'] ?? [], 'goods_received_note_item_id')
                    : [])
                ->filter()
                ->unique()
                ->values();
            $products = GoodsReceivedNoteItem::query()
                ->whereIn('id', $grnItemIds)
                ->pluck('product_id', 'id');

            foreach ($items as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $allocations = is_array($item['allocations'] ?? null) ? $item['allocations'] : [];
                $allocatedQuantity = collect($allocations)
                    ->sum(fn (mixed $allocation): int => is_array($allocation)
                        ? (int) ($allocation['allocated_quantity'] ?? 0)
                        : 0);

                if ($allocatedQuantity !== (int) ($item['quantity'] ?? 0)) {
                    $validator->errors()->add(
                        "items.{$index}.allocations",
                        'Allocated quantities must equal the invoice line quantity.',
                    );
                }

                foreach ($allocations as $allocation) {
                    if (! is_array($allocation)) {
                        continue;
                    }

                    $grnItemId = (string) ($allocation['goods_received_note_item_id'] ?? '');

                    if ($grnItemId !== '' && isset($products[$grnItemId])
                        && $products[$grnItemId] !== (string) ($item['product_id'] ?? '')) {
                        $validator->errors()->add(
                            "items.{$index}.allocations",
                            'The goods receipt product must match the invoice line product.',
                        );
                    }
                }
            }
        }];
    }

    protected function invoiceToIgnore(): ?string
    {
        return null;
    }
}
