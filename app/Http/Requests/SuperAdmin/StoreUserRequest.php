<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StoreUserRequest extends SuperAdminRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'is_aktif' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
            'unit_bisnis_ids' => ['nullable', 'array'],
            'unit_bisnis_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('unit_bisnis', 'id')->where('is_aktif', true),
            ],
        ];
    }
}
