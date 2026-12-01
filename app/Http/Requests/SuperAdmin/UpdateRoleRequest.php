<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

final class UpdateRoleRequest extends SuperAdminRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $role = $this->route('role');
        abort_unless($role instanceof Role, 404);

        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:100',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($role->getKey()),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $role = $this->route('role');
                abort_unless($role instanceof Role, 404);
                $name = trim((string) $this->input('name'));

                if (in_array($role->name, ['Super Admin', 'super_admin'], true)) {
                    if ($name !== $role->name) {
                        $validator->errors()->add('name', 'Nama role sistem tidak dapat diubah.');
                    }

                    return;
                }

                if (in_array(mb_strtolower($name), ['super admin', 'super_admin'], true)) {
                    $validator->errors()->add('name', 'Nama role ini khusus dan tidak dapat digunakan.');
                }
            },
        ];
    }
}
