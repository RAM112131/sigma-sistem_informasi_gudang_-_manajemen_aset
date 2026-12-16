<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class PengeluaranStoreControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_internal_issue_menu_posts_a_document_and_decreases_store_stock(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'store',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ISSUE-STORE-001',
            'nama' => 'Kabel',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.pengeluaran.pemindahan.store'), [
                'nomor_keluar' => 'ISSUE-STORE-0001',
                'pemohon' => 'Teknisi',
                'petugas' => 'Petugas Store',
                'catatan' => 'Pemakaian internal',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 3,
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $issue = Pengeluaran::query()->where('nomor_pengeluaran', 'ISSUE-STORE-0001')->firstOrFail();
        $this->assertDatabaseHas('pengeluarans', [
            'id' => $issue->id,
            'unit_bisnis_id' => $store->id,
            'status' => 'posted',
            'sumber_pencatatan' => 'internal_store',
        ]);
        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $issue->id,
            'barang_id' => $barang->id,
            'qty' => 3,
            'nilai_pengeluaran' => 3000,
        ]);
        $this->assertSame(1, DetailPengeluaran::query()->where('pengeluaran_id', $issue->id)->count());
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 7,
        ]);
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_KELUAR,
            'qty_perubahan' => -3,
            'status' => 'posted',
        ]);
    }

    public function test_internal_issue_menu_rejects_quantity_above_available_stock_without_writing_a_document(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'store',
            'kategori_id' => $category->id,
            'satuan_id' => $unitOfMeasure->id,
            'kode' => 'ISSUE-STORE-002',
            'nama' => 'Pita',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_pengeluaran.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->from(route('store.pengeluaran.index'))
            ->post(route('store.pengeluaran.pemindahan.store'), [
                'pemohon' => 'Teknisi',
                'items' => [['barang_id' => $barang->id, 'qty' => 3]],
            ])
            ->assertSessionHasErrors(['items']);

        $this->assertDatabaseCount('pengeluarans', 0);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 2,
        ]);
    }

    public function test_user_without_store_issue_permission_cannot_create_an_internal_issue(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('store.pengeluaran.pemindahan.store'), [])
            ->assertForbidden();
    }
}
