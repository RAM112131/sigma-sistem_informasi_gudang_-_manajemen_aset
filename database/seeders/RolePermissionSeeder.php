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

        foreach (['Super Admin', 'SVP', 'Admin Gudang Store', 'Admin Gudang Umum', 'Recording Gudang Umum'] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }
        $superAdminRoles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['Super Admin', 'super_admin'])
            ->get();

        $superAdminAssignablePermissions = collect($allPermissions)
            ->reject(static fn (string $permission): bool => in_array($permission, [
                'svp.po.approve',
                'opname.adjust.approve',
                'penerimaan.without_po',
                'pengembalian.post',
            ], true))
            ->values()
            ->all();

        foreach ($superAdminRoles as $role) {
            $role->syncPermissions($superAdminAssignablePermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
