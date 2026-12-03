<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Invoice;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ChangeBillDueDateRequest extends FormRequest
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
        $bill = $this->route('bill');

        return [
            'due_date' => [
                'required',
                'date',
                ...($bill instanceof Invoice
                    ? ['after_or_equal:'.$bill->issue_date->toDateString()]
                    : []),
            ],
            'reason' => ['required', 'string', 'max:5000'],
        ];
    }
}
