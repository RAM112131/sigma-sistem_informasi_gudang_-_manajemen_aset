<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\DetailPengembalian;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Satuan;
use App\Services\AdminGu\Reports\DivisionMatrixReportService;
use App\Services\AdminGu\Reports\InboundSourceReportService;
use App\Services\AdminGu\Reports\OutboundDailyMatrixReportService;
use App\Services\AdminGu\Reports\StockMutationReportService;
use App\Services\Inventory\StockLedgerService;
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
            ->assertOk()
            ->assertSee('Laporan Gudang Umum')
            ->assertSee('Laporan Persediaan')
            ->assertSee('Qty Awal')
            ->assertSee('Qty Masuk')
            ->assertSee('Qty Keluar')
            ->assertSee('Qty Kembali')
            ->assertSee('Qty Akhir')
            ->assertSee('Rekap Pembelian')
            ->assertSee('Rekap Pemakaian')
            ->assertSee('Selisih & Rusak')
            ->assertDontSee('Valuasi Stok')
            ->assertDontSee('laporan-date-bar');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'pemasukan']))
            ->assertOk()
            ->assertSee('Rekap Pembelian & Penerimaan')
            ->assertSee('Per Barang')
            ->assertSee('Qty SJ')
            ->assertSee('Qty Fisik')
            ->assertSee('Kurang')
            ->assertSee('Lebih')
            ->assertSee('Rusak')
            ->assertSee('Harga Unit')
            ->assertSee('Catatan')
            ->assertSee('Matrix 01–31')
            ->assertDontSee('Ringkasan Dokumen');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'matriks']))
            ->assertOk()
            ->assertSee('Per Divisi')
            ->assertSee('Matrix 01–31');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'pengeluaran_matrix']))
            ->assertOk()
            ->assertSee('Per Divisi')
            ->assertSee('Matrix 01–31');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'selisih']))
            ->assertOk()
            ->assertSee('Selisih Stok Opname')
            ->assertSee('Barang Rusak (Pengembalian Divisi)');
    }

    public function test_report_pages_expose_mobile_cards_and_bottom_sheets(): void
    {
        $unit = $this->createUnitBisnis();
        $kategori = KategoriBarang::query()->create(['nama' => 'Kemasan Mobile', 'is_aktif' => true]);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram', 'is_aktif' => true]);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'MOB-001',
            'nama' => 'Barang Mobile',
            'minimum_stok' => 0,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 5,
            hargaAwal: 1000,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        foreach (['mutasi', 'pemasukan', 'matriks', 'pengeluaran_matrix', 'selisih'] as $tab) {
            $this->actingAs($user)
                ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => $tab]))
                ->assertOk()
                ->assertSee('laporan-desktop-table', false)
                ->assertSee('laporan-mobile-list', false)
                ->assertSee('gu-laporan-export-sheet')
                ->assertSee('gu-laporan-row-detail')
                ->assertSee('Export laporan ini')
                ->assertSee('Pusat Ekspor Laporan');
        }

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'mutasi']))
            ->assertOk()
            ->assertSee('laporan-mobile-card gu-laporan-mcard', false)
            ->assertSee('data-gu-laporan-detail', false)
            ->assertSee('Barang Mobile');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', [
                'period' => '2026-12',
                'tab' => 'pemasukan',
                'view' => 'matrix',
            ]))
            ->assertOk()
            ->assertSee('laporan-desktop-table', false)
            ->assertSee('laporan-mobile-list', false);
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

    public function test_last_day_of_month_transactions_are_synced_across_reports(): void
    {
        $unit = $this->createUnitBisnis('GU-EOM', 'Gudang Umum EOM');
        $kategori = KategoriBarang::query()->create(['nama' => 'Kemasan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'EOM-001',
            'nama' => 'Plastik EOM',
            'is_aktif' => true,
        ]);
        $divisi = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Jeroan',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 20,
            hargaAwal: 1000,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        // Outbound with timestamp on the last day of December 2026
        $issue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-EOM-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-31 10:00:00',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => '2026-12-31 10:00:00',
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $issue->id,
            'barang_id' => $barang->id,
            'divisi_peminta_id' => $divisi->id_divisi_peminta,
            'qty' => 10,
            'satuan_id' => $satuan->id_satuan,
            'hpp_unit_saat_transaksi' => 1000,
            'nilai_pengeluaran' => 10000,
        ]);

        // Usable return with timestamp on the last day of December 2026
        $return = Pengembalian::query()->create([
            'nomor_pengembalian' => 'RET-EOM-001',
            'unit_bisnis_id' => $unit->id,
            'divisi_peminta_id' => $divisi->id_divisi_peminta,
            'pengeluaran_asal_id' => $issue->id,
            'tanggal_pengembalian' => '2026-12-31 14:00:00',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => '2026-12-31 14:00:00',
        ]);
        $returnDetail = DetailPengembalian::query()->create([
            'pengembalian_id' => $return->id,
            'barang_id' => $barang->id,
            'qty_dikembalikan' => 3,
            'qty_layak_pakai' => 3,
            'qty_rusak' => 0,
            'kondisi' => 'layak',
            'nilai_unit_referensi' => 1000,
        ]);
        app(StockLedgerService::class)->recordAdjustment(
            unit: $unit,
            barang: $barang,
            deltaQty: 3,
            jenisMutasi: 'retur',
            tanggal: '2026-12-31',
            referensiType: Pengembalian::class,
            referensiId: $return->id,
            referensiDetailId: $returnDetail->id,
            catatan: 'Retur EOM',
            userId: $user->id,
            hargaSatuan: 1000,
        );

        $outboundMatrix = app(OutboundDailyMatrixReportService::class)
            ->report($unit->id, '2026-12', ['search' => ''], paginate: false);
        $this->assertSame(10.0, (float) $outboundMatrix['totals']['qty']);

        $divisionMatrix = app(DivisionMatrixReportService::class)
            ->report($unit->id, '2026-12', ['search' => ''], paginate: false);
        $this->assertSame(7.0, (float) $divisionMatrix['totals']['qty']);

        $mutasiDec = app(StockMutationReportService::class)
            ->report($unit->id, '2026-12', ['search' => ''], paginate: false);
        $mutasiJan = app(StockMutationReportService::class)
            ->report($unit->id, '2027-01', ['search' => ''], paginate: false);

        $this->assertSame(10.0, (float) $mutasiDec['totals']['keluar_bersih']);
        $this->assertSame(3.0, (float) $mutasiDec['totals']['retur_layak']);
        $this->assertSame(13.0, (float) $mutasiDec['totals']['saldo_akhir']);
        $this->assertSame(
            (float) $mutasiDec['totals']['saldo_akhir'],
            (float) $mutasiJan['totals']['saldo_awal'],
        );

        $mutasiPast = app(StockMutationReportService::class)
            ->report($unit->id, '2023-01', ['search' => ''], paginate: false);
        $this->assertSame(0.0, (float) $mutasiPast['totals']['saldo_awal']);
        $this->assertSame(0.0, (float) $mutasiPast['totals']['nilai_stok']);
        $this->assertSame(0.0, (float) ($mutasiPast['items'][0]['hpp'] ?? 0));
    }

    public function test_inbound_source_kpi_includes_non_store_lainnya_receipts(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $kategori = KategoriBarang::query()->create(['nama' => 'Lainnya', 'is_aktif' => true]);
        $satuan = Satuan::query()->create(['nama' => 'Pieces', 'nama_panjang' => 'Pieces', 'is_aktif' => true]);
        $barang = Barang::query()->create([
            'kode' => 'LNY-001',
            'nama' => 'Barang Lainnya',
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'minimum_stok' => 0,
            'harga_satuan' => 30000,
            'is_aktif' => true,
        ]);

        $penerimaan = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-LNY-001',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'lainnya',
            'tanggal_penerimaan' => '2027-01-02',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => '2027-01-02 09:00:00',
        ]);

        DetailPenerimaan::query()->create([
            'penerimaan_id' => $penerimaan->id,
            'barang_id' => $barang->id,
            'satuan_id' => $satuan->getKey(),
            'qty_receipt' => 28,
            'qty_real' => 28,
            'cost' => 30000,
            'total_netto' => 840000,
        ]);

        $report = app(InboundSourceReportService::class)->report(
            $unit->id,
            '2027-01',
            ['view' => 'supplier'],
            paginate: false,
        );

        $this->assertSame(840000.0, (float) $report['kpi']['purchase_value']);
        $this->assertSame(840000.0, (float) $report['kpi']['total_value']);
        $this->assertSame(1, (int) $report['kpi']['purchase_documents']);
        $this->assertSame(840000.0, (float) collect($report['items'])->sum('total_value'));
    }

    public function test_inbound_source_includes_store_outbound_number_without_error(): void
    {
        $storeUnit = $this->createUnitBisnis('STR-TEST', 'Tamanhati Store');
        $guUnit = $this->createUnitBisnis('SKH-TEST', 'Sukahati');
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $guUnit,
        );
        $kategori = KategoriBarang::query()->create(['nama' => 'Kemasan', 'is_aktif' => true]);
        $satuan = Satuan::query()->create(['nama' => 'Pack', 'nama_panjang' => 'Pack', 'is_aktif' => true]);
        $barang = Barang::query()->create([
            'kode' => 'KMS-001',
            'nama' => 'Plastik Packing',
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'minimum_stok' => 0,
            'harga_satuan' => 25000,
            'is_aktif' => true,
        ]);

        $storeOutbound = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-STR-20270102-0001',
            'unit_bisnis_id' => $storeUnit->id,
            'unit_tujuan_id' => $guUnit->id,
            'jenis_penerima' => 'internal_store',
            'tanggal_pengeluaran' => '2027-01-02',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => '2027-01-02 08:00:00',
        ]);

        $penerimaan = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-STR-20270102-0001',
            'unit_bisnis_id' => $guUnit->id,
            'pengeluaran_store_id' => $storeOutbound->id,
            'sumber_penerimaan' => 'store',
            'tanggal_penerimaan' => '2027-01-02',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => '2027-01-02 09:00:00',
        ]);

        DetailPenerimaan::query()->create([
            'penerimaan_id' => $penerimaan->id,
            'barang_id' => $barang->id,
            'satuan_id' => $satuan->getKey(),
            'qty_receipt' => 10,
            'qty_real' => 10,
            'cost' => 25000,
            'total_netto' => 250000,
        ]);

        $report = app(InboundSourceReportService::class)->report(
            $guUnit->id,
            '2027-01',
            ['view' => 'supplier'],
            paginate: false,
        );

        $this->assertSame(250000.0, (float) $report['kpi']['store_value']);
        $this->assertSame(['OUT-STR-20270102-0001'], $report['items'][0]['nomor_pengeluaran']);
    }

    public function test_switching_months_returns_distinct_period_labels_and_data(): void
    {
        $unit = $this->createUnitBisnis('SKH-MONTH', 'Sukahati');
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $kategori = KategoriBarang::query()->create(['nama' => 'Umum', 'is_aktif' => true]);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces', 'is_aktif' => true]);
        $barang = Barang::query()->create([
            'kode' => 'DEC-001',
            'nama' => 'Barang Desember',
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'minimum_stok' => 0,
            'harga_satuan' => 30000,
            'is_aktif' => true,
        ]);

        $penerimaan = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-DEC-001',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'lainnya',
            'tanggal_penerimaan' => '2026-12-20',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => '2026-12-20 09:00:00',
        ]);

        DetailPenerimaan::query()->create([
            'penerimaan_id' => $penerimaan->id,
            'barang_id' => $barang->id,
            'satuan_id' => $satuan->getKey(),
            'qty_receipt' => 30,
            'qty_real' => 28,
            'cost' => 30000,
            'total_netto' => 840000,
        ]);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['tab' => 'pemasukan', 'view' => 'supplier', 'period' => '2026-12']))
            ->assertOk()
            ->assertSee('Desember 2026')
            ->assertSee('DEC-001');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['tab' => 'pemasukan', 'view' => 'supplier', 'period' => '2027-01']))
            ->assertOk()
            ->assertSee('Januari 2027')
            ->assertDontSee('DEC-001');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['tab' => 'pemasukan', 'view' => 'supplier', 'period' => '2026-06']))
            ->assertOk()
            ->assertSee('Juni 2026')
            ->assertDontSee('DEC-001');
    }
}
