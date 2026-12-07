<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\AdminRoleAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UpdateAdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(AdminRoleAccessService $roleAccess): array
    {
        /** @var User $user */
        $user = $this->route('user');
        $actor = Auth::guard('admin')->user();
        $allowedRoleIds = $actor instanceof User
            ? $roleAccess->assignableRoleIds($actor)
            : [];
        $existingAdminRoleIds = $user->roles()
            ->where('guard', 'admin')
            ->where('name', '!=', 'super_admin')
            ->pluck('roles.id')
            ->all();
        $allowedRoleIds = array_values(array_unique([
            ...$allowedRoleIds,
            ...$existingAdminRoleIds,
        ]));

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('roles', 'id')->where(
                    fn (Builder $query) => $query->whereIn('id', $allowedRoleIds),
                ),
            ],
        ];
    }
}
