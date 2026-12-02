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

        $rolePermissions = [
            'Admin Gudang Store' => [
                'store.dashboard',
                'barang.read',
                'barang.create',
                'barang.import',
                'kategori.read',
                'kategori.create',
                'satuan.read',
                'satuan.create',
                'stok_awal.import',
                'store_stok.read',
                'store_stok.create',
                'store_penerimaan.read',
                'store_penerimaan.create',
                'store_penerimaan.update',
                'store_penerimaan.delete',
                'store_pengeluaran.read',
                'store_pengeluaran.create',
                'store_pengeluaran.update',
                'store_pengeluaran.delete',
                'store_laporan.read',
                'store_laporan.export',
            ],
            'Admin Gudang Umum' => [
                'admin_gu.dashboard',
                'barang.read',
                'kategori.read',
                'satuan.read',
                'area.read',
                'admin_gu.stok.read',
                'admin_gu.stok.import',
                'admin_gu.stok.export',
                'admin_gu.stok.update',
                'admin_gu.stok.delete',
                'admin_gu.stok_opname.read',
                'admin_gu.stok_opname.create',
                'admin_gu.stok_opname.update',
                'admin_gu.permintaan_barang.read',
                'admin_gu.permintaan_barang.create',
                'admin_gu.pemindahan.read',
                'admin_gu.rekonsiliasi_penerimaan.read',
                'admin_gu.rekonsiliasi_penerimaan.update',
                'admin_gu.rekonsiliasi_pengeluaran.read',
                'admin_gu.rekonsiliasi_pengeluaran.update',
                'admin_gu.laporan.read',
                'admin_gu.laporan.export',
            ],
            'Recording Gudang Umum' => [
                'recording_gu.dashboard',
                'recording_gu.stok.read',
                'barang.read',
                'area.read',
                'recording_gu.penerimaan.read',
                'recording_gu.penerimaan.create',
                'recording_gu.pengeluaran.read',
                'recording_gu.pengeluaran.create',
                'recording_gu.pemindahan.receive',
                'recording_gu.retur.read',
                'recording_gu.retur.create',
            ],
        ];

        foreach (collect($rolePermissions)->flatten()->unique() as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($rolePermissions as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }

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
