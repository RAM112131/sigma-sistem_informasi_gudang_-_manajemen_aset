<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\SuperAdmin\PermissionService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(MenuSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissionService = app(PermissionService::class);
        $permissionService->synchronizeDefinitions();

        $adminPermissions = collect($permissionService->discoveredPermissionNames())
            ->filter(static fn (string $permission): bool => str_starts_with($permission, 'admin.'))
            ->values()
            ->all();
        $requiredPermissions = ['admin.roles.read', 'admin.roles.update'];

        Role::findOrCreate('Super Admin', 'web');
        $superAdminRoles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['Super Admin', 'super_admin'])
            ->with('permissions')
            ->get();

        foreach ($superAdminRoles as $role) {
            $assignedAdminPermissions = $role->permissions
                ->filter(static fn (Permission $permission): bool => str_starts_with($permission->name, 'admin.'));

            $permissionNames = $assignedAdminPermissions->isEmpty()
                ? $adminPermissions
                : $assignedAdminPermissions->pluck('name')->all();
            $role->syncPermissions(array_values(array_unique([
                ...$permissionNames,
                ...$requiredPermissions,
            ])));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
