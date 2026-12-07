<?php

namespace App\Http\Requests\Portal;

use App\Models\LoanProduct;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LoanApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $loanProduct = LoanProduct::query()->find($this->input('loan_product_id'));
        $isCash = $loanProduct?->type === 'cash';
        $isItemized = $loanProduct?->type === 'itemized';

        return [
            'loan_product_id' => ['required', Rule::exists('loan_products', 'id')->where('is_active', true)],
            'tenure_months' => ['required', 'integer', 'min:1'],
            'idempotency_key' => [$isItemized ? 'required' : 'nullable', 'string', 'max:100'],
            'principal_amount' => [$isCash ? 'required' : 'prohibited', 'numeric', 'min:1000'],
            'items' => [$isItemized ? 'required' : 'prohibited', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                Rule::exists('products', 'id')->where('is_active', true)->where('loan_eligible', true),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'guarantor_ids' => [$isCash ? 'required' : 'prohibited', 'array', 'size:2'],
            'guarantor_ids.*' => [
                'required',
                'distinct',
                Rule::exists('users', 'id')
                    ->where('type', 'member')
                    ->where('status', 'active'),
            ],
            'payout_bank_name' => [$isCash ? 'required' : 'prohibited', 'string', 'max:100'],
            'payout_account_name' => [$isCash ? 'required' : 'prohibited', 'string', 'max:120'],
            'payout_account_number' => [$isCash ? 'required' : 'prohibited', 'digits:10'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $guarantorIds = $this->input('guarantor_ids', []);

                if (! is_array($guarantorIds)) {
                    return;
                }

                foreach ($guarantorIds as $index => $guarantorId) {
                    if ((string) $guarantorId === (string) $this->user()?->getAuthIdentifier()) {
                        $validator->errors()->add("guarantor_ids.{$index}", 'You cannot guarantee your own loan.');
                    }
                }
            },
        ];
    }
}
