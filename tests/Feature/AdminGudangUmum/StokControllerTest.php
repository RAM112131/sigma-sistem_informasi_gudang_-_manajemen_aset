<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class StokControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_stock_update_permission_can_open_the_stock_listing(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-LIST', 'Gudang Umum Daftar');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.update'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.index'))
            ->assertOk()
            ->assertSee('Stok Saat Ini');
    }

    public function test_stock_metadata_update_does_not_change_physical_quantity_or_another_units_parameters(): void
    {
        $otherUnit = $this->createUnitBisnis('TEST-GU-1', 'Gudang Umum Satu');
        $assignedUnit = $this->createUnitBisnis('TEST-GU-2', 'Gudang Umum Dua');
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'STOCK-GU-001',
            'nama' => 'Kabel',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $barang->id,
            'qty' => 3,
            'minimum_stok' => 1,
            'hpp_terakhir' => 100,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $assignedUnit->id,
            'barang_id' => $barang->id,
            'qty' => 7,
            'minimum_stok' => 2,
            'hpp_terakhir' => 100,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.update'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );

        $this->actingAs($user)
            ->put(route('unit-bisnis.stok.update', $barang), [
                'nama' => 'Kabel Tembaga',
                'minimum_stok' => 4,
            ])
            ->assertRedirect(route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini']))
            ->assertSessionHas('success');

        $this->assertSame('Kabel Tembaga', $barang->fresh()->nama);
        $this->assertSame('7.0000', Stok::query()
            ->where('unit_bisnis_id', $assignedUnit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame('4.0000', Stok::query()
            ->where('unit_bisnis_id', $assignedUnit->id)
            ->where('barang_id', $barang->id)
            ->value('minimum_stok'));
        $this->assertSame('3.0000', Stok::query()
            ->where('unit_bisnis_id', $otherUnit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame('1.0000', Stok::query()
            ->where('unit_bisnis_id', $otherUnit->id)
            ->where('barang_id', $barang->id)
            ->value('minimum_stok'));
    }

    public function test_delete_request_deactivates_stock_only_for_the_assigned_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-GU-DELETE', 'Gudang Umum Hapus');
        $otherUnit = $this->createUnitBisnis('TEST-GU-KEEP', 'Gudang Umum Tetap');
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori Penghapusan']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'STOCK-GU-DELETE-001',
            'nama' => 'Barang Tetap Global',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $assignedUnit->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.delete'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );

        $this->actingAs($user)
            ->delete(route('unit-bisnis.stok.destroy', $barang))
            ->assertRedirect(route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini']));

        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $assignedUnit->id,
            'barang_id' => $barang->id,
            'is_aktif' => false,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
        $this->assertModelExists($barang);
    }

    public function test_initial_stock_is_recorded_once_in_the_unit_balance_and_ledger(): void
    {
        $unit = $this->createUnitBisnis();
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori Stok Awal']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'INITIAL-GU-001',
            'nama' => 'Kabel Data',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.import'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $payload = [
            'barang_id' => $barang->id,
            'qty' => 6,
            'harga_awal' => 250,
            'minimum_stok' => 2,
            'tanggal_acuan' => '2026-12-01',
            'catatan' => 'Saldo pembukaan',
        ];

        $this->actingAs($user)
            ->post(route('unit-bisnis.stok.awal.store'), $payload)
            ->assertRedirect(route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini']));

        $this->assertSame('6.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(1, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->count());

        $this->actingAs($user)
            ->from(route('unit-bisnis.stok.index'))
            ->post(route('unit-bisnis.stok.awal.store'), $payload)
            ->assertSessionHasErrors(['barang_id']);

        $this->assertSame('6.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(1, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->count());
    }

    public function test_saldo_awal_navigation_opens_the_manual_initial_stock_form(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-SALDO', 'Gudang Umum Saldo Awal');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.import'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.index', ['tab' => 'saldo_awal']))
            ->assertOk()
            ->assertSee('Tambah Stok Awal')
            ->assertSee('Simpan Stok Awal');
    }

    public function test_stock_card_remains_a_per_item_modal_action_on_the_stock_listing(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-KARTU', 'Gudang Umum Kartu Stok');
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'STOCK-GU-CARD-001',
            'nama' => 'Kabel Modal',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'minimum_stok' => 1,
            'hpp_terakhir' => 100,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.index', ['tab' => 'kartu_stok']))
            ->assertOk()
            ->assertSee('Stok Saat Ini')
            ->assertDontSee('Export CSV')
            ->assertSee('Lihat kartu stok Kabel Modal')
            ->assertSee('stock-card-modal')
            ->assertDontSee('unit-stock-tab-card')
            ->assertDontSee('Lokasi / Rak')
            ->assertDontSee('Lokasi Penyimpanan')
            ->assertDontSee('Pilih barang untuk melihat mutasi masuk, keluar, dan saldo per barang.');
    }
}
