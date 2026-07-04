<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Admin Login Form Request.
 *
 * WHY a dedicated FormRequest: validation belongs here, not in the controller.
 * This also prevents mass-assignment bugs and gives us a typed, documented
 * contract for what the login endpoint expects.
 */
final class AdminLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Auth check is done in the controller.
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'remember' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'An email address is required.',
            'email.email' => 'Please enter a valid email address.',
            'password.required' => 'A password is required.',
            'password.min' => 'Password must be at least 8 characters.',
        ];
    }
}
