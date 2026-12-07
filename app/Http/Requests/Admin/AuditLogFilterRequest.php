<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class AuditLogFilterRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $toRules = ['nullable', 'date_format:Y-m-d'];

        if ($this->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        return [
            'search' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:40', 'regex:/\A[a-z][a-z0-9_-]*\z/'],
            'actor_type' => ['nullable', 'string', 'in:admin,member,system'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $toRules,
        ];
    }

    public function authorize(): bool
    {
        return $this->user('admin')?->can('audit.view') ?? false;
    }
}
