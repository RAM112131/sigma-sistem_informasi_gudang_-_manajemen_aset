<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailStokOpname;
use App\Models\HppHistory;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\StokOpname;
use App\Services\UnitBisnis\DailyHppReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DailyHppControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_hpp_harian_lists_only_the_selected_unit_and_date(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-1', 'Gudang Umum Satu');
        $otherUnit = $this->createUnitBisnis('TEST-HPP-GU-2', 'Gudang Umum Dua');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-GU-001',
            'nama' => 'Beras',
            'is_aktif' => true,
        ]);
        $otherBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-GU-002',
            'nama' => 'Gula',
            'is_aktif' => true,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal_efektif' => '2026-12-10',
            'qty_awal' => 2,
            'nilai_awal' => 200,
            'qty_beli' => 3,
            'nilai_beli' => 315,
            'qty_tersedia' => 5,
            'nilai_tersedia' => 515,
            'hpp_harian' => 103,
            'qty_keluar' => 1,
            'nilai_keluar' => 103,
            'qty_akhir' => 4,
            'nilai_akhir' => 412,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $otherBarang->id,
            'tanggal_efektif' => '2026-12-10',
            'hpp_harian' => 500,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $otherBarang->id,
            'tanggal_efektif' => '2026-12-09',
            'hpp_harian' => 600,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '2026-12-10']))
            ->assertOk()
            ->assertSee('HPP Harian')
            ->assertSee('Beras')
            ->assertSee('Rp 103,0000')
            ->assertDontSee('Hitung ulang HPP')
            ->assertDontSee('Gula');
    }

    public function test_hpp_harian_requires_stock_read_or_update_permission(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-AUTH', 'Gudang Umum HPP');
        $user = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian'))
            ->assertRedirectToRoute('unit-bisnis.admin-gu.dashboard')
            ->assertSessionHas('error');
    }

    public function test_hpp_harian_validates_the_selected_date(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-DATE', 'Gudang Umum HPP Tanggal');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '10-12-2026']))
            ->assertSessionHasErrors('tanggal');
    }

    public function test_hpp_harian_defaults_to_the_latest_result_and_carries_forward_active_balance(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-CARRY', 'Gudang Umum HPP Carry');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-CARRY-001',
            'nama' => 'Beras Carry',
            'is_aktif' => true,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal_efektif' => '2026-12-10',
            'qty_awal' => 2,
            'hpp_awal' => 100,
            'nilai_awal' => 200,
            'qty_tersedia' => 5,
            'nilai_tersedia' => 515,
            'hpp_harian' => 103,
            'qty_akhir' => 4,
            'nilai_akhir' => 412,
            'calculated_at' => '2026-12-10 15:30:00',
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal_efektif' => '2026-12-20',
            'qty_akhir' => 99,
            'nilai_akhir' => 9999,
            'hpp_harian' => 101,
        ]);
        $opname = StokOpname::query()->create([
            'nomor_opname' => 'OPN-HPP-CARRY-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_opname' => '2026-12-12 16:00:00',
            'status' => 'selesai',
        ]);
        DetailStokOpname::query()->create([
            'stok_opname_id' => $opname->getKey(),
            'barang_id' => $barang->getKey(),
            'qty_sistem' => 4,
            'qty_fisik' => 3.5,
            'selisih_qty' => -0.5,
            'hpp_referensi' => 103,
            'nilai_selisih' => -51.5,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian'))
            ->assertOk()
            ->assertSee('value="2026-12-20"', false);

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '2026-12-12']))
            ->assertOk()
            ->assertSee('Saldo dibawa dari')
            ->assertSee('HPP dibawa')
            ->assertSee('412,00')
            ->assertSee('3,5')
            ->assertSee('-0,5')
            ->assertSee('-51,50')
            ->assertSee('Tidak ada penerimaan pada tanggal kalkulasi');

        $summary = app(DailyHppReportService::class)->summaryForDate($unit->id, '2026-12-12');

        $this->assertSame(1, $summary['barang_count']);
        $this->assertEquals(4, $summary['qty_awal']);
        $this->assertEquals(412, $summary['nilai_awal']);
        $this->assertEquals(4, $summary['qty_tersedia']);
        $this->assertEquals(412, $summary['nilai_tersedia']);
        $this->assertEquals(4, $summary['qty_akhir']);
        $this->assertEquals(412, $summary['nilai_akhir']);
    }

    public function test_user_with_stock_update_permission_can_recalculate_a_unit_hpp_history(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-RERUN', 'Gudang Umum HPP Ulang');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-RERUN-001',
            'nama' => 'Beras Hitung Ulang',
            'is_aktif' => true,
        ]);
        MutasiStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal' => '2026-12-10',
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'arah' => 'masuk',
            'qty_perubahan' => 2,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 2,
            'harga_satuan' => 100,
            'nilai_mutasi' => 200,
            'saldo_nilai_setelah' => 200,
            'status' => 'posted',
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal_efektif' => '2026-12-10',
            'qty_akhir' => 1,
            'nilai_akhir' => 90,
            'hpp_harian' => 90,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.update'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.stok.hpp-harian.recalculate'), [
                'barang_id' => $barang->getKey(),
                'tanggal' => '2026-12-10',
                'tanggal_tampilan' => '2026-12-10',
            ])
            ->assertRedirect(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '2026-12-10']))
            ->assertSessionHas('success');

        $history = HppHistory::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->firstOrFail();

        $this->assertSame(2, $history->versi_kalkulasi);
        $this->assertSame($user->getKey(), $history->calculated_by);
        $this->assertEquals(2, $history->qty_akhir);
        $this->assertEquals(200, $history->nilai_akhir);

        $otherUnit = $this->createUnitBisnis('TEST-HPP-GU-OTHER-RERUN', 'Gudang Umum Lain');
        $otherBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-RERUN-OTHER',
            'nama' => 'Barang Unit Lain',
            'is_aktif' => true,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $otherBarang->id,
            'tanggal_efektif' => '2026-12-10',
        ]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.stok.hpp-harian.recalculate'), [
                'barang_id' => $otherBarang->getKey(),
                'tanggal' => '2026-12-10',
                'tanggal_tampilan' => '2026-12-10',
            ])
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '2026-12-10']))
            ->assertOk()
            ->assertSee('Hitung ulang HPP');
    }

    public function test_hpp_recalculation_requires_stock_update_permission(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-RERUN-AUTH', 'Gudang Umum HPP Ulang Auth');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum Read Only',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.stok.hpp-harian.recalculate'), [
                'barang_id' => 1,
                'tanggal' => '2026-12-10',
                'tanggal_tampilan' => '2026-12-10',
            ])
            ->assertForbidden();
    }
}
