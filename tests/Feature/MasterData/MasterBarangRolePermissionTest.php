<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class MasterBarangRolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_admin_store_role_can_manage_master_items(): void
    {
        $this->seed(UserSeeder::class);

        $role = Role::findByName('Admin Gudang Store', 'web');

        foreach ([
            'barang.read',
            'barang.create',
            'barang.update',
            'barang.delete',
            'barang.import',
        ] as $permission) {
            $this->assertTrue(
                $role->hasPermissionTo($permission),
                "Admin Gudang Store role is missing permission [{$permission}].",
            );
        }
    }

    public function test_seeded_default_area_and_supplier_permissions_by_role(): void
    {
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);

        $superAdmin = Role::findByName('Super Admin', 'web');
        $adminGu = Role::findByName('Admin Gudang Umum', 'web');
        $adminStore = Role::findByName('Admin Gudang Store', 'web');
        $recordingGu = Role::findByName('Recording Gudang Umum', 'web');

        $areaCrud = ['area.read', 'area.create', 'area.update', 'area.delete'];
        $supplierCrud = ['supplier.read', 'supplier.create', 'supplier.update', 'supplier.delete'];

        foreach ([...$areaCrud, ...$supplierCrud] as $permission) {
            $this->assertTrue($superAdmin->hasPermissionTo($permission), "Super Admin missing [{$permission}].");
            $this->assertTrue($adminGu->hasPermissionTo($permission), "Admin GU missing [{$permission}].");
        }

        foreach ([...$areaCrud, ...$supplierCrud] as $permission) {
            $this->assertFalse(
                $adminStore->hasPermissionTo($permission),
                "Admin Store should not have default permission [{$permission}].",
            );
        }

        foreach ([
            'area.read',
            'supplier.read',
            'recording_gu.dashboard',
            'recording_gu.stok.read',
            'recording_gu.operasional.read',
            'recording_gu.operasional.report',
            'recording_gu.penerimaan.read',
            'recording_gu.pengeluaran.read',
            'recording_gu.pengeluaran.create',
            'recording_gu.pengembalian.read',
            'recording_gu.pengembalian.create',
            'area.create',
            'area.update',
            'area.delete',
            'supplier.create',
            'supplier.update',
            'supplier.delete',
        ] as $permission) {
            $this->assertFalse(
                $recordingGu->permissions()->where('name', $permission)->exists(),
                "Recording GU should not retain application menu permission [{$permission}].",
            );
        }
    }

    public function test_seeded_permissions_do_not_include_legacy_po_gate(): void
    {
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);

        $this->assertDatabaseMissing('permissions', [
            'name' => 'penerimaan.without_po',
            'guard_name' => 'web',
        ]);

        $superAdmin = Role::findByName('Super Admin', 'web');
        $this->assertFalse($superAdmin->permissions()->where('name', 'penerimaan.without_po')->exists());
    }
}
