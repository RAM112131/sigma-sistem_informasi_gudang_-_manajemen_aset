<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DetailPengembalian;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Satuan;
use App\Services\AdminGu\Reports\DivisionMatrixReportService;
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
            ->assertSee('Rekap & Laporan Gudang')
            ->assertSee('Stok & HPP')
            ->assertSee('Pembelian / Masuk')
            ->assertSee('Pengeluaran / Keluar')
            ->assertSee('Belum ada transaksi di');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'pembelian']))
            ->assertOk()
            ->assertSee('Pembelian / Barang Masuk');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12', 'tab' => 'pengeluaran']))
            ->assertOk()
            ->assertSee('Pengeluaran / Barang Keluar');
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
    }
}
