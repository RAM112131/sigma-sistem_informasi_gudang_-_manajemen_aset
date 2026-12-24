<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\DetailStokOpname;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\StokOpname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class ReportControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_read_request_renders_the_selected_month_report(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12']))
            ->assertOk();
    }

    public function test_export_request_downloads_the_selected_month_to_excel(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $response = $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.export-excel', [
                'period' => '2026-12',
                'tab' => 'mutasi',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'laporan-gudang-umum-2026-12-mutasi.xlsx',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_report_rejects_an_invalid_month(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->from(route('unit-bisnis.admin-gu.laporan.index'))
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-13']))
            ->assertSessionHasErrors(['period']);
    }

    public function test_stock_mutation_report_and_cache_are_scoped_to_the_assigned_unit(): void
    {
        $firstUnit = $this->createUnitBisnis('TEST-GU-REPORT-1', 'Gudang Umum Laporan Satu');
        $secondUnit = $this->createUnitBisnis('TEST-GU-REPORT-2', 'Gudang Umum Laporan Dua');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan Laporan']);
        $unit = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unit->getKey(),
            'kode' => 'REPORT-SCOPE-001',
            'nama' => 'Barang Laporan Scope',
            'harga_satuan' => 100,
            'is_aktif' => true,
        ]);
        $firstUser = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $firstUnit,
        );
        $secondUser = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $secondUnit,
        );

        foreach ([[$firstUnit->id, 3], [$secondUnit->id, 97]] as [$unitId, $quantity]) {
            MutasiStok::query()->create([
                'unit_bisnis_id' => $unitId,
                'barang_id' => $barang->getKey(),
                'tanggal' => '2026-11-30',
                'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                'arah' => 'masuk',
                'qty_perubahan' => $quantity,
                'saldo_sebelum' => 0,
                'saldo_sesudah' => $quantity,
                'harga_satuan' => 100,
                'nilai_mutasi' => $quantity * 100,
                'status' => 'posted',
            ]);
        }

        $url = route('unit-bisnis.admin-gu.laporan.index', [
            'period' => '2026-12',
            'tab' => 'mutasi',
            'unit_bisnis_id' => $secondUnit->id,
        ]);

        $this->actingAs($firstUser)
            ->get($url)
            ->assertOk()
            ->assertSee($firstUnit->nama)
            ->assertViewHas('report', static fn (array $report): bool => (float) $report['totals']['saldo_awal'] === 3.0);

        $this->actingAs($secondUser)
            ->get($url)
            ->assertOk()
            ->assertSee($secondUnit->nama)
            ->assertViewHas('report', static fn (array $report): bool => (float) $report['totals']['saldo_awal'] === 97.0);
    }

    public function test_other_report_tabs_only_include_the_assigned_units_records(): void
    {
        $firstUnit = $this->createUnitBisnis('TEST-GU-REPORT-TABS-1', 'Gudang Umum Tab Satu');
        $secondUnit = $this->createUnitBisnis('TEST-GU-REPORT-TABS-2', 'Gudang Umum Tab Dua');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan Tab Laporan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'REPORT-TABS-001',
            'nama' => 'Barang Tab Laporan',
            'harga_satuan' => 100,
            'is_aktif' => true,
        ]);
        $units = [
            [$firstUnit, 3, 2, 30, -1, 'Divisi Satu'],
            [$secondUnit, 7, 9, 70, -7, 'Divisi Dua'],
        ];

        foreach ($units as [$businessUnit, $receiptQty, $issueQty, $receiptValue, $difference, $divisionName]) {
            $receipt = Penerimaan::query()->create([
                'nomor_penerimaan' => 'RCV-'.str_replace(' ', '-', $divisionName),
                'unit_bisnis_id' => $businessUnit->id,
                'sumber_penerimaan' => 'supplier',
                'tanggal_penerimaan' => '2026-12-31',
                'status' => 'posted',
                'posted_at' => '2026-12-31 10:00:00',
            ]);
            DetailPenerimaan::query()->create([
                'penerimaan_id' => $receipt->getKey(),
                'barang_id' => $barang->getKey(),
                'qty_receipt' => $receiptQty,
                'qty_real' => $receiptQty,
                'cost' => 10,
                'total_netto' => $receiptValue,
            ]);

            $division = DivisiPeminta::query()->create([
                'unit_bisnis_id' => $businessUnit->id,
                'nama' => $divisionName,
                'is_aktif' => true,
            ]);
            $issue = Pengeluaran::query()->create([
                'nomor_pengeluaran' => 'OUT-'.str_replace(' ', '-', $divisionName),
                'unit_bisnis_id' => $businessUnit->id,
                'tanggal_pengeluaran' => '2026-12-31',
                'status' => 'posted',
                'posted_at' => '2026-12-31 11:00:00',
            ]);
            DetailPengeluaran::query()->create([
                'pengeluaran_id' => $issue->getKey(),
                'barang_id' => $barang->getKey(),
                'qty' => $issueQty,
                'divisi_peminta_id' => $division->getKey(),
                'kategori_penggunaan' => 'operasional',
                'hpp_unit_saat_transaksi' => 100,
                'nilai_pengeluaran' => $issueQty * 100,
            ]);

            $opname = StokOpname::query()->create([
                'nomor_opname' => 'SO-'.str_replace(' ', '-', $divisionName),
                'unit_bisnis_id' => $businessUnit->id,
                'tanggal_opname' => '2026-12-31 10:00:00',
                'periode' => '2026-12-01',
                'jenis_opname' => 'periodik',
                'status' => 'selesai',
            ]);
            DetailStokOpname::query()->create([
                'stok_opname_id' => $opname->getKey(),
                'barang_id' => $barang->getKey(),
                'qty_sistem' => abs($difference) + 1,
                'qty_fisik' => 1,
                'selisih_qty' => $difference,
                'hpp_referensi' => 100,
                'nilai_selisih' => $difference * 100,
                'alasan_selisih' => 'Hasil pemeriksaan fisik',
            ]);
        }

        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $firstUnit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'matriks']))
            ->assertOk()
            ->assertViewHas('report', static fn (array $report): bool => $report['totals']['qty'] === 2.0
                && array_column($report['divisions'], 'nama') === ['Divisi Satu']);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'pemasukan']))
            ->assertOk()
            ->assertViewHas('report', static fn (array $report): bool => $report['kpi']['total_value'] === 30.0);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'selisih']))
            ->assertOk()
            ->assertViewHas('report', static fn (array $report): bool => $report['totals']['difference_qty'] === -1.0);
    }
}
