<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Services\SuperAdmin\RoleService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

final class UpdateRoleRequest extends SuperAdminRequest
{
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
                $isSuperAdminRole = in_array($role->name, ['Super Admin', 'super_admin'], true);
                $name = trim((string) $this->input('name'));

                if ($isSuperAdminRole && $name !== $role->name) {
                    $validator->errors()->add('name', 'Nama role Super Admin tidak dapat diubah.');

                    return;
                }

                if (! $isSuperAdminRole && in_array(mb_strtolower($name), ['super admin', 'super_admin'], true)) {
                    $validator->errors()->add('name', 'Nama role ini khusus dan tidak dapat digunakan.');
                }

                if ($isSuperAdminRole) {
                    $permissions = $this->input('permissions', []);
                    $permissions = is_array($permissions) ? $permissions : [];
                    $hasOperationalPermissions = collect($permissions)
                        ->contains(static fn (mixed $permission): bool => is_string($permission)
                            && ! str_starts_with($permission, 'admin.'));

                    if ($hasOperationalPermissions) {
                        $validator->errors()->add(
                            'permissions',
                            'Role Super Admin hanya dapat diberi permission administrasi.',
                        );
                    }

                    foreach (RoleService::REQUIRED_SUPER_ADMIN_PERMISSIONS as $requiredPermission) {
                        if (! in_array($requiredPermission, $permissions, true)) {
                            $validator->errors()->add(
                                'permissions',
                                'Permission dashboard dan pengelolaan role wajib tetap aktif.',
                            );

                            break;
                        }
                    }
                }
            },
        ];
    }
}
