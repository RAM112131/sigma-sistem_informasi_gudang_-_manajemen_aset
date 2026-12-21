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
}
