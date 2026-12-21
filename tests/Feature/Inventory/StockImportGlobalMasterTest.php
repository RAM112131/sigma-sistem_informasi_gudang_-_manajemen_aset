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
}
