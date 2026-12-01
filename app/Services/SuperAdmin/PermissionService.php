<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\User;
use App\Support\Navigation\MenuRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final readonly class PermissionService
{
    public function __construct(
        private Router $router,
        private MenuRegistry $menuRegistry,
        private PermissionRegistrar $permissionRegistrar,
        private ActivityLogService $activityLogService,
    ) {}

    /**
     * @return array{created: list<string>, total: int, assigned_to_super_admin: int}
     */
    public function synchronizeDefinitions(
        ?User $actor = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($actor, $ipAddress, $userAgent): array {
            $created = [];

            foreach ($this->discoveredPermissionNames() as $name) {
                $permission = Permission::query()->firstOrCreate([
                    'name' => $name,
                    'guard_name' => 'web',
                ]);

                if ($permission->wasRecentlyCreated) {
                    $created[] = $name;
                }
            }

            $superAdminRole = Role::findOrCreate('Super Admin', 'web');
            $isNewSuperAdminRole = $superAdminRole->wasRecentlyCreated;
            $superAdminRoles = Role::query()
                ->where('guard_name', 'web')
                ->whereIn('name', ['Super Admin', 'super_admin'])
                ->with('permissions:id,name,guard_name')
                ->get();

            if ($superAdminRoles->doesntContain('id', $superAdminRole->getKey())) {
                $superAdminRoles->push($superAdminRole->load('permissions'));
            }

            $permissions = Permission::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get();
            $adminPermissions = $permissions
                ->filter(static fn (Permission $permission): bool => str_starts_with($permission->name, 'admin.'))
                ->values();
            $newAdminPermissions = $adminPermissions
                ->filter(static fn (Permission $permission): bool => in_array($permission->name, $created, true))
                ->values();
            $requiredAdminPermissions = $adminPermissions
                ->whereIn('name', RoleService::REQUIRED_SUPER_ADMIN_PERMISSIONS)
                ->values();

            $superAdminRoleChanges = [];
            foreach ($superAdminRoles as $role) {
                $before = $role->permissions->pluck('name')->sort()->values()->all();
                $currentAdminPermissions = $role->permissions
                    ->filter(static fn (Permission $permission): bool => str_starts_with($permission->name, 'admin.'))
                    ->values();
                $desiredPermissions = $role->is($superAdminRole) && $isNewSuperAdminRole
                    ? $adminPermissions
                    : $currentAdminPermissions
                        ->merge($newAdminPermissions)
                        ->merge($requiredAdminPermissions)
                        ->unique('id')
                        ->values();

                $role->syncPermissions($desiredPermissions);
                $after = $desiredPermissions->pluck('name')->sort()->values()->all();

                if ($role->is($superAdminRole) && $before !== $after) {
                    $superAdminRoleChanges = ['before' => $before, 'after' => $after];
                }
            }

            $this->permissionRegistrar->forgetCachedPermissions();

            if ($actor !== null && ($created !== [] || $superAdminRoleChanges !== [])) {
                $this->activityLogService->recordAccessChange(
                    $actor,
                    'SYNC_PERMISSIONS',
                    $superAdminRole,
                    ['permissions' => $superAdminRoleChanges['before'] ?? []],
                    ['permissions' => $superAdminRoleChanges['after'] ?? $created],
                    $ipAddress,
                    $userAgent,
                    'Menyinkronkan permission dari menu dan middleware route.',
                );
            }

            return [
                'created' => $created,
                'total' => count($this->discoveredPermissionNames()),
                'assigned_to_super_admin' => $superAdminRole->permissions()
                    ->where('name', 'like', 'admin.%')
                    ->count(),
            ];
        });
    }

    public function deleteUnusedPermission(
        Permission $permission,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        if ($permission->guard_name !== 'web') {
            throw ValidationException::withMessages([
                'permission' => 'Hanya permission web yang dapat dikelola di halaman ini.',
            ]);
        }

        if (in_array($permission->name, $this->discoveredPermissionNames(), true)) {
            throw ValidationException::withMessages([
                'permission' => 'Permission yang masih digunakan oleh menu atau route tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($permission, $actor, $ipAddress, $userAgent): void {
            $permission = Permission::query()
                ->whereKey($permission->getKey())
                ->where('guard_name', 'web')
                ->lockForUpdate()
                ->firstOrFail();

            if ($permission->roles()
                ->whereNotIn('roles.name', ['Super Admin', 'super_admin'])
                ->exists() || $permission->users()->exists()) {
                throw ValidationException::withMessages([
                    'permission' => 'Permission yang masih diberikan kepada user atau role tidak dapat dihapus.',
                ]);
            }

            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_PERMISSION',
                $permission,
                ['name' => $permission->name, 'guard_name' => $permission->guard_name],
                [],
                $ipAddress,
                $userAgent,
                "Menghapus permission yang tidak lagi digunakan: {$permission->name}.",
            );

            $permission->delete();
            $this->permissionRegistrar->forgetCachedPermissions();
        });
    }

    /**
     * @return list<string>
     */
    public function discoveredPermissionNames(): array
    {
        $names = [];

        foreach ($this->router->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware)) {
                    continue;
                }

                $separator = strpos($middleware, ':');
                if ($separator === false) {
                    continue;
                }

                $middlewareName = substr($middleware, 0, $separator);
                $middlewareClass = class_basename($middlewareName);

                if (! in_array($middlewareName, ['permission', 'access'], true)
                    && ! in_array($middlewareClass, ['PermissionMiddleware', 'PermissionOrRoleMiddleware'], true)) {
                    continue;
                }

                foreach (explode('|', substr($middleware, $separator + 1)) as $permission) {
                    $this->appendPermission($names, $permission);
                }
            }
        }

        foreach ($this->menuRegistry->all() as $menu) {
            $this->appendPermission($names, $menu['permission']);
        }

        $names = array_values(array_unique($names));
        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * @return array<string, array{label: string, navigation_group: ?string, permissions: list<array{id: int|string|null, name: string, action: string, action_label: string, roles_count: int, users_count: int, discovered: bool, exists: bool}>}>
     */
    public function groupedPermissions(): array
    {
        $discoveredNames = $this->discoveredPermissionNames();
        $discoveredLookup = array_fill_keys($discoveredNames, true);
        $storedPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->withCount([
                'roles' => static fn (Builder $query): Builder => $query
                    ->whereNotIn('roles.name', ['Super Admin', 'super_admin']),
                'users',
            ])
            ->get(['id', 'name', 'guard_name'])
            ->keyBy('name');
        $menuModules = $this->menuModules();
        $names = array_values(array_unique(array_merge(
            $discoveredNames,
            $storedPermissions->keys()->all(),
        )));
        sort($names, SORT_STRING);
        $groups = [];

        foreach ($names as $name) {
            [$module, $action] = $this->splitPermission($name);
            $menu = $menuModules[$module] ?? null;
            $permission = $storedPermissions->get($name);
            $groups[$module] ??= [
                'label' => $menu['label'] ?? Str::of($module)->replace(['.', '_', '-'], ' ')->title()->toString(),
                'navigation_group' => $menu['group_label'] ?? null,
                'permissions' => [],
            ];
            $groups[$module]['permissions'][] = [
                'id' => $permission?->getKey(),
                'name' => $name,
                'action' => $action,
                'action_label' => $this->actionLabel($action),
                'roles_count' => (int) ($permission?->roles_count ?? 0),
                'users_count' => (int) ($permission?->users_count ?? 0),
                'discovered' => isset($discoveredLookup[$name]),
                'exists' => $permission !== null,
            ];
        }

        ksort($groups, SORT_STRING);

        return $groups;
    }

    /**
     * @param  list<string>  $names
     */
    private function appendPermission(array &$names, string $permission): void
    {
        $permission = trim($permission);

        if ($permission !== '' && preg_match('/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$/', $permission) === 1) {
            $names[] = $permission;
        }
    }

    /**
     * @return array<string, array{label: string, group_label: string}>
     */
    private function menuModules(): array
    {
        $modules = [];

        foreach ($this->menuRegistry->all() as $menu) {
            [$module] = $this->splitPermission($menu['permission']);
            $modules[$module] ??= [
                'label' => $menu['label'],
                'group_label' => $menu['group_label'],
            ];
        }

        return $modules;
    }

    /**
     * @return array{string, string}
     */
    private function splitPermission(string $name): array
    {
        $separator = strrpos($name, '.');

        if ($separator === false) {
            return ['lainnya', $name];
        }

        return [substr($name, 0, $separator), substr($name, $separator + 1)];
    }

    private function actionLabel(string $action): string
    {
        return match (mb_strtolower($action)) {
            'create' => 'Buat',
            'read', 'view', 'index', 'show' => 'Lihat',
            'update', 'edit', 'manage' => 'Ubah',
            'delete', 'destroy' => 'Hapus',
            'import' => 'Impor',
            'export' => 'Ekspor',
            'approve' => 'Setujui',
            'reject' => 'Tolak',
            'print' => 'Cetak',
            'restore' => 'Pulihkan',
            'verify' => 'Verifikasi',
            default => Str::of($action)->replace(['_', '-'], ' ')->title()->toString(),
        };
    }
}
