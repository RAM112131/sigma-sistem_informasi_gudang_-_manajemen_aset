<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\HppHistory;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Services\UnitBisnis\DailyHppCalculationService;
use App\Services\UnitBisnis\DailyHppReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DailyHppCalculationServiceTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_daily_bucket_matches_excel_first_cost_lookup_for_all_same_day_issues(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-CALC', 'Gudang Umum Kalkulasi');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-EXCEL-001',
            'nama' => 'Beras Excel',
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

        $receipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-HPP-EXCEL-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_penerimaan' => '2026-12-10',
            'status' => 'posted',
            'posted_at' => '2026-12-10 08:00:00',
        ]);
        $firstCostRow = DetailPenerimaan::query()->create([
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_real' => 0,
            'cost' => 111,
            'urutan_sumber' => 1,
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_real' => 3,
            'cost' => 150,
            'urutan_sumber' => 2,
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_real' => 2,
            'cost' => 200,
            'urutan_sumber' => 3,
        ]);

        $issue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'ISS-HPP-EXCEL-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-10',
            'status' => 'posted',
            'posted_at' => '2026-12-10 12:00:00',
        ]);
        $issueDetails = collect([1, 1])->map(
            static fn (int $quantity): DetailPengeluaran => DetailPengeluaran::query()->create([
                'pengeluaran_id' => $issue->id,
                'barang_id' => $barang->id,
                'qty' => $quantity,
            ]),
        );

        $history = app(DailyHppCalculationService::class)
            ->recalculateDailyBucket($unit, (int) $barang->getKey(), '2026-12-10');

        $this->assertSame($firstCostRow->getKey(), $history->cost_source_detail_id);
        $this->assertEquals(5, $history->qty_beli);
        $this->assertEquals(111, $history->cost_vlookup);
        $this->assertEquals(555, $history->nilai_beli);
        $this->assertEquals(7, $history->qty_tersedia);
        $this->assertEquals(755, $history->nilai_tersedia);
        $this->assertEquals(107.857143, $history->hpp_harian);
        $this->assertEquals(2, $history->qty_keluar);
        $this->assertEquals(215.7143, $history->nilai_keluar);
        $this->assertEquals(5, $history->qty_akhir);
        $this->assertEquals(539.2857, $history->nilai_akhir);
        $this->assertTrue($history->has_multi_cost_warning);
        $this->assertSame(1, HppHistory::query()->count());

        foreach ($issueDetails as $detail) {
            $this->assertEquals(107.857143, $detail->fresh()->hpp_unit_saat_transaksi);
            $this->assertEquals(107.8571, $detail->fresh()->nilai_pengeluaran);
        }

        $summary = app(DailyHppReportService::class)->summaryForDate($unit->id, '2026-12-10');

        $this->assertSame(1, $summary['barang_count']);
        $this->assertEquals(2, $summary['qty_awal']);
        $this->assertEquals(5, $summary['qty_beli']);
        $this->assertEquals(555, $summary['nilai_beli']);
        $this->assertEquals(7, $summary['qty_tersedia']);
        $this->assertEquals(755, $summary['nilai_tersedia']);
        $this->assertEquals(2, $summary['qty_keluar']);
        $this->assertEquals(215.7143, $summary['nilai_keluar']);
        $this->assertEquals(5, $summary['qty_akhir']);
        $this->assertEquals(539.2857, $summary['nilai_akhir']);
    }
}
