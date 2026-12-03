<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadBillAttachmentRequest extends FormRequest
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
        $config = (array) config('procurement.invoice_attachments');

        return [
            'file' => [
                'required',
                'file',
                'max:'.$config['max_kb'],
                'mimes:'.implode(',', $config['mimes']),
                'mimetypes:'.implode(',', $config['mimetypes']),
            ],
        ];
    }
}
