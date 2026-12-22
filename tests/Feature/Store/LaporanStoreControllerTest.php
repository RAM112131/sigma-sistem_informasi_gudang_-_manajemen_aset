<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Exports\Sheets\LaporanTransaksiHarianSheet;
use App\Exports\Sheets\StokHarianSheet;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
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
        $user = $this->createUserWithPermissions(['store_laporan.read']);

        $this->actingAs($user)
            ->get(route('store.laporan.index'))
            ->assertOk();
    }

    public function test_store_report_export_returns_a_spreadsheet_for_a_valid_period(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.export']);

        $response = $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'stok',
                'periode' => '2026-12',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'laporan-stok-2026-12.xlsx',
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
                'jenis' => 'stok',
                'periode' => '2027-01',
            ]))
            ->assertSessionHasErrors(['periode']);
    }

    public function test_user_without_export_permission_cannot_download_store_report(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'stok',
                'periode' => '2026-12',
            ]))
            ->assertRedirectToRoute('pending-access');
    }

    public function test_store_stock_report_shows_harga_per_unit_and_total_harga_in_preview_and_export(): void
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
                'jenis' => 'stok',
                'periode' => '2026-12',
                'tanggal' => 16,
            ]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga')
            ->assertSeeText('2500')
            ->assertSeeText('12500');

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
        $mapped = (new StokHarianSheet('2026-12', 16, false, $store->id))->map($queryRow);
        $this->assertEquals(2500, (float) $mapped[6]);
        $this->assertEquals(12500, (float) $mapped[7]);

        $keluarHeadings = (new LaporanTransaksiHarianSheet('2026-12', 16, 'barang_keluar', $store->id))->headings()[2];
        $this->assertContains('Harga per unit', $keluarHeadings);
        $this->assertContains('Total harga', $keluarHeadings);

        $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'stok',
                'periode' => '2026-12',
            ]))
            ->assertOk();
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
        $mapped = (new StokHarianSheet('2026-12', 16, false, $store->id))->map($ownQueryRow);
        $this->assertEquals(0, (float) $mapped[6]);
        $this->assertEquals(0, (float) $mapped[7]);

        $otherPreview = app(LaporanQueryService::class)->stokPerTanggalPreview('2026-12', 16, false, 10, $otherStore->id);
        $otherRow = collect($otherPreview['baris'])->firstWhere(
            static fn (object $row): bool => (int) $row->barang->id === (int) $barang->id
        );
        $this->assertNotNull($otherRow);
        $this->assertEquals(9000, $otherRow->harga_per_unit);
        $this->assertEquals(72000, $otherRow->total_harga);
    }
}
