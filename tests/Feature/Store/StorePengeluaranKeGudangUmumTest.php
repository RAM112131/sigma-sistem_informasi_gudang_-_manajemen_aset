<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use App\Services\UnitBisnis\TransaksiGudangUmumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class StorePengeluaranKeGudangUmumTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_store_expense_to_gu_is_received_as_gu_receipt_with_store_hpp_snapshot(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $gu = $this->createUnitBisnis('TEST-GU', 'Gudang Umum', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-GU-001',
            'nama' => 'Kunci Pas',
            'harga_satuan' => 9999,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'nilai_persediaan' => 25000,
            'hpp_terakhir' => 2500,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'hpp_terakhir' => 0,
            'is_aktif' => true,
        ]);

        $storeUser = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_pengeluaran.read'],
            'Store Expense Tester',
            $store,
        );
        $guUser = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            'GU Receipt Tester',
            $gu,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($storeUser)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'OUT-STORE-GU-0001',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'unit_bisnis',
                'unit_tujuan_id' => $gu->id,
                'catatan' => 'Kirim ke Gudang Umum',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 4,
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $pengeluaran = Pengeluaran::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^OUT-STR-16122026\d{3}-\d{4}$/', $pengeluaran->nomor_pengeluaran);
        $this->assertSame('unit_bisnis', $pengeluaran->jenis_penerima);
        $this->assertSame($gu->id, (int) $pengeluaran->unit_tujuan_id);
        $this->assertSame('posted', $pengeluaran->status);
        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $pengeluaran->id,
            'barang_id' => $barang->id,
            'qty' => 4,
            'hpp_unit_snapshot' => 2500,
            'nilai_pengeluaran' => 10000,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 6,
        ]);
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_KELUAR,
            'qty_perubahan' => -4,
            'status' => 'posted',
        ]);

        $this->actingAs($guUser)
            ->get(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue'))
            ->assertOk()
            ->assertSeeText($pengeluaran->nomor_pengeluaran);

        $this->actingAs($guUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran), [
                'tanggal_penerimaan' => '2026-12-16',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

        $penerimaan = Penerimaan::query()->where('pengeluaran_store_id', $pengeluaran->id)->firstOrFail();
        $this->assertSame('store', $penerimaan->sumber_penerimaan);
        $this->assertSame('draft', $penerimaan->status);
        $this->assertSame($gu->id, (int) $penerimaan->unit_bisnis_id);
        $this->assertDatabaseHas('detail_penerimaans', [
            'penerimaan_id' => $penerimaan->id,
            'detail_pengeluaran_id' => $pengeluaran->details()->firstOrFail()->id,
            'barang_id' => $barang->id,
            'qty_real' => 4,
            'cost' => 2500,
            'total_netto' => 10000,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $barang->id,
            'qty' => 0,
        ]);
        $this->assertDatabaseMissing('mutasi_stoks', [
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $barang->id,
        ]);

        $this->actingAs($guUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $penerimaan))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

        $this->assertSame('posted', $penerimaan->fresh()->status);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $barang->id,
            'qty' => 4,
        ]);
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_MASUK,
            'qty_perubahan' => 4,
            'status' => 'posted',
        ]);

        $this->actingAs($guUser)
            ->from(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue'))
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran), [
                'tanggal_penerimaan' => '2026-12-16',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, Penerimaan::query()->where('pengeluaran_store_id', $pengeluaran->id)->count());
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $gu->id,
            'barang_id' => $barang->id,
            'qty' => 4,
        ]);
    }

    public function test_gu_receives_store_expense_partially_and_rejects_over_receipt(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $gu = $this->createUnitBisnis('TEST-GU', 'Gudang Umum', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-GU-PARTIAL-001',
            'nama' => 'Tang',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'hpp_terakhir' => 1200,
            'is_aktif' => true,
        ]);
        $storeUser = $this->createUserWithPermissions(
            ['store_pengeluaran.create'],
            'Store Partial Tester',
            $store,
        );
        $guUser = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            'GU Partial Tester',
            $gu,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($storeUser)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'OUT-STORE-GU-PARTIAL',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'unit_bisnis',
                'unit_tujuan_id' => $gu->id,
                'items' => [['barang_id' => $barang->id, 'qty' => 4]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $pengeluaran = Pengeluaran::query()->firstOrFail();
        $detail = $pengeluaran->details()->firstOrFail();

        $this->actingAs($guUser)
            ->from(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue'))
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran), [
                'tanggal_penerimaan' => '2026-12-16',
                'items' => [$detail->id => ['qty' => 5]],
            ])
            ->assertSessionHas('error');
        $this->assertDatabaseCount('penerimaans', 0);

        $this->actingAs($guUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran), [
                'tanggal_penerimaan' => '2026-12-16',
                'items' => [$detail->id => ['qty' => 2]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

        $firstReceipt = Penerimaan::query()->where('pengeluaran_store_id', $pengeluaran->id)->firstOrFail();
        $this->assertSame('draft', $firstReceipt->status);
        $this->assertDatabaseMissing('stoks', ['unit_bisnis_id' => $gu->id, 'barang_id' => $barang->id]);
        $pending = app(TransaksiGudangUmumService::class)->getPendingStorePengeluarans($gu);
        $this->assertCount(1, $pending);
        $this->assertEquals(2.0, (float) $pending->first()->details->first()->qty_sisa);

        $this->actingAs($guUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $firstReceipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));
        $this->assertDatabaseHas('stoks', ['unit_bisnis_id' => $gu->id, 'barang_id' => $barang->id, 'qty' => 2]);

        $this->actingAs($guUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran), [
                'tanggal_penerimaan' => '2026-12-16',
                'items' => [$detail->id => ['qty' => 2]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

        $this->assertSame(2, Penerimaan::query()->where('pengeluaran_store_id', $pengeluaran->id)->count());
        $this->assertCount(0, app(TransaksiGudangUmumService::class)->getPendingStorePengeluarans($gu));
        $secondReceipt = Penerimaan::query()->where('pengeluaran_store_id', $pengeluaran->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame('draft', $secondReceipt->status);
        $this->assertDatabaseHas('stoks', ['unit_bisnis_id' => $gu->id, 'barang_id' => $barang->id, 'qty' => 2]);

        $this->actingAs($guUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $secondReceipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));
        $this->assertDatabaseHas('stoks', ['unit_bisnis_id' => $gu->id, 'barang_id' => $barang->id, 'qty' => 4]);
    }

    public function test_gu_cannot_receive_store_expense_targeted_to_another_unit(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $gu = $this->createUnitBisnis('TEST-GU', 'Gudang Umum', 'gudang_umum');
        $otherUnit = $this->createUnitBisnis('TEST-OTHER', 'Unit Lain', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'STORE-GU-002',
            'nama' => 'Obeng',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        $pengeluaran = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-STORE-GU-0002',
            'unit_bisnis_id' => $store->id,
            'jenis_penerima' => 'unit_bisnis',
            'unit_tujuan_id' => $otherUnit->id,
            'tanggal_pengeluaran' => '2026-12-16',
            'sumber_pencatatan' => 'dokumen_internal',
            'status' => 'posted',
        ]);
        $pengeluaran->details()->create([
            'barang_id' => $barang->id,
            'qty' => 2,
            'hpp_unit_snapshot' => 1000,
            'hpp_unit_saat_transaksi' => 1000,
            'nilai_pengeluaran' => 2000,
        ]);
        $guUser = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            unitBisnis: $gu,
        );

        $this->actingAs($guUser)
            ->from(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue'))
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran), [
                'tanggal_penerimaan' => '2026-12-16',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('penerimaans', 0);
    }
}
