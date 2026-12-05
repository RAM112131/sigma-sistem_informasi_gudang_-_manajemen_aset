<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\SuperAdmin\PermissionService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissionService = app(PermissionService::class);
        $permissionService->synchronizeDefinitions();

        $allPermissions = $permissionService->discoveredPermissionNames();

        Role::findOrCreate('Super Admin', 'web');
        $superAdminRoles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['Super Admin', 'super_admin'])
            ->get();

        foreach ($superAdminRoles as $role) {
            $role->syncPermissions($allPermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
