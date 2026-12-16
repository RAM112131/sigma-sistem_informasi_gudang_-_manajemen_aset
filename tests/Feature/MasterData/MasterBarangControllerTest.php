<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class MasterBarangControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_adds_a_barang_to_the_master_data_catalog(): void
    {
        $unit = $this->createUnitBisnis();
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
            ])
            ->assertRedirect(route('master.barang.index'));

        $barang = Barang::query()->where('kode', 'ITM-001')->firstOrFail();
        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'nama' => 'Kunci Pas',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
        ]);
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
        $user = $this->createUserWithPermissions(['barang.update']);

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
    }

    public function test_toggle_request_deactivates_a_barang(): void
    {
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
        $user = $this->createUserWithPermissions(['barang.update']);

        $this->actingAs($user)
            ->patch(route('master.barang.toggle', $barang))
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseHas('barangs', ['id' => $barang->id, 'is_aktif' => false]);
    }

    public function test_delete_request_removes_barang_from_the_catalog(): void
    {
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
        $user = $this->createUserWithPermissions(['barang.delete']);

        $this->actingAs($user)
            ->delete(route('master.barang.destroy', $barang))
            ->assertRedirect(route('master.barang.index'));

        $this->assertDatabaseMissing('barangs', ['id' => $barang->id]);
    }

    public function test_barang_creation_requires_existing_category_and_unit_of_measure(): void
    {
        $user = $this->createUserWithPermissions(['barang.create']);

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
}
