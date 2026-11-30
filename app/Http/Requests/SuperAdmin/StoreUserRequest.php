<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->hasAnyRole(['Super Admin', 'super_admin']) || $user->canAny(['user.create', 'user.manage']));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $roleRules = [
            'required',
            'string',
            'distinct',
            Rule::exists('roles', 'name')->where('guard_name', 'web'),
        ];

        if (! $this->user()?->hasAnyRole(['Super Admin', 'super_admin'])) {
            $roleRules[] = Rule::notIn(['Super Admin', 'super_admin']);
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'unique:users,username'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'is_aktif' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => $roleRules,
            'gudang_ids' => ['nullable', 'array'],
            'gudang_ids.*' => ['integer', 'distinct', Rule::exists('gudangs', 'id')],
        ];
    }
}
