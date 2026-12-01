<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final readonly class RoleService
{
    public const REQUIRED_SUPER_ADMIN_PERMISSIONS = [
        'admin.dashboard',
        'admin.roles.read',
        'admin.roles.update',
    ];

    public function __construct(
        private PermissionService $permissionService,
        private ActivityLogService $activityLogService,
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    public function paginate(): LengthAwarePaginator
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['users', 'permissions'])
            ->with('permissions:id,name,guard_name')
            ->orderBy('name')
            ->paginate(15);

        foreach ($roles as $role) {
            if ($this->isSuperAdminRole($role)) {
                $role->setAttribute(
                    'permissions_count',
                    $role->permissions
                        ->filter(static fn (Permission $permission): bool => str_starts_with($permission->name, 'admin.'))
                        ->count(),
                );
            }
        }

        return $roles;
    }

    /**
     * @return array{role: ?Role, permissionGroups: array, protected: bool, requiredPermissions: list<string>}
     */
    public function formData(?Role $role = null): array
    {
        $role?->loadMissing('permissions');
        $protected = $role !== null && $this->isSuperAdminRole($role);
        $permissionGroups = $this->permissionService->groupedPermissions();

        if ($protected) {
            foreach ($permissionGroups as $module => $group) {
                $permissionGroups[$module]['permissions'] = array_values(array_filter(
                    $group['permissions'],
                    static fn (array $permission): bool => str_starts_with($permission['name'], 'admin.'),
                ));

                if ($permissionGroups[$module]['permissions'] === []) {
                    unset($permissionGroups[$module]);
                }
            }
        }

        return [
            'role' => $role,
            'permissionGroups' => $permissionGroups,
            'protected' => $protected,
            'requiredPermissions' => $protected ? self::REQUIRED_SUPER_ADMIN_PERMISSIONS : [],
        ];
    }

    /**
     * @param  array{name: string, permissions?: list<string>}  $attributes
     */
    public function create(array $attributes, User $actor, ?string $ipAddress, ?string $userAgent): Role
    {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): Role {
            $role = Role::query()->create([
                'name' => trim($attributes['name']),
                'guard_name' => 'web',
            ]);
            $permissions = $this->permissionsFromNames($attributes['permissions'] ?? []);
            $role->syncPermissions($permissions);
            $this->permissionRegistrar->forgetCachedPermissions();

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_ROLE',
                $role,
                [],
                ['name' => $role->name, 'permissions' => $permissions->pluck('name')->all()],
                $ipAddress,
                $userAgent,
                "Membuat role {$role->name}.",
            );

            return $role;
        });
    }

    /**
     * @param  array{name?: string, permissions?: list<string>}  $attributes
     */
    public function update(
        Role $role,
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): Role {
        $protected = $this->isSuperAdminRole($role);

        if ($protected && isset($attributes['name']) && trim($attributes['name']) !== $role->name) {
            throw ValidationException::withMessages([
                'name' => 'Nama role Super Admin tidak dapat diubah.',
            ]);
        }

        if ($protected) {
            $permissionNames = $attributes['permissions'] ?? [];
            $hasOperationalPermissions = collect($permissionNames)
                ->contains(static fn (string $permission): bool => ! str_starts_with($permission, 'admin.'));
            $missingRequiredPermissions = array_diff(self::REQUIRED_SUPER_ADMIN_PERMISSIONS, $permissionNames);

            if ($hasOperationalPermissions) {
                throw ValidationException::withMessages([
                    'permissions' => 'Role Super Admin hanya dapat diberi permission administrasi.',
                ]);
            }

            if ($missingRequiredPermissions !== []) {
                throw ValidationException::withMessages([
                    'permissions' => 'Permission dashboard dan pengelolaan role wajib tetap aktif.',
                ]);
            }
        }

        return DB::transaction(function () use ($role, $attributes, $actor, $ipAddress, $userAgent): Role {
            $role->loadMissing('permissions');
            $before = [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->all(),
            ];

            if (! $this->isSuperAdminRole($role) && isset($attributes['name'])) {
                $role->name = trim($attributes['name']);
                $role->save();
            }

            $permissions = $this->permissionsFromNames($attributes['permissions'] ?? []);
            $role->syncPermissions($permissions);
            $role->load('permissions');
            $this->permissionRegistrar->forgetCachedPermissions();

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_ROLE_MATRIX',
                $role,
                $before,
                ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()],
                $ipAddress,
                $userAgent,
                "Memperbarui role dan permission {$role->name}.",
            );

            return $role;
        });
    }

    public function delete(Role $role, User $actor, ?string $ipAddress, ?string $userAgent): void
    {
        if ($this->isSuperAdminRole($role)) {
            throw ValidationException::withMessages([
                'role' => 'Role Super Admin tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($role, $actor, $ipAddress, $userAgent): void {
            $role->loadMissing('permissions');

            if ($role->users()->exists()) {
                throw ValidationException::withMessages([
                    'role' => 'Role masih digunakan oleh pengguna dan tidak dapat dihapus.',
                ]);
            }

            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_ROLE',
                $role,
                ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()],
                [],
                $ipAddress,
                $userAgent,
                "Menghapus role {$role->name}.",
            );
            $role->delete();
            $this->permissionRegistrar->forgetCachedPermissions();
        });
    }

    /**
     * @param  list<string>  $names
     * @return Collection<int, Permission>
     */
    private function permissionsFromNames(array $names): Collection
    {
        return Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $names)
            ->orderBy('name')
            ->get();
    }

    private function isSuperAdminRole(Role $role): bool
    {
        return in_array($role->name, ['Super Admin', 'super_admin'], true);
    }
}
