<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for the TSCA/TSCC bulk spreadsheet uploads.
 *
 * Content sniffing (`mimes` + `mimetypes`) matters here: the extension in the
 * client filename is not trustworthy. The controller enforces the capability
 * and the row cap.
 */
final class BulkUploadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'month' => ['required', 'string', 'max:20'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'file' => [
                'required',
                'file',
                'max:5120',
                'mimes:csv,txt,xlsx',
                'mimetypes:text/plain,text/csv,application/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => 'The file must be a CSV or Excel spreadsheet (.csv, .txt, .xlsx).',
            'file.mimetypes' => 'The file contents do not look like a CSV or Excel spreadsheet.',
            'file.max' => 'The spreadsheet may not be larger than 5 MB.',
        ];
    }
}
