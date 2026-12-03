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
    private const SUPER_ADMIN_REQUIRED_PERMISSIONS = [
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

        return $roles;
    }

    /**
     * @return array{role: ?Role, permissionGroups: array, protected: bool}
     */
    public function formData(?Role $role = null): array
    {
        $role?->loadMissing('permissions');
        $protected = $role !== null && $this->isSuperAdminRole($role);
        $permissionGroups = $this->permissionService->groupedPermissions();

        $hasPending = collect($permissionGroups)
            ->flatMap(static fn (array $group): array => $group['permissions'])
            ->contains(static fn (array $permission): bool => ! $permission['exists']);

        if ($hasPending) {
            $this->permissionService->synchronizeDefinitions();
            $permissionGroups = $this->permissionService->groupedPermissions();
        }

        if ($protected) {
            $permissionGroups = array_filter(
                $permissionGroups,
                static fn (string $module): bool => $module === 'admin' || str_starts_with($module, 'admin.'),
                ARRAY_FILTER_USE_KEY,
            );
        }

        return [
            'role' => $role,
            'permissionGroups' => $permissionGroups,
            'protected' => $protected,
        ];
    }

    /**
     * @param  array{name: string, description?: ?string, permissions?: list<string>}  $attributes
     */
    public function create(array $attributes, User $actor, ?string $ipAddress, ?string $userAgent): Role
    {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): Role {
            $role = Role::query()->create([
                'name' => trim($attributes['name']),
                'guard_name' => 'web',
            ]);
            $role->description = $this->normalizeDescription($attributes['description'] ?? null);
            $role->save();
            $permissions = $this->permissionsFromNames($attributes['permissions'] ?? []);
            $role->syncPermissions($permissions);
            $this->permissionRegistrar->forgetCachedPermissions();

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_ROLE',
                $role,
                [],
                [
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions' => $permissions->pluck('name')->all(),
                ],
                $ipAddress,
                $userAgent,
                "Membuat role {$role->name}.",
            );

            return $role;
        });
    }

    /**
     * @param  array{name?: string, description?: ?string, permissions?: list<string>}  $attributes
     */
    public function update(
        Role $role,
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): Role {
        $protected = $this->isSuperAdminRole($role);

        if ($protected && ! $actor->hasAnyRole(['Super Admin', 'super_admin'])) {
            throw ValidationException::withMessages([
                'role' => 'Hanya Super Admin yang dapat mengubah permission role Super Admin.',
            ]);
        }

        if ($protected && isset($attributes['name']) && trim($attributes['name']) !== $role->name) {
            throw ValidationException::withMessages([
                'name' => 'Nama role Super Admin tidak dapat diubah.',
            ]);
        }

        if ($protected) {
            $permissions = $attributes['permissions'] ?? [];
            $hasOperationalPermissions = collect($permissions)
                ->contains(static fn (string $permission): bool => ! str_starts_with($permission, 'admin.'));
            $hasRequiredPermissions = collect(self::SUPER_ADMIN_REQUIRED_PERMISSIONS)
                ->every(static fn (string $permission): bool => in_array($permission, $permissions, true));

            if ($hasOperationalPermissions || ! $hasRequiredPermissions) {
                throw ValidationException::withMessages([
                    'permissions' => 'Role Super Admin hanya dapat memiliki permission admin.* dan wajib mempertahankan akses baca serta ubah Role & Permission.',
                ]);
            }
        }

        return DB::transaction(function () use ($role, $attributes, $actor, $ipAddress, $userAgent): Role {
            $role->loadMissing('permissions');
            $before = [
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $role->permissions->pluck('name')->all(),
            ];

            if (! $this->isSuperAdminRole($role) && isset($attributes['name'])) {
                $role->name = trim($attributes['name']);
            }

            if (array_key_exists('description', $attributes)) {
                $role->description = $this->normalizeDescription($attributes['description']);
            }
            $role->save();

            $permissions = $this->permissionsFromNames($attributes['permissions'] ?? []);
            $role->syncPermissions($permissions);
            $role->load('permissions');
            $this->permissionRegistrar->forgetCachedPermissions();
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_ROLE_MATRIX',
                $role,
                $before,
                [
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions' => $role->permissions->pluck('name')->all(),
                ],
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

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }
}
