<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\User;
use App\Services\Inventory\StockImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class StockImportGlobalMasterTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_stock_import_preserves_global_master_and_stores_unit_values_in_stok(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-IMPORT', 'Gudang Umum Import Stok', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas', 'is_aktif' => true]);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs', 'is_aktif' => true]);
        $user = User::factory()->create();

        $existing = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'IMP-EX-001',
            'nama' => 'Barang Lama Import',
            'minimum_stok' => 7,
            'harga_satuan' => 12500,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $existing->id,
            'qty' => 0,
            'minimum_stok' => 3,
            'hpp_terakhir' => 100,
            'is_aktif' => true,
        ]);

        $inactive = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'IMP-OFF-001',
            'nama' => 'Barang Nonaktif Import',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $inactive->id,
            'qty' => 0,
            'is_aktif' => false,
        ]);

        $legacyWithoutStok = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'IMP-LEGACY-001',
            'nama' => 'Barang Tanpa Baris Stok',
            'is_aktif' => true,
        ]);

        $rows = [
            [
                'row' => 1,
                'kode_barang' => 'IMP-EX-001',
                'nama_barang' => 'Barang Lama Import',
                'kategori' => 'Perkakas',
                'satuan' => 'pcs',
                'qty' => '5',
                'harga_satuan' => '9000',
                'minimum_stok' => '2',
                'lokasi' => '',
                'catatan' => 'Saldo awal',
            ],
            [
                'row' => 2,
                'kode_barang' => 'IMP-NEW-001',
                'nama_barang' => 'Barang Baru Import',
                'kategori' => 'Perkakas',
                'satuan' => 'pcs',
                'qty' => '4',
                'harga_satuan' => '5000',
                'minimum_stok' => '4',
                'lokasi' => '',
                'catatan' => 'Saldo awal',
            ],
            [
                'row' => 3,
                'kode_barang' => 'IMP-OFF-001',
                'nama_barang' => 'Barang Nonaktif Import',
                'kategori' => 'Perkakas',
                'satuan' => 'pcs',
                'qty' => '1',
                'harga_satuan' => '1000',
                'minimum_stok' => '1',
                'lokasi' => '',
                'catatan' => 'Saldo awal',
            ],
            [
                'row' => 4,
                'kode_barang' => 'IMP-OTHER-001',
                'nama_barang' => 'Barang Lama Import',
                'kategori' => 'Perkakas',
                'satuan' => 'pcs',
                'qty' => '1',
                'harga_satuan' => '1000',
                'minimum_stok' => '1',
                'lokasi' => '',
                'catatan' => 'Saldo awal',
            ],
        ];

        $service = app(StockImportService::class);

        $catalogCodes = collect($service->getCatalogSnapshot('unit_bisnis', $unit->id))
            ->pluck('kode_barang')
            ->all();
        $this->assertContains('IMP-EX-001', $catalogCodes);
        $this->assertContains('IMP-LEGACY-001', $catalogCodes);
        $this->assertNotContains('IMP-OFF-001', $catalogCodes);

        $analysis = $service->analyzeImportRows($rows, 'unit_bisnis', $unit->id);
        $this->assertSame('ok', $analysis['rows'][0]['status']);
        $this->assertSame('new', $analysis['rows'][1]['status']);
        $this->assertSame('error', $analysis['rows'][2]['status']);
        $this->assertSame('error', $analysis['rows'][3]['status']);

        $result = $service->importRows($rows, 'unit_bisnis', (int) $user->id, '2026-12-01', 'Import awal', $unit->id);

        $this->assertSame(2, $result['success_count']);
        $this->assertSame(1, $result['created_count']);
        $this->assertCount(2, $result['error_rows']);
        $this->assertStringContainsString('dinonaktifkan', $result['error_rows'][0]['error']);
        $this->assertStringContainsString('Nama', $result['error_rows'][1]['error']);

        $existing->refresh();
        $this->assertSame(7, (int) $existing->minimum_stok);
        $this->assertEquals(12500, (float) $existing->harga_satuan);

        $existingStok = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $existing->id)
            ->firstOrFail();
        $this->assertSame('5.0000', (string) $existingStok->qty);
        $this->assertSame('2.0000', (string) $existingStok->minimum_stok);
        $this->assertSame('9000.000000', (string) $existingStok->hpp_terakhir);
        $this->assertTrue($existingStok->is_aktif);

        $newBarang = Barang::query()->where('kode', 'IMP-NEW-001')->firstOrFail();
        $this->assertSame(0, (int) $newBarang->minimum_stok);
        $this->assertEquals(0, (float) $newBarang->harga_satuan);

        $newStok = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $newBarang->id)
            ->firstOrFail();
        $this->assertSame('4.0000', (string) $newStok->qty);
        $this->assertSame('4.0000', (string) $newStok->minimum_stok);
        $this->assertSame('5000.000000', (string) $newStok->hpp_terakhir);
        $this->assertTrue($newStok->is_aktif);

        $this->assertSame(2, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
            ->count());

        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $inactive->id,
            'is_aktif' => false,
            'qty' => 0,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $legacyWithoutStok->id,
        ]);
    }

    public function test_store_stock_import_accepts_harga_per_unit_without_overwriting_global_master(): void
    {
        Cache::flush();
        $store = $this->createUnitBisnis('TEST-STORE-IMPORT', 'Tamanhati Store Import', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas Store', 'is_aktif' => true]);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs', 'is_aktif' => true]);
        $user = User::factory()->create();

        $existing = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-IMP-001',
            'nama' => 'Barang Store Import',
            'minimum_stok' => 9,
            'harga_satuan' => 12000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $existing->id,
            'qty' => 0,
            'minimum_stok' => 3,
            'hpp_terakhir' => 0,
            'is_aktif' => true,
        ]);

        $rows = [
            [
                'row' => 1,
                'kode_barang' => 'STORE-IMP-001',
                'nama_barang' => 'Barang Store Import',
                'kategori' => 'Perkakas Store',
                'satuan' => 'pcs',
                'qty' => '5',
                'harga_satuan' => '7000',
                'minimum_stok' => '4',
                'lokasi' => '',
                'catatan' => 'Saldo awal Store',
            ],
            [
                'row' => 2,
                'kode_barang' => 'STORE-IMP-NEW-001',
                'nama_barang' => 'Barang Store Baru',
                'kategori' => 'Perkakas Store',
                'satuan' => 'pcs',
                'qty' => '2',
                'harga_satuan' => '3500',
                'minimum_stok' => '1',
                'lokasi' => '',
                'catatan' => 'Saldo awal Store',
            ],
        ];

        $service = app(StockImportService::class);
        $analysis = $service->analyzeImportRows($rows, 'store', $store->id);
        $this->assertSame('ok', $analysis['rows'][0]['status']);
        $this->assertSame('new', $analysis['rows'][1]['status']);

        $result = $service->importRows($rows, 'store', (int) $user->id, '2026-12-01', 'Import stok awal Store', $store->id);
        $this->assertSame(2, $result['success_count']);
        $this->assertSame(1, $result['created_count']);

        $existing->refresh();
        $this->assertSame(9, (int) $existing->minimum_stok);
        $this->assertEquals(12000, (float) $existing->harga_satuan);

        $existingStok = Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $existing->id)
            ->firstOrFail();
        $this->assertEquals(5, (float) $existingStok->qty);
        $this->assertEquals(7000, (float) $existingStok->hpp_terakhir);
        $this->assertEquals(35000, (float) $existingStok->nilai_persediaan);

        $newBarang = Barang::query()->where('kode', 'STORE-IMP-NEW-001')->firstOrFail();
        $this->assertEquals(0, (float) $newBarang->harga_satuan);
        $newStok = Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $newBarang->id)
            ->firstOrFail();
        $this->assertEquals(3500, (float) $newStok->hpp_terakhir);
        $this->assertEquals(7000, (float) $newStok->nilai_persediaan);

        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $existing->id,
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'harga_satuan' => 7000,
            'nilai_mutasi' => 35000,
            'saldo_nilai_setelah' => 35000,
            'arah' => 'masuk',
            'status' => 'posted',
        ]);
    }

    public function test_stock_import_without_category_and_unit_uses_master_or_protected_placeholders(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-PH', 'Tamanhati Store Placeholder', 'store');
        $gu = $this->createUnitBisnis('TEST-GU-PH', 'Sukahati Placeholder', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Kemasan', 'is_aktif' => true]);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pack', 'nama_panjang' => 'Pack', 'is_aktif' => true]);
        $user = User::factory()->create();

        $existing = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'EX-MIN-001',
            'nama' => 'Barang Lama Minimal',
            'is_aktif' => true,
        ]);

        $rows = [
            [
                'row' => 1,
                'kode_barang' => 'EX-MIN-001',
                'nama_barang' => 'Barang Lama Minimal',
                'qty' => '5',
                'harga_satuan' => '1000',
            ],
            [
                'row' => 2,
                'kode_barang' => 'NEW-MIN-001',
                'nama_barang' => 'Barang Baru Tanpa Kategori Satuan',
                'qty' => '3',
                'harga_satuan' => '2000',
            ],
        ];

        $service = app(StockImportService::class);
        $analysis = $service->analyzeImportRows($rows, 'store', $store->id);

        $this->assertSame('ok', $analysis['rows'][0]['status']);
        $this->assertSame('Kemasan', $analysis['rows'][0]['kategori']);
        $this->assertSame('Pack', $analysis['rows'][0]['satuan']);
        $this->assertFalse($analysis['rows'][0]['needs_master_completion']);

        $this->assertSame('new', $analysis['rows'][1]['status']);
        $this->assertSame(KategoriBarang::PLACEHOLDER_NAME, $analysis['rows'][1]['kategori']);
        $this->assertSame(Satuan::PLACEHOLDER_NAME, $analysis['rows'][1]['satuan']);
        $this->assertTrue($analysis['rows'][1]['needs_master_completion']);
        $this->assertSame(1, $analysis['summary']['needs_completion']);

        $result = $service->importRows($rows, 'store', (int) $user->id, '2026-12-01', 'Import minimal', $store->id);
        $this->assertSame(2, $result['success_count']);
        $this->assertSame(1, $result['created_count']);

        $existing->refresh();
        $this->assertSame($category->getKey(), $existing->kategori_id);
        $this->assertSame($unitOfMeasure->getKey(), $existing->satuan_id);

        $newBarang = Barang::query()->with(['kategori', 'satuan'])->where('kode', 'NEW-MIN-001')->firstOrFail();
        $this->assertTrue($newBarang->needsMasterCompletion());
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $newBarang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $newBarang->id,
        ]);
    }
}
