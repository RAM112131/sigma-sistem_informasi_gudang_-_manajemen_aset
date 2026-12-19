<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class MasterBarangControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_adds_a_barang_to_the_master_data_catalog(): void
    {
        $unit = $this->createUnitBisnis('TEST-UNIT-CREATE', 'Unit Bisnis Create', 'unit_bisnis');
        $otherUnit = $this->createUnitBisnis('TEST-UNIT-OTHER', 'Unit Bisnis Lain', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $user = $this->createUserWithPermissions(['barang.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->post(route('master.barang.store'), [
                'kode' => 'itm-001',
                'nama' => 'Kunci Pas',
                'kategori_id' => $category->id,
                'satuan_id' => $unitOfMeasure->id,
                'deskripsi' => 'Ukuran 10 mm',
                'unit_bisnis_ids' => [$otherUnit->id],
            ])
            ->assertRedirect(route('master.barang.index'));

        $barang = Barang::query()->where('kode', 'ITM-001')->firstOrFail();
        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'nama' => 'Kunci Pas',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_non_super_admin_without_business_unit_cannot_create_master_item(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $user = $this->createUserWithPermissions(['barang.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.barang.store'), [
                'kode' => 'ITEM-NO-UNIT',
                'nama' => 'Barang Tanpa Unit',
                'kategori_id' => $category->id,
                'satuan_id' => $unitOfMeasure->id,
            ])
            ->assertSessionHasErrors(['unit_bisnis_ids']);

        $this->assertDatabaseMissing('barangs', ['kode' => 'ITEM-NO-UNIT']);
    }

    public function test_read_request_shows_the_barang_in_its_master_data_tab(): void
    {
        $unit = $this->createUnitBisnis();
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-READ-001',
            'nama' => 'Tang Baca',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['barang.read'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'barang']))
            ->assertOk()
            ->assertSee($barang->nama);
    }

    public function test_update_request_changes_barang_details(): void
    {
        $unit = $this->createUnitBisnis('TEST-UNIT-UPDATE', 'Unit Bisnis Update', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-UPDATE-001',
            'nama' => 'Kunci Pas',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $unit);
        $user = $this->createUserWithPermissions(['barang.update'], unitBisnis: $unit);

        $this->actingAs($user)
            ->put(route('master.barang.update', $barang), [
                'kode' => 'ITEM-UPDATE-001',
                'nama' => 'Kunci Pas Ring',
                'kategori_id' => $category->id,
                'satuan_id' => $unitOfMeasure->id,
                'is_aktif' => true,
                'deskripsi' => 'Ukuran 12 mm',
            ])
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'nama' => 'Kunci Pas Ring',
            'deskripsi' => 'Ukuran 12 mm',
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
    }

    public function test_non_super_admin_cannot_update_barang_registered_only_to_another_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-UNIT-ASSIGNED', 'Unit Bisnis Assigned', 'unit_bisnis');
        $otherUnit = $this->createUnitBisnis('TEST-UNIT-OTHER-UPDATE', 'Unit Bisnis Lain Update', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-OTHER-UNIT',
            'nama' => 'Barang Unit Lain',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $otherUnit);
        $user = $this->createUserWithPermissions(['barang.update'], unitBisnis: $assignedUnit);

        $this->actingAs($user)
            ->put(route('master.barang.update', $barang), [
                'kode' => 'ITEM-OTHER-UNIT',
                'nama' => 'Barang Diubah',
                'kategori_id' => $category->id,
                'satuan_id' => $unitOfMeasure->id,
                'is_aktif' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'nama' => 'Barang Unit Lain',
        ]);
    }

    public function test_non_super_admin_update_ignores_unit_scope_payload(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-UNIT-SCOPE', 'Unit Bisnis Scope', 'unit_bisnis');
        $otherUnit = $this->createUnitBisnis('TEST-UNIT-SCOPE-OTHER', 'Unit Bisnis Scope Lain', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-SCOPE-001',
            'nama' => 'Barang Scope',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $assignedUnit);
        $user = $this->createUserWithPermissions(['barang.update'], unitBisnis: $assignedUnit);

        $this->actingAs($user)
            ->put(route('master.barang.update', $barang), [
                'kode' => 'ITEM-SCOPE-001',
                'nama' => 'Barang Scope Diubah',
                'kategori_id' => $category->id,
                'satuan_id' => $unitOfMeasure->id,
                'is_aktif' => true,
                'unit_bisnis_ids' => [$otherUnit->id],
            ])
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'nama' => 'Barang Scope Diubah',
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $assignedUnit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_toggle_request_deactivates_a_barang(): void
    {
        $unit = $this->createUnitBisnis('TEST-UNIT-TOGGLE', 'Unit Bisnis Toggle', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-TOGGLE-001',
            'nama' => 'Barang Status',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $unit);
        $user = $this->createUserWithPermissions(['barang.update'], unitBisnis: $unit);

        $this->actingAs($user)
            ->patch(route('master.barang.toggle', $barang))
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseHas('barangs', ['id' => $barang->id, 'is_aktif' => false]);
    }

    public function test_non_super_admin_cannot_toggle_barang_registered_only_to_another_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-UNIT-TOGGLE-OWN', 'Unit Toggle Sendiri', 'unit_bisnis');
        $otherUnit = $this->createUnitBisnis('TEST-UNIT-TOGGLE-OTHER', 'Unit Toggle Lain', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-TOGGLE-OTHER',
            'nama' => 'Barang Toggle Unit Lain',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $otherUnit);
        $user = $this->createUserWithPermissions(['barang.update'], unitBisnis: $assignedUnit);

        $this->actingAs($user)
            ->patch(route('master.barang.toggle', $barang))
            ->assertForbidden();

        $this->assertDatabaseHas('barangs', ['id' => $barang->id, 'is_aktif' => true]);
    }

    public function test_delete_request_removes_barang_from_the_catalog(): void
    {
        $unit = $this->createUnitBisnis('TEST-UNIT-DELETE', 'Unit Bisnis Delete', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-DELETE-001',
            'nama' => 'Barang Hapus',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $unit);
        $user = $this->createUserWithPermissions(['barang.delete'], unitBisnis: $unit);

        $this->actingAs($user)
            ->delete(route('master.barang.destroy', $barang))
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseMissing('barangs', ['id' => $barang->id]);
    }

    public function test_non_super_admin_cannot_delete_barang_registered_only_to_another_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-UNIT-DELETE-OWN', 'Unit Delete Sendiri', 'unit_bisnis');
        $otherUnit = $this->createUnitBisnis('TEST-UNIT-DELETE-OTHER', 'Unit Delete Lain', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-DELETE-OTHER',
            'nama' => 'Barang Hapus Unit Lain',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $otherUnit);
        $user = $this->createUserWithPermissions(['barang.delete'], unitBisnis: $assignedUnit);

        $this->actingAs($user)
            ->delete(route('master.barang.destroy', $barang))
            ->assertForbidden();

        $this->assertDatabaseHas('barangs', ['id' => $barang->id]);
    }

    public function test_non_super_admin_cannot_delete_barang_shared_with_another_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-UNIT-SHARED', 'Unit Shared', 'unit_bisnis');
        $otherUnit = $this->createUnitBisnis('TEST-UNIT-SHARED-OTHER', 'Unit Shared Lain', 'unit_bisnis');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-SHARED-001',
            'nama' => 'Barang Dipakai Bersama',
            'is_aktif' => true,
        ]);
        $this->registerBarangToUnit($barang, $assignedUnit);
        $this->registerBarangToUnit($barang, $otherUnit);
        $user = $this->createUserWithPermissions(['barang.delete'], unitBisnis: $assignedUnit);

        $this->actingAs($user)
            ->delete(route('master.barang.destroy', $barang))
            ->assertForbidden();

        $this->assertDatabaseHas('barangs', ['id' => $barang->id]);
        $this->assertSame(2, Stok::query()->where('barang_id', $barang->id)->count());
    }

    public function test_super_admin_can_update_barang_without_unit_registration(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ITEM-GLOBAL-001',
            'nama' => 'Barang Global',
            'is_aktif' => true,
        ]);
        $superAdminRole = Role::findOrCreate('Super Admin', 'web');
        $user = User::factory()->create();
        $user->assignRole($superAdminRole);

        $this->actingAs($user)
            ->put(route('master.barang.update', $barang), [
                'kode' => 'ITEM-GLOBAL-001',
                'nama' => 'Barang Global Diubah',
                'kategori_id' => $category->id,
                'satuan_id' => $unitOfMeasure->id,
                'is_aktif' => true,
            ])
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'nama' => 'Barang Global Diubah',
        ]);
    }

    public function test_barang_creation_requires_existing_category_and_unit_of_measure(): void
    {
        $unit = $this->createUnitBisnis('TEST-UNIT-INVALID', 'Unit Invalid', 'unit_bisnis');
        $user = $this->createUserWithPermissions(['barang.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.barang.store'), [
                'kode' => 'ITEM-INVALID',
                'nama' => 'Barang Tanpa Kategori',
                'kategori_id' => 999,
                'satuan_id' => 999,
            ])
            ->assertSessionHasErrors(['kategori_id', 'satuan_id']);

        $this->assertDatabaseMissing('barangs', ['kode' => 'ITEM-INVALID']);
    }

    public function test_user_without_barang_permission_cannot_create_master_item(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('master.barang.store'), [])
            ->assertForbidden();
    }

    private function registerBarangToUnit(Barang $barang, UnitBisnis $unit, bool $isAktif = true): Stok
    {
        return Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'is_aktif' => $isAktif,
        ]);
    }
}
