<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class StokStoreControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_store_stock_menu_posts_initial_stock_to_the_ledger_and_current_balance(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-001',
            'nama' => 'Tang',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_stok.create'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.stok.awal.store'), [
                'barang_id' => $barang->id,
                'qty' => 12,
                'minimum_stok' => 3,
                'tanggal_acuan' => now()->toDateString(),
                'catatan' => 'Saldo pembukaan',
            ])
            ->assertRedirect(route('store.stok.index', ['tab' => 'stok_saat_ini']));

        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 12,
            'minimum_stok' => 3,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'qty_perubahan' => 12,
            'status' => 'posted',
        ]);
        $this->assertSame(1, Stok::query()->where('barang_id', $barang->id)->count());
    }

    public function test_store_stock_menu_rejects_negative_initial_quantity(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-002',
            'nama' => 'Obeng',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->from(route('store.stok.index'))
            ->post(route('store.stok.awal.store'), [
                'barang_id' => $barang->id,
                'qty' => -1,
                'tanggal_acuan' => now()->toDateString(),
            ])
            ->assertSessionHasErrors(['qty']);

        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_store_initial_stock_accepts_optional_harga_per_unit_and_writes_ledger_totals(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-HPP-001',
            'nama' => 'Palu',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 0,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.stok.awal.store'), [
                'barang_id' => $barang->id,
                'qty' => 4,
                'harga_awal' => 2500,
                'minimum_stok' => 2,
                'tanggal_acuan' => now()->toDateString(),
                'catatan' => 'Saldo pembukaan ber-HPP',
            ])
            ->assertRedirect(route('store.stok.index', ['tab' => 'stok_saat_ini']));

        $stok = Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->firstOrFail();
        $this->assertEquals(4, (float) $stok->qty);
        $this->assertEquals(2500, (float) $stok->hpp_terakhir);
        $this->assertEquals(10000, (float) $stok->nilai_persediaan);
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'harga_satuan' => 2500,
            'nilai_mutasi' => 10000,
            'saldo_nilai_setelah' => 10000,
            'arah' => 'masuk',
        ]);
        $this->assertEquals(1000, (float) $barang->fresh()->harga_satuan);
    }

    public function test_store_stock_edit_updates_harga_per_unit_and_total_harga(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-HPP-002',
            'nama' => 'Gergaji',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 4,
            'nilai_persediaan' => 8000,
            'hpp_terakhir' => 2000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->patch(route('store.stok.lokasi.update', $barang), [
                'minimum_stok' => 2,
                'harga_satuan' => 3000,
            ])
            ->assertRedirect(route('store.stok.index', ['tab' => 'stok_saat_ini']));

        $stok->refresh();
        $this->assertEquals(3000, (float) $stok->hpp_terakhir);
        $this->assertEquals(12000, (float) $stok->nilai_persediaan);

        $this->actingAs($user)
            ->patch(route('store.stok.lokasi.update', $barang), [
                'minimum_stok' => 5,
                'harga_satuan' => null,
            ])
            ->assertRedirect(route('store.stok.index', ['tab' => 'stok_saat_ini']));

        $stok->refresh();
        $this->assertEquals(3000, (float) $stok->hpp_terakhir);
        $this->assertEquals(12000, (float) $stok->nilai_persediaan);
        $this->assertEquals(5, (float) $stok->minimum_stok);
    }

    public function test_store_stock_page_and_kartu_expose_harga_per_unit_and_total_harga(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-HPP-003',
            'nama' => 'Cangkul',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 3,
            'nilai_persediaan' => 7500,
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
            'qty_perubahan' => 3,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 3,
            'harga_satuan' => 2500,
            'nilai_mutasi' => 7500,
            'saldo_nilai_setelah' => 7500,
            'status' => 'posted',
        ]);
        $user = $this->createUserWithPermissions(['store_stok.read'], unitBisnis: $store);

        $this->actingAs($user)
            ->get(route('store.stok.index'))
            ->assertOk()
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga');

        $this->actingAs($user)
            ->getJson(route('store.stok.kartu', $barang))
            ->assertOk()
            ->assertJsonPath('barang.harga_satuan', 2500)
            ->assertJsonPath('barang.nilai_persediaan', 7500)
            ->assertJsonPath('mutasi.0.harga_satuan', 2500)
            ->assertJsonPath('mutasi.0.nilai_mutasi', 7500)
            ->assertJsonPath('mutasi.0.saldo_nilai_setelah', 7500);
    }

    public function test_store_stock_listing_and_card_do_not_use_global_master_price_or_another_units_hpp(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-HPP-NEG-001',
            'nama' => 'Kunci Inggris',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 0,
            'minimum_stok' => 2,
            'is_aktif' => true,
        ]);
        $otherStok = Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'nilai_persediaan' => 45000,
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
            'qty_perubahan' => 5,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 5,
            'harga_satuan' => 9000,
            'nilai_mutasi' => 45000,
            'saldo_nilai_setelah' => 45000,
            'status' => 'posted',
        ]);
        $user = $this->createUserWithPermissions(['store_stok.read'], unitBisnis: $store);

        $this->actingAs($user)
            ->get(route('store.stok.index'))
            ->assertOk()
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga')
            ->assertViewHas('barangs', function ($barangs) use ($barang): bool {
                $row = collect($barangs->items())->first(
                    static fn (array $item): bool => (int) $item['model']->id === (int) $barang->id
                );

                return $row !== null
                    && (float) $row['hpp_terakhir'] === 0.0
                    && (float) $row['nilai_persediaan'] === 0.0;
            });

        $this->actingAs($user)
            ->getJson(route('store.stok.kartu', $barang))
            ->assertOk()
            ->assertJsonPath('barang.harga_satuan', 0)
            ->assertJsonPath('barang.nilai_persediaan', 0)
            ->assertJsonPath('mutasi', []);
    }
}
