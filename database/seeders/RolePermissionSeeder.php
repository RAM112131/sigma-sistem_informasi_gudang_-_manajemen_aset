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
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissionService = app(PermissionService::class);
        $permissionService->synchronizeDefinitions();

        $allPermissions = $permissionService->discoveredPermissionNames();

        foreach (['Super Admin', 'Admin Gudang Store', 'Admin Gudang Umum', 'Recording Gudang Umum'] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }
        Role::findByName('Recording Gudang Umum', 'web')->syncPermissions([]);

        $superAdminRoles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['Super Admin', 'super_admin'])
            ->get();

        $superAdminAssignablePermissions = collect($allPermissions)
            ->reject(static fn (string $permission): bool => in_array($permission, [
                'opname.adjust.approve',
                'pengembalian.post',
            ], true))
            ->values()
            ->all();

        foreach ($superAdminRoles as $role) {
            $role->syncPermissions($superAdminAssignablePermissions);
        }

        Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', [
                'penerimaan.without_po',
                'admin_gu.periode.read',
                'admin_gu.periode.close',
                'periode.reopen',
            ])
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
