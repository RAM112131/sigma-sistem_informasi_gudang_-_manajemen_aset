<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

final class UpdateUserRequest extends SuperAdminRequest
{
    
    public function rules(): array
    {
        $user = $this->route('user');
        abort_unless($user instanceof User, 404);

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($user->getKey()),
            ],
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'is_aktif' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
            'unit_bisnis_by_role' => ['nullable', 'array'],
            'unit_bisnis_by_role.*' => ['required', 'array', 'size:1'],
            'unit_bisnis_by_role.*.*' => [
                'required',
                'integer',
                Rule::exists('unit_bisnis', 'id')->where('is_aktif', true),
            ],
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateRoleUnitAssignments($validator),
        ];
    }
}
