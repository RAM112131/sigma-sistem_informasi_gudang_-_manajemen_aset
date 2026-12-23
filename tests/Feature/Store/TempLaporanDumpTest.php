<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\KategoriBarang;
use App\Models\Penerimaan;
use App\Models\Satuan;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class TempLaporanDumpTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_dump(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $uom = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $uom->getKey(),
            'kode' => 'RPT-001',
            'nama' => 'Kunci Pas',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $supplier = Supplier::query()->create(['nama' => 'CV Sumber Makmur', 'is_aktif' => true]);
        $receipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-001',
            'unit_bisnis_id' => $store->id,
            'supplier_id' => $supplier->id_supplier,
            'sumber_penerimaan' => 'supplier',
            'metode_pembayaran' => 'Transfer',
            'pemesan' => 'Bagian Pembelian',
            'pengambil_barang' => 'Kurir Ekspedisi',
            'tanggal_penerimaan' => '2026-12-16',
            'status' => 'posted',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_receipt' => 10,
            'qty_real' => 10,
            'qty_return' => 1,
            'pemakai' => 'TMS',
            'satuan_id' => $uom->id_satuan,
            'cost' => 2500,
            'total_netto' => 25000,
        ]);

        $user = $this->createUserWithPermissions(['store_laporan.export'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $preview = $this->actingAs($user)
            ->get(route('store.laporan.export.preview', [
                'jenis' => 'penerimaan',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest']);
        $preview->assertOk();
        $html = $preview->getContent();
        preg_match_all('/<th scope="col">(.*?)<\/th>/s', $html, $matches);
        fwrite(STDERR, "\nPREVIEW HEADINGS: ".json_encode($matches[1])."\n");

        $response = $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'penerimaan',
                'periode' => '2026-12',
            ]));
        $response->assertOk();
        $content = $response->getFile()->getPathname();
        $path = sys_get_temp_dir().'/temp_laporan_dump.xlsx';
        copy($content, $path);
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($path);
        fwrite(STDERR, "SHEETS: ".json_encode($spreadsheet->getSheetNames())."\n");
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            if ($sheet->getIndex() === 0 || $sheet->getTitle() === '16') {
                fwrite(STDERR, "SHEET {$sheet->getTitle()} highestRow={$sheet->getHighestRow()} highestCol={$sheet->getHighestColumn()}\n");
                foreach (range(1, min(6, $sheet->getHighestRow())) as $row) {
                    fwrite(STDERR, "ROW {$row}: ".json_encode($sheet->rangeToArray("A{$row}:".$sheet->getHighestColumn().$row, null, true, false)[0])."\n");
                }
            }
        }
    }
}
