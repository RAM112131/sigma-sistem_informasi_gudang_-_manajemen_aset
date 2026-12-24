<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Exports\PenerimaanStoreExport;
use App\Exports\PengeluaranStoreExport;
use App\Exports\PersediaanStoreExport;
use App\Exports\SemuaLaporanStoreExport;
use App\Exports\Sheets\LaporanTransaksiHarianSheet;
use App\Exports\Sheets\StokHarianSheet;
use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Laporan\LaporanQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class LaporanStoreControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_store_report_menu_renders_for_a_user_with_read_permission(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.read', 'store_laporan.export']);

        $this->actingAs($user)
            ->get(route('store.laporan.index'))
            ->assertOk()
            ->assertSeeText('Laporan Penerimaan Store')
            ->assertSeeText('Laporan Pengeluaran Store')
            ->assertSeeText('Laporan Persediaan Store');
    }

    public function test_store_report_export_returns_a_spreadsheet_for_a_valid_period(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);

        $this->travelTo('2026-12-16 10:00:00');
        $response = $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'laporan-persediaan-2026-12.xlsx',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_store_report_export_rejects_a_future_period(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.export']);

        $this->travelTo('2026-12-16 10:00:00');
        $this->actingAs($user)
            ->from(route('store.laporan.index'))
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'persediaan',
                'periode' => '2027-01',
            ]))
            ->assertSessionHasErrors(['periode']);
    }

    public function test_user_without_export_permission_cannot_download_store_report(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
            ]))
            ->assertRedirectToRoute('pending-access');
    }

    public function test_store_report_requires_a_resolved_store_unit_for_preview_and_export(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.export']);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
            ]))
            ->assertNotFound();
    }

    public function test_store_receipt_and_expense_reports_preview_and_export_only_own_unit_posted_documents(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $gu = $this->createUnitBisnis('TEST-GU', 'Gudang Umum', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-TRX-001',
            'nama' => 'Kunci Pas',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $supplier = Supplier::query()->create([
            'nama' => 'CV Sumber Makmur',
            'is_aktif' => true,
        ]);

        $receipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-001',
            'unit_bisnis_id' => $store->id,
            'supplier_id' => $supplier->id_supplier,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => '2026-12-16',
            'status' => 'posted',
            'nomor_pr_eksternal' => 'PR-001',
            'nomor_po_eksternal' => 'PO-001',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_receipt' => 10,
            'qty_real' => 10,
            'qty_return' => 1,
            'satuan_id' => $unitOfMeasure->id_satuan,
            'cost' => 2500,
            'total_netto' => 25000,
        ]);

        $draftReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-DRAFT',
            'unit_bisnis_id' => $store->id,
            'supplier_id' => $supplier->id_supplier,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => '2026-12-16',
            'status' => 'draft',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $draftReceipt->id,
            'barang_id' => $barang->id,
            'qty_receipt' => 2,
            'qty_real' => 2,
            'qty_return' => 0,
            'satuan_id' => $unitOfMeasure->id_satuan,
            'cost' => 2500,
            'total_netto' => 5000,
        ]);

        $otherReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-OTHER',
            'unit_bisnis_id' => $otherStore->id,
            'supplier_id' => $supplier->id_supplier,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => '2026-12-16',
            'status' => 'posted',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $otherReceipt->id,
            'barang_id' => $barang->id,
            'qty_receipt' => 3,
            'qty_real' => 3,
            'qty_return' => 0,
            'satuan_id' => $unitOfMeasure->id_satuan,
            'cost' => 2500,
            'total_netto' => 7500,
        ]);

        $staff = User::factory()->create(['name' => 'Staf Store Penguji']);
        $expense = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-001',
            'unit_bisnis_id' => $store->id,
            'jenis_penerima' => 'unit_bisnis',
            'unit_tujuan_id' => $gu->id,
            'tanggal_pengeluaran' => '2026-12-16',
            'pemohon' => 'Budi Pemohon',
            'petugas' => 'Sari Petugas',
            'unit_peminta_teks' => 'Line Produksi 2',
            'sumber_pencatatan' => 'bukti_kertas',
            'nomor_bukti_asal' => 'BA-001',
            'tanggal_bukti_asal' => '2026-12-15',
            'file_bukti_path' => 'pengeluaran_store/bukti-001.jpg',
            'pelaksana_fisik_id' => $staff->id,
            'dicatat_oleh' => $staff->id,
            'posted_by' => $staff->id,
            'posted_at' => '2026-12-16 10:05:00',
            'catatan' => 'Kirim ke Gudang Umum',
            'status' => 'posted',
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $expense->id,
            'barang_id' => $barang->id,
            'qty' => 4,
            'satuan_id' => $unitOfMeasure->id_satuan,
            'keterangan_detail' => 'Kabel untuk GU',
            'kategori_penggunaan' => 'operasional',
            'hpp_unit_snapshot' => 2500,
            'nilai_pengeluaran' => 10000,
        ]);

        $draftExpense = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-DRAFT',
            'unit_bisnis_id' => $store->id,
            'jenis_penerima' => 'unit_bisnis',
            'unit_tujuan_id' => $gu->id,
            'tanggal_pengeluaran' => '2026-12-16',
            'status' => 'draft',
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $draftExpense->id,
            'barang_id' => $barang->id,
            'qty' => 1,
            'satuan_id' => $unitOfMeasure->id_satuan,
            'hpp_unit_snapshot' => 2500,
            'nilai_pengeluaran' => 2500,
        ]);

        $otherExpense = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-OTHER',
            'unit_bisnis_id' => $otherStore->id,
            'jenis_penerima' => 'unit_bisnis',
            'unit_tujuan_id' => $gu->id,
            'tanggal_pengeluaran' => '2026-12-16',
            'status' => 'posted',
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $otherExpense->id,
            'barang_id' => $barang->id,
            'qty' => 1,
            'satuan_id' => $unitOfMeasure->id_satuan,
            'hpp_unit_snapshot' => 2500,
            'nilai_pengeluaran' => 2500,
        ]);

        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'penerimaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('LAPORAN PENERIMAAN STORE')
            ->assertSeeText('RCV-001')
            ->assertSeeText('CV Sumber Makmur')
            ->assertSeeText('2500')
            ->assertSeeText('25000')
            ->assertDontSeeText('PR-001')
            ->assertDontSeeText('PO-001')
            ->assertDontSeeText('RCV-DRAFT')
            ->assertDontSeeText('RCV-OTHER');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'pengeluaran',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('LAPORAN PENGELUARAN STORE')
            ->assertSeeText('OUT-001')
            ->assertSeeText('Gudang Umum')
            ->assertSeeText('Bukti Kertas')
            ->assertSeeText('BA-001')
            ->assertSeeText('Kabel untuk GU')
            ->assertSeeText('2500')
            ->assertSeeText('10000')
            ->assertDontSeeText('Budi Pemohon')
            ->assertDontSeeText('Sari Petugas')
            ->assertDontSeeText('bukti-001.jpg')
            ->assertDontSeeText('Kirim ke Gudang Umum')
            ->assertDontSeeText('OUT-DRAFT')
            ->assertDontSeeText('OUT-OTHER');

        $receiptHeadings = (new LaporanTransaksiHarianSheet('2026-12', 16, 'penerimaan', $store->id))->headings()[2];
        $this->assertSame([
            'No',
            'Tanggal Terima',
            'Nomor Penerimaan',
            'Supplier / Sumber',
            'Jenis Pembayaran',
            'Pemesan',
            'Pengambil / Kurir',
            'Kode Barang',
            'Nama Barang',
            'Satuan',
            'Qty Diterima',
            'Qty Real',
            'Qty Return',
            'Qty Bersih',
            'Harga per unit',
            'Total harga',
            'User / Pemakai',
        ], $receiptHeadings);

        $expenseSheet = new LaporanTransaksiHarianSheet('2026-12', 16, 'pengeluaran', $store->id);
        $expenseHeadings = $expenseSheet->headings()[2];
        $this->assertSame([
            'No',
            'Tanggal Pengeluaran',
            'Nomor Pengeluaran',
            'Kode Barang',
            'Nama Barang',
            'Jenis Barang',
            'Penerima / Bagian',
            'Qty Keluar',
            'Satuan',
            'Harga per unit',
            'Total harga',
            'Sumber Pencatatan',
            'No. Bukti Asal',
            'Keterangan',
        ], $expenseHeadings);
        $mappedExpense = array_combine(
            $expenseHeadings,
            $expenseSheet->map($expenseSheet->query()->firstOrFail()),
        );
        $this->assertSame('16/12/2026', $mappedExpense['Tanggal Pengeluaran']);
        $this->assertSame('OUT-001', $mappedExpense['Nomor Pengeluaran']);
        $this->assertSame('RPT-TRX-001', $mappedExpense['Kode Barang']);
        $this->assertSame('Kunci Pas', $mappedExpense['Nama Barang']);
        $this->assertSame('Perkakas', $mappedExpense['Jenis Barang']);
        $this->assertSame('Gudang Umum', $mappedExpense['Penerima / Bagian']);
        $this->assertEquals(4, (float) $mappedExpense['Qty Keluar']);
        $this->assertSame('Pcs', $mappedExpense['Satuan']);
        $this->assertEquals(2500, (float) $mappedExpense['Harga per unit']);
        $this->assertEquals(10000, (float) $mappedExpense['Total harga']);
        $this->assertSame('Bukti Kertas', $mappedExpense['Sumber Pencatatan']);
        $this->assertSame('BA-001', $mappedExpense['No. Bukti Asal']);
        $this->assertSame('Kabel untuk GU', $mappedExpense['Keterangan']);

        foreach (['penerimaan', 'pengeluaran'] as $jenis) {
            $response = $this->actingAs($user)
                ->get(route('store.laporan.export.generate', [
                    'jenis' => $jenis,
                    'periode' => '2026-12',
                ]));
            $response->assertOk();
            $this->assertStringContainsString(
                sprintf('laporan-%s-2026-12.xlsx', $jenis),
                (string) $response->headers->get('content-disposition'),
            );
        }
    }

    public function test_store_receipt_report_uses_concise_columns_without_unused_metadata(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-META-001',
            'nama' => 'Tang Kombinasi',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $supplier = Supplier::query()->create([
            'nama' => 'CV Metadata Jaya',
            'is_aktif' => true,
        ]);

        $receipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-META-001',
            'unit_bisnis_id' => $store->id,
            'supplier_id' => $supplier->id_supplier,
            'sumber_penerimaan' => 'supplier',
            'nomor_pr_eksternal' => 'PR-HAPUS',
            'nomor_po_eksternal' => 'PO-HAPUS',
            'pemesan' => 'Bagian Pembelian',
            'pengambil_barang' => 'Kurir Ekspedisi',
            'metode_pembayaran' => 'Transfer',
            'tanpa_surat_jalan' => true,
            'alasan_tanpa_sj' => 'Surat jalan menyusul',
            'tanggal_penerimaan' => '2026-12-16',
            'status' => 'posted',
            'catatan' => 'Catatan Supplier Uji',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_receipt' => 12,
            'qty_real' => 10,
            'qty_return' => 0,
            'kondisi' => 'Rusak dan Kurang',
            'qty_rusak' => 2,
            'qty_kurang' => 1,
            'qty_lebih' => 0,
            'pemakai' => 'TMS',
            'satuan_id' => $unitOfMeasure->id_satuan,
            'cost' => 1500,
            'total_netto' => 15000,
            'catatan' => 'Dus penyok',
        ]);

        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'penerimaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('LAPORAN PENERIMAAN STORE')
            ->assertSeeText('RCV-META-001')
            ->assertSeeText('CV Metadata Jaya')
            ->assertSeeText('Tang Kombinasi')
            ->assertSeeText('Jenis Pembayaran')
            ->assertSeeText('Pemesan')
            ->assertSeeText('Pengambil / Kurir')
            ->assertSeeText('User / Pemakai')
            ->assertSeeText('Transfer')
            ->assertSeeText('Bagian Pembelian')
            ->assertSeeText('Kurir Ekspedisi')
            ->assertSeeText('TMS')
            ->assertSeeText('1500')
            ->assertSeeText('15000')
            ->assertDontSeeText('No. PR Eksternal')
            ->assertDontSeeText('No. PO Eksternal')
            ->assertDontSeeText('PR-HAPUS')
            ->assertDontSeeText('PO-HAPUS')
            ->assertDontSeeText('Surat Jalan')
            ->assertDontSeeText('Rusak dan Kurang')
            ->assertDontSeeText('Dus penyok')
            ->assertDontSeeText('Catatan Supplier Uji');

        $sheet = new LaporanTransaksiHarianSheet('2026-12', 16, 'penerimaan', $store->id);
        $headings = $sheet->headings()[2];
        $this->assertNotContains('No. PR Eksternal', $headings);
        $this->assertNotContains('No. PO Eksternal', $headings);
        $mapped = array_combine($headings, $sheet->map($sheet->query()->first()));

        $this->assertSame('RCV-META-001', $mapped['Nomor Penerimaan']);
        $this->assertSame('CV Metadata Jaya', $mapped['Supplier / Sumber']);
        $this->assertSame('Transfer', $mapped['Jenis Pembayaran']);
        $this->assertSame('Bagian Pembelian', $mapped['Pemesan']);
        $this->assertSame('Kurir Ekspedisi', $mapped['Pengambil / Kurir']);
        $this->assertSame('RPT-META-001', $mapped['Kode Barang']);
        $this->assertSame('Tang Kombinasi', $mapped['Nama Barang']);
        $this->assertEquals(12, (float) $mapped['Qty Diterima']);
        $this->assertEquals(10, (float) $mapped['Qty Real']);
        $this->assertEquals(0, (float) $mapped['Qty Return']);
        $this->assertEquals(10, (float) $mapped['Qty Bersih']);
        $this->assertEquals(1500, (float) $mapped['Harga per unit']);
        $this->assertEquals(15000, (float) $mapped['Total harga']);
        $this->assertSame('TMS', $mapped['User / Pemakai']);
    }

    public function test_store_stock_report_uses_concise_inventory_columns_and_hpp_values(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-HPP-001',
            'nama' => 'Kunci Pas',
            'minimum_stok' => 10,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'nilai_persediaan' => 12500,
            'hpp_terakhir' => 2500,
            'is_aktif' => true,
        ]);
        MutasiStok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'tanggal' => '2026-12-01',
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'arah' => 'masuk',
            'referensi_type' => Stok::class,
            'referensi_id' => $stok->id,
            'qty_perubahan' => 5,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 5,
            'harga_satuan' => 2500,
            'nilai_mutasi' => 12500,
            'saldo_nilai_setelah' => 12500,
            'status' => 'posted',
        ]);
        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('HPP Akhir')
            ->assertSeeText('Nilai Akhir')
            ->assertSeeText('2500')
            ->assertSeeText('12500')
            ->assertDontSeeText('Harga per unit')
            ->assertDontSeeText('Total harga')
            ->assertDontSeeText('Saldo')
            ->assertDontSeeText('Qty Fisik')
            ->assertDontSeeText('Selisih');

        $preview = app(LaporanQueryService::class)->stokPerTanggalPreview('2026-12', 16, false, 10, $store->id);
        $previewRow = collect($preview['baris'])->firstWhere(
            static fn (object $row): bool => (int) $row->barang->id === (int) $barang->id
        );
        $this->assertNotNull($previewRow);
        $this->assertEquals(2500, $previewRow->harga_per_unit);
        $this->assertEquals(12500, $previewRow->total_harga);

        $queryRow = app(LaporanQueryService::class)
            ->stokPerTanggalQuery('2026-12', 16, false, $store->id)
            ->where('barangs.id', $barang->id)
            ->first();
        $this->assertNotNull($queryRow);
        $sheet = new StokHarianSheet('2026-12', 16, false, $store->id);
        $mapped = array_combine($sheet->headings()[2], $sheet->map($queryRow));
        $this->assertEquals(2500, (float) $mapped['HPP Akhir']);
        $this->assertEquals(12500, (float) $mapped['Nilai Akhir']);

        $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
            ]))
            ->assertOk();
    }

    public function test_store_inventory_report_only_lists_active_store_stock_and_uses_unit_minimum(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barangRestock = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-MIN-001',
            'nama' => 'Barang Restock',
            'minimum_stok' => 999,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $barangAman = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-MIN-002',
            'nama' => 'Barang Aman',
            'minimum_stok' => 999,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $barangNonaktif = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-MIN-003',
            'nama' => 'Barang Nonaktif',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $barangUnitLain = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-MIN-004',
            'nama' => 'Barang Unit Lain',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barangRestock->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'minimum_stok' => 10,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barangAman->id,
            'qty' => 20,
            'hpp_terakhir' => 1000,
            'minimum_stok' => 5,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barangNonaktif->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'minimum_stok' => 10,
            'is_aktif' => false,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barangUnitLain->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'minimum_stok' => 10,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('Barang Restock')
            ->assertSeeText('Barang Aman')
            ->assertDontSeeText('Barang Nonaktif')
            ->assertDontSeeText('Barang Unit Lain');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
                'hanya_perlu_restock' => 1,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('Barang Restock')
            ->assertDontSeeText('Barang Aman');
    }

    public function test_store_stock_report_does_not_use_global_master_price_or_another_units_hpp(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-HPP-NEG-001',
            'nama' => 'Meteran',
            'minimum_stok' => 10,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $ownStok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 0,
            'is_aktif' => true,
        ]);
        MutasiStok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'tanggal' => '2026-12-01',
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'arah' => 'masuk',
            'referensi_type' => Stok::class,
            'referensi_id' => $ownStok->id,
            'qty_perubahan' => 5,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 5,
            'harga_satuan' => 0,
            'nilai_mutasi' => 0,
            'saldo_nilai_setelah' => 0,
            'status' => 'posted',
        ]);
        $otherStok = Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barang->id,
            'qty' => 8,
            'nilai_persediaan' => 72000,
            'hpp_terakhir' => 9000,
            'is_aktif' => true,
        ]);
        MutasiStok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barang->id,
            'tanggal' => '2026-12-01',
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'arah' => 'masuk',
            'referensi_type' => Stok::class,
            'referensi_id' => $otherStok->id,
            'qty_perubahan' => 8,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 8,
            'harga_satuan' => 9000,
            'nilai_mutasi' => 72000,
            'saldo_nilai_setelah' => 72000,
            'status' => 'posted',
        ]);
        $this->travelTo('2026-12-16 10:00:00');

        $ownPreview = app(LaporanQueryService::class)->stokPerTanggalPreview('2026-12', 16, false, 10, $store->id);
        $ownRow = collect($ownPreview['baris'])->firstWhere(
            static fn (object $row): bool => (int) $row->barang->id === (int) $barang->id
        );
        $this->assertNotNull($ownRow);
        $this->assertEquals(0, $ownRow->harga_per_unit);
        $this->assertEquals(0, $ownRow->total_harga);

        $ownQueryRow = app(LaporanQueryService::class)
            ->stokPerTanggalQuery('2026-12', 16, false, $store->id)
            ->where('barangs.id', $barang->id)
            ->first();
        $this->assertNotNull($ownQueryRow);
        $ownSheet = new StokHarianSheet('2026-12', 16, false, $store->id);
        $mapped = array_combine($ownSheet->headings()[2], $ownSheet->map($ownQueryRow));
        $this->assertEquals(0, (float) $mapped['HPP Akhir']);
        $this->assertEquals(0, (float) $mapped['Nilai Akhir']);

        $otherPreview = app(LaporanQueryService::class)->stokPerTanggalPreview('2026-12', 16, false, 10, $otherStore->id);
        $otherRow = collect($otherPreview['baris'])->firstWhere(
            static fn (object $row): bool => (int) $row->barang->id === (int) $barang->id
        );
        $this->assertNotNull($otherRow);
        $this->assertEquals(9000, $otherRow->harga_per_unit);
        $this->assertEquals(72000, $otherRow->total_harga);
    }

    public function test_store_report_read_permission_can_view_menu_and_preview_but_cannot_export(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $user = $this->createUserWithPermissions(['store_laporan.read'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.index'))
            ->assertOk()
            ->assertSeeText('Laporan Penerimaan Store')
            ->assertSeeText('Laporan Pengeluaran Store')
            ->assertSeeText('Laporan Persediaan Store');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('LAPORAN PERSEDIAAN STORE')
            ->assertDontSeeText('Export Excel');

        $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
            ]))
            ->assertRedirectToRoute('store.laporan.index');
    }

    public function test_store_report_preview_rejects_date_beyond_available_days_for_all_report_types(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        foreach (['penerimaan', 'pengeluaran', 'persediaan'] as $jenis) {
            $this->actingAs($user)
                ->from(route('store.laporan.index'))
                ->get(route('store.laporan.export.preview', [
                    'jenis' => $jenis,
                    'periode' => '2026-12',
                    'tanggal' => 17,
                ]))
                ->assertSessionHasErrors(['tanggal']);
        }

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'penerimaan',
                'periode' => '2026-10',
                'tanggal' => 31,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();
    }

    public function test_store_report_exports_limit_sheets_to_available_days_in_the_period(): void
    {
        $this->travelTo('2026-12-16 10:00:00');

        $this->assertCount(16, (new PenerimaanStoreExport('2026-12', 1))->sheets());
        $this->assertCount(16, (new PengeluaranStoreExport('2026-12', 1))->sheets());
        $this->assertCount(16, (new PersediaanStoreExport('2026-12', false, 1))->sheets());

        $this->assertCount(31, (new PenerimaanStoreExport('2026-10', 1))->sheets());
        $this->assertCount(30, (new PengeluaranStoreExport('2026-11', 1))->sheets());
    }

    public function test_store_report_uses_today_for_current_month_and_full_calendar_for_previous_month(): void
    {
        $this->travelTo('2026-12-24 10:00:00');

        $queryService = app(LaporanQueryService::class);

        $this->assertSame(24, $queryService->jumlahHariTersediaDalamPeriode('2026-12'));
        $this->assertSame(30, $queryService->jumlahHariTersediaDalamPeriode('2026-11'));
        $this->assertCount(24, (new PenerimaanStoreExport('2026-12', 1))->sheets());
        $this->assertCount(30, (new PenerimaanStoreExport('2026-11', 1))->sheets());

        $currentMonthTitles = array_map(
            static fn (object $sheet): string => $sheet->title(),
            (new SemuaLaporanStoreExport('2026-12', false, 1))->sheets(),
        );
        $previousMonthTitles = array_map(
            static fn (object $sheet): string => $sheet->title(),
            (new SemuaLaporanStoreExport('2026-11', false, 1))->sheets(),
        );

        $this->assertSame('Penerimaan 24', $currentMonthTitles[23]);
        $this->assertCount(72, $currentMonthTitles);
        $this->assertSame('Penerimaan 30', $previousMonthTitles[29]);
        $this->assertCount(90, $previousMonthTitles);
    }

    public function test_store_inventory_report_includes_daily_hpp_columns_and_calculations(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RPT-HARIAN-001',
            'nama' => 'Palu',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 12,
            'nilai_persediaan' => 16000,
            'hpp_terakhir' => 1333.333333,
            'minimum_stok' => 2,
            'is_aktif' => true,
        ]);
        $mutations = [
            ['tanggal' => '2026-12-01', 'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL, 'arah' => 'masuk', 'qty_perubahan' => 10, 'harga_satuan' => 1000, 'nilai_mutasi' => 10000],
            ['tanggal' => '2026-12-16', 'jenis_mutasi' => MutasiStok::JENIS_MASUK, 'arah' => 'masuk', 'qty_perubahan' => 5, 'harga_satuan' => 2000, 'nilai_mutasi' => 10000],
            ['tanggal' => '2026-12-16', 'jenis_mutasi' => MutasiStok::JENIS_KELUAR, 'arah' => 'keluar', 'qty_perubahan' => -3, 'harga_satuan' => 1333.333333, 'nilai_mutasi' => -4000],
        ];
        foreach ($mutations as $mutation) {
            MutasiStok::query()->create([
                'unit_bisnis_id' => $store->id,
                'barang_id' => $barang->id,
                'referensi_type' => Stok::class,
                'referensi_id' => $stok->id,
                'status' => 'posted',
                ...$mutation,
            ]);
        }
        $this->travelTo('2026-12-16 10:00:00');

        $sheet = new StokHarianSheet('2026-12', 16, false, $store->id);
        $headings = $sheet->headings()[2];
        $this->assertSame([
            'Tanggal', 'Kode Barang', 'Nama Barang', 'Kategori', 'Satuan',
            'Qty Awal', 'HPP Awal', 'Nilai Awal', 'Qty Masuk', 'Nilai Masuk',
            'Qty Tersedia', 'Nilai Tersedia', 'HPP Rata-rata', 'Qty Keluar', 'Nilai Keluar',
            'Qty Akhir', 'HPP Akhir', 'Nilai Akhir', 'Ambang Minimum', 'Status',
        ], $headings);
        $this->assertNotContains('Saldo', $headings);
        $this->assertNotContains('Harga per unit', $headings);
        $this->assertNotContains('Total harga', $headings);
        $this->assertNotContains('Qty Fisik', $headings);
        $this->assertNotContains('Selisih', $headings);

        $mapped = array_combine($headings, $sheet->map($sheet->query()->firstOrFail()));
        $this->assertSame('16/12/2026', $mapped['Tanggal']);
        $this->assertEquals(10, (float) $mapped['Qty Awal']);
        $this->assertEquals(1000, (float) $mapped['HPP Awal']);
        $this->assertEquals(10000, (float) $mapped['Nilai Awal']);
        $this->assertEquals(5, (float) $mapped['Qty Masuk']);
        $this->assertEquals(10000, (float) $mapped['Nilai Masuk']);
        $this->assertEquals(15, (float) $mapped['Qty Tersedia']);
        $this->assertEquals(20000, (float) $mapped['Nilai Tersedia']);
        $this->assertEqualsWithDelta(1333.333333, (float) $mapped['HPP Rata-rata'], 0.000001);
        $this->assertEquals(3, (float) $mapped['Qty Keluar']);
        $this->assertEquals(4000, (float) $mapped['Nilai Keluar']);
        $this->assertEquals(12, (float) $mapped['Qty Akhir']);
        $this->assertEqualsWithDelta(1333.333333, (float) $mapped['HPP Akhir'], 0.000001);
        $this->assertEquals(16000, (float) $mapped['Nilai Akhir']);
        $this->assertEquals(2, (float) $mapped['Ambang Minimum']);
        $this->assertSame('Aman', $mapped['Status']);

        $this->actingAs($this->createUserWithPermissions(['store_laporan.read'], unitBisnis: $store))
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('HPP Rata-rata')
            ->assertSeeText('Nilai Akhir')
            ->assertSeeText('16000');
    }

    public function test_store_report_page_defaults_to_inventory_tab_and_current_available_date(): void
    {
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($this->createUserWithPermissions(['store_laporan.export']))
            ->get(route('store.laporan.index'))
            ->assertOk()
            ->assertViewHas('periode', '2026-12')
            ->assertViewHas('jenisAktif', 'persediaan')
            ->assertViewHas('tanggalAktif', 16)
            ->assertViewHas('canExport', true)
            ->assertSeeText('Penerimaan')
            ->assertSeeText('Pengeluaran')
            ->assertSeeText('Persediaan')
            ->assertSeeText('Export Excel');

        $this->actingAs($this->createUserWithPermissions(['store_laporan.export']))
            ->get(route('store.laporan.index', ['periode' => '2026-10', 'jenis' => 'penerimaan']))
            ->assertOk()
            ->assertViewHas('periode', '2026-10')
            ->assertViewHas('jenisAktif', 'penerimaan')
            ->assertViewHas('tanggalAktif', 1);
    }

    public function test_store_report_page_hides_export_controls_for_read_only_user(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $reader = $this->createUserWithPermissions(['store_laporan.read'], 'Store Report Reader', $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($reader)
            ->get(route('store.laporan.index'))
            ->assertOk()
            ->assertViewHas('canExport', false)
            ->assertSeeText('Laporan Penerimaan Store')
            ->assertSeeText('Laporan Pengeluaran Store')
            ->assertSeeText('Laporan Persediaan Store')
            ->assertDontSeeText('Export Excel');
    }

    public function test_store_report_all_export_groups_unique_sheets_per_type_and_date(): void
    {
        $this->travelTo('2026-12-16 10:00:00');

        $sheets = (new SemuaLaporanStoreExport('2026-12', false, 1))->sheets();
        $titles = array_map(static fn (object $sheet): string => $sheet->title(), $sheets);

        $this->assertCount(48, $sheets);
        $this->assertSame('Penerimaan 01', $titles[0]);
        $this->assertSame('Penerimaan 16', $titles[15]);
        $this->assertSame('Pengeluaran 01', $titles[16]);
        $this->assertSame('Persediaan 01', $titles[32]);
        $this->assertSame('Persediaan 16', $titles[47]);
        $this->assertCount(48, array_unique($titles));
        $this->assertCount(93, (new SemuaLaporanStoreExport('2026-10', false, 1))->sheets());
        $this->assertSame([], (new SemuaLaporanStoreExport('2027-01', false, 1))->sheets());
    }

    public function test_store_report_all_export_downloads_one_excel_workbook(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $exporter = $this->createUserWithPermissions(['store_laporan.export'], 'Store Report Exporter', $store);
        $this->travelTo('2026-12-16 10:00:00');

        $response = $this->actingAs($exporter)
            ->get(route('store.laporan.export.semua', ['periode' => '2026-12']));

        $response->assertOk();
        $this->assertStringContainsString(
            'laporan-store-2026-12.xlsx',
            (string) $response->headers->get('content-disposition'),
        );

        $this->actingAs($exporter)
            ->from(route('store.laporan.index'))
            ->get(route('store.laporan.export.semua', ['periode' => '2027-01']))
            ->assertSessionHasErrors(['periode']);
    }

    public function test_store_report_read_only_user_cannot_download_all_reports(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $reader = $this->createUserWithPermissions(['store_laporan.read'], 'Store Report All Reader', $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($reader)
            ->get(route('store.laporan.export.semua', ['periode' => '2026-12']))
            ->assertRedirectToRoute('store.laporan.index');
    }

    public function test_store_report_preview_includes_mobile_card_markup(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $user = $this->createUserWithPermissions(['store_laporan.read'], 'Store Report Preview Reader', $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'persediaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('data-laporan-preview', false)
            ->assertSee('laporan-desktop-table', false)
            ->assertSee('laporan-mobile-list', false)
            ->assertSeeText('Tidak ada data laporan untuk tanggal ini.');
    }
}
