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
    /**
     * Run the database seeds for Roles & Permissions.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionService::class)->synchronizeDefinitions();

        $rolePermissions = [
            'Admin Gudang Store' => [
                'store.dashboard',
                'barang.read',
                'barang.view',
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
                'store.view',
                'store.penerimaan',
                'store.distribusi',
                'penerimaan.input',
                'pengeluaran.input',
                'pemindahan.terima',
                'laporan.view',
                'laporan.export',
            ],
            'Admin Gudang Umum' => [
                'unit.admin.dashboard',
                'barang.view',
                'barang.read',
                'barang.create',
                'barang.import',
                'kategori.read',
                'kategori.create',
                'satuan.read',
                'satuan.create',
                'area.read',
                'area.create',
                'area.manage',
                'stok_opname.input',
                'stok_opname.read',
                'stok_opname.create',
                'stok_opname.update',
                'stok_opname.delete',
                'pengeluaran.input',
                'pengeluaran.read',
                'pengeluaran.create',
                'pengeluaran.update',
                'pengeluaran.delete',
                'pemindahan.read',
                'pemindahan.create',
                'pemindahan.update',
                'pemindahan.delete',
                'permintaan_barang.read',
                'permintaan_barang.create',
                'label.cetak',
                'label.read',
                'label.create',
                'label.update',
                'label.delete',
                'retur.input',
                'retur.read',
                'retur.create',
                'retur.update',
                'retur.delete',
                'berita_acara.buat',
                'berita_acara.read',
                'berita_acara.create',
                'berita_acara.update',
                'berita_acara.delete',
                'laporan.view',
                'laporan.read',
                'laporan.export',
                'penerimaan.read',
                'penerimaan.create',
                'penerimaan.input',
                'penerimaan.update',
                'stokunitbisnis.view',
                'stokunitbisnis.read',
                'stokunitbisnis.create',
                'stokunitbisnis.edit',
                'stokunitbisnis.update',
                'stokunitbisnis.delete',
            ],
            'Recording Gudang Umum' => [
                'unit.recording.dashboard',
                'stokunitbisnis.view',
                'stokunitbisnis.read',
                'barang.view',
                'barang.read',
                'area.read',
                'area.create',
                'area.manage',
                'stok_opname.input',
                'stok_opname.read',
                'stok_opname.create',
                'stok_opname.update',
                'penerimaan.input',
                'penerimaan.read',
                'penerimaan.create',
                'penerimaan.update',
                'pengeluaran.input',
                'pengeluaran.read',
                'pengeluaran.create',
                'pengeluaran.update',
                'pemindahan.terima',
                'pemindahan.read',
                'pemindahan.update',
                'label.cetak',
                'label.read',
                'label.create',
                'retur.input',
                'retur.read',
                'retur.create',
                'retur.update',
                'laporan.view',
                'laporan.read',
            ],
        ];

        $permissionNames = collect($rolePermissions)->flatten()->unique()->values();
        foreach ($permissionNames as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $superAdminRole = Role::findOrCreate('Super Admin', 'web');
        $superAdminRole->syncPermissions(
            Permission::query()->where('guard_name', 'web')->get(),
        );

        foreach ($rolePermissions as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }
    }
}
