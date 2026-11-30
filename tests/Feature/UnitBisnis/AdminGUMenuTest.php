<?php

declare(strict_types=1);

namespace Tests\Feature\UnitBisnis;

use App\Models\Barang;
use App\Models\Gudang;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class AdminGUMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_gu_can_open_the_new_menu_pages_with_an_assigned_warehouse(): void
    {
        [$admin, $gudang] = $this->adminContext();

        $this->actingAs($admin)
            ->withSession(['active_gudang_id' => $gudang->id])
            ->get(route('unit-bisnis.admin-gu.po.index'))
            ->assertOk()
            ->assertSee('Daftar Purchase Order');

        $this->actingAs($admin)
            ->withSession(['active_gudang_id' => $gudang->id])
            ->get(route('unit-bisnis.admin-gu.monitoring.penerimaan'))
            ->assertOk()
            ->assertSee('Monitoring Penerimaan Recording');

        $this->actingAs($admin)
            ->withSession(['active_gudang_id' => $gudang->id])
            ->get(route('master.supplier.index'))
            ->assertOk()
            ->assertSee('Master Supplier');

        $this->actingAs($admin)
            ->withSession(['active_gudang_id' => $gudang->id])
            ->get(route('unit-bisnis.admin-gu.kwh.index'))
            ->assertOk()
            ->assertSee('Pencatatan KWH');
    }

    public function test_supplier_po_is_persisted_and_scoped_to_the_active_warehouse(): void
    {
        [$admin, $gudang] = $this->adminContext();
        $supplier = Supplier::query()->create([
            'gudang_id' => $gudang->id,
            'kode' => 'SUP-001',
            'nama' => 'Supplier Test',
            'is_aktif' => true,
        ]);
        $barang = Barang::query()->create([
            'gudang_id' => $gudang->id,
            'kode' => 'BRG-001',
            'nama' => 'Barang Test',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_gudang_id' => $gudang->id])
            ->post(route('unit-bisnis.admin-gu.po.supplier.store'), [
                'supplier_id' => $supplier->id,
                'tanggal' => today()->toDateString(),
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'harga_satuan' => 1250,
                ]],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', [
            'gudang_id' => $gudang->id,
            'supplier_id' => $supplier->id,
            'status' => 'menunggu_approval',
        ]);
        $this->assertDatabaseHas('purchase_order_details', [
            'barang_id' => $barang->id,
            'qty' => 2,
            'subtotal' => 2500,
        ]);
    }

    public function test_admin_gu_cannot_read_monitoring_without_an_assigned_warehouse(): void
    {
        $admin = User::factory()->create();
        $this->assignAdminPermissions($admin);

        $this->actingAs($admin)
            ->get(route('unit-bisnis.admin-gu.monitoring.pengeluaran'))
            ->assertForbidden();
    }

    public function test_kwh_entry_calculates_usage_and_cost(): void
    {
        [$admin, $gudang] = $this->adminContext();

        $this->actingAs($admin)
            ->withSession(['active_gudang_id' => $gudang->id])
            ->post(route('unit-bisnis.admin-gu.kwh.store'), [
                'tanggal' => today()->toDateString(),
                'lwbp_meter' => 10,
                'wbp_meter' => 5,
                'ct_factor' => 2,
                'tarif_lwbp' => 100,
                'tarif_wbp' => 200,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('kwh_catatans', [
            'gudang_id' => $gudang->id,
            'selisih_lwbp' => 20,
            'selisih_wbp' => 10,
            'total_biaya' => 4000,
        ]);
    }

    /**
     * @return array{User, Gudang}
     */
    private function adminContext(): array
    {
        $admin = User::factory()->create();
        $this->assignAdminPermissions($admin);
        $gudang = Gudang::query()->create([
            'kode' => 'GU-MENU',
            'nama' => 'Gudang Umum Menu',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ]);
        $admin->gudang()->attach($gudang);

        return [$admin, $gudang];
    }

    private function assignAdminPermissions(User $admin): void
    {
        $permissions = [
            'purchase_order.read',
            'purchase_order.create',
            'monitoring.read',
            'supplier.read',
            'supplier.create',
            'supplier.manage',
            'kwh.read',
            'kwh.create',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $role = Role::findOrCreate('Admin Gudang Umum', 'web');
        $role->givePermissionTo($permissions);
        $admin->assignRole($role);
    }
}
