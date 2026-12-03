<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSupplierBankingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');

        if (! $user instanceof User) {
            return false;
        }

        return $user->can('accounting.suppliers.manage')
            && $user->can('accounting.suppliers.banking.view');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'bank_details' => ['nullable', 'array'],
            'bank_details.bank_name' => ['required_with:bank_details.account_number', 'string', 'max:255'],
            'bank_details.account_name' => ['required_with:bank_details.account_number', 'string', 'max:255'],
            'bank_details.account_number' => ['required_with:bank_details.account_number', 'string', 'min:4', 'max:50'],
        ];
    }
}
