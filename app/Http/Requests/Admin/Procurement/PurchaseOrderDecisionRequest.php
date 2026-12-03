<?php

namespace App\Http\Requests\Admin\Procurement;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PurchaseOrderDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('admin');

        return $actor instanceof User && (
            $actor->can('procurement.orders.approve')
            || $actor->can('procurement.orders.cancel')
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reasonRequired = in_array($this->route()->getName(), [
            'admin.procurement.orders.reject',
            'admin.procurement.orders.reject-revision',
            'admin.procurement.orders.cancel',
            'admin.procurement.orders.close',
        ], true);

        return [
            'reason' => [$reasonRequired ? 'required' : 'nullable', 'string', 'max:2000'],
        ];
    }
}
