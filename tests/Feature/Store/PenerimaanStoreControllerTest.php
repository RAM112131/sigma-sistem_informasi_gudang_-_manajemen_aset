<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class PenerimaanStoreControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_supplier_receipt_menu_posts_one_receipt_and_adds_received_quantity_to_store_stock(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-001',
            'nama' => 'Sarung Tangan',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_penerimaan.create'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');
        $prefix = 'RCV-STR-16122026001-';

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => now()->toDateString(),
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Pengujian',
                    'nomor_rcv_prefix' => $prefix,
                    'nomor_penerimaan_preview' => $prefix.'0001',
                    'pemesan' => 'Bagian Gudang',
                    'pengambil_barang' => 'Kurir',
                    'metode_pembayaran' => 'Tunai',
                    'tanpa_surat_jalan' => 'ada',
                    'items' => [[
                        'barang_id' => $barang->id,
                        'qty_diterima' => 5,
                        'satuan_id' => $unitOfMeasure->getKey(),
                        'harga_satuan' => 2500,
                        'kondisi' => 'Baik',
                    ]],
                ]],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $receipt = Penerimaan::query()->where('nomor_penerimaan', $prefix.'0001')->firstOrFail();
        $this->assertDatabaseHas('penerimaans', [
            'id' => $receipt->id,
            'unit_bisnis_id' => $store->id,
            'status' => 'posted',
            'sumber_penerimaan' => 'supplier',
        ]);
        $this->assertDatabaseHas('detail_penerimaans', [
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'qty_real' => 5,
            'cost' => 2500,
        ]);
        $this->assertSame(1, DetailPenerimaan::query()->where('penerimaan_id', $receipt->id)->count());
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
        ]);
        $this->assertSame('5.0000', Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $storeStok = Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->firstOrFail();
        $this->assertEquals(2500, (float) $storeStok->hpp_terakhir);
        $this->assertEquals(12500, (float) $storeStok->nilai_persediaan);
    }

    public function test_supplier_receipt_keeps_existing_hpp_when_harga_per_unit_is_blank(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-002',
            'nama' => 'Helm',
            'harga_satuan' => 9000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'nilai_persediaan' => 5000,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_penerimaan.create'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');
        $prefix = 'RCV-STR-16122026002-';

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => now()->toDateString(),
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Pengujian',
                    'nomor_rcv_prefix' => $prefix,
                    'nomor_penerimaan_preview' => $prefix.'0001',
                    'pemesan' => 'Bagian Gudang',
                    'pengambil_barang' => 'Kurir',
                    'metode_pembayaran' => 'Tunai',
                    'tanpa_surat_jalan' => 'ada',
                    'items' => [[
                        'barang_id' => $barang->id,
                        'qty_diterima' => 5,
                        'satuan_id' => $unitOfMeasure->getKey(),
                        'kondisi' => 'Baik',
                    ]],
                ]],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $stok->refresh();
        $this->assertEquals(10, (float) $stok->qty);
        $this->assertEquals(1000, (float) $stok->hpp_terakhir);
        $this->assertEquals(10000, (float) $stok->nilai_persediaan);
        $this->assertDatabaseHas('detail_penerimaans', [
            'barang_id' => $barang->id,
            'qty_real' => 5,
            'cost' => 0,
        ]);
    }

    public function test_supplier_receipt_menu_accepts_past_receipt_date_and_posts_stock_today(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-PAST-001',
            'nama' => 'Rompi',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_penerimaan.create', 'store_penerimaan.read'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');
        $prefix = 'RCV-STR-16122026011-';

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => '2026-12-15',
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Pengujian',
                    'nomor_rcv_prefix' => $prefix,
                    'nomor_penerimaan_preview' => $prefix.'0001',
                    'pemesan' => 'Bagian Gudang',
                    'pengambil_barang' => 'Kurir',
                    'metode_pembayaran' => 'Tunai',
                    'tanpa_surat_jalan' => 'ada',
                    'items' => [[
                        'barang_id' => $barang->id,
                        'qty_diterima' => 5,
                        'satuan_id' => $unitOfMeasure->getKey(),
                        'harga_satuan' => 2500,
                        'kondisi' => 'Baik',
                    ]],
                ]],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $receipt = Penerimaan::query()->where('nomor_penerimaan', $prefix.'0001')->firstOrFail();
        $this->assertSame('2026-12-15', $receipt->tanggal_penerimaan?->toDateString());
        $this->assertSame('2026-12-16', $receipt->created_at?->toDateString());
        $this->assertSame('2026-12-16', $receipt->posted_at?->toDateString());

        $mutation = MutasiStok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->where('jenis_mutasi', MutasiStok::JENIS_MASUK)
            ->where('referensi_type', Penerimaan::class)
            ->where('referensi_id', $receipt->id)
            ->firstOrFail();
        $this->assertSame('2026-12-16', $mutation->tanggal?->toDateString());

        $storeStok = Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->firstOrFail();
        $this->assertEquals(5, (float) $storeStok->qty);
        $this->assertEquals(2500, (float) $storeStok->hpp_terakhir);
        $this->assertEquals(12500, (float) $storeStok->nilai_persediaan);

        $this->actingAs($user)
            ->get(route('store.penerimaan.index', ['date_from' => '2026-12-15', 'date_to' => '2026-12-15']))
            ->assertOk()
            ->assertSee($prefix.'0001');

        $this->actingAs($user)
            ->get(route('store.penerimaan.index', ['date_from' => '2026-12-16', 'date_to' => '2026-12-16']))
            ->assertOk()
            ->assertDontSee($prefix.'0001');
    }

    public function test_supplier_receipt_persists_and_displays_all_receipt_fields(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-FIELDS-001',
            'nama' => 'Kabel Roll',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_penerimaan.create', 'store_penerimaan.read'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');
        $prefix = 'RCV-STR-16122026111-';

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => '2026-12-15',
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Lengkap',
                    'nomor_rcv_prefix' => $prefix,
                    'nomor_penerimaan_preview' => $prefix.'0001',
                    'pemesan' => 'Bagian Pembelian',
                    'pengambil_barang' => 'Kurir Ekspedisi',
                    'metode_pembayaran' => 'Transfer',
                    'catatan_rekap' => 'Catatan Supplier Uji',
                    'tanpa_surat_jalan' => 'belum_ada',
                    'alasan_tanpa_sj' => 'Surat jalan menyusul',
                    'items' => [[
                        'barang_id' => $barang->id,
                        'qty_diterima' => 10,
                        'satuan_id' => $unitOfMeasure->getKey(),
                        'harga_satuan' => 1500,
                        'kondisi' => 'Rusak dan Kurang',
                        'qty_rusak' => 2,
                        'qty_kurang' => 1,
                        'qty_lebih' => 0,
                        'pemakai' => 'TMS',
                        'catatan' => 'Dus penyok',
                    ]],
                ]],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $receipt = Penerimaan::query()->where('nomor_penerimaan', $prefix.'0001')->firstOrFail();
        $this->assertDatabaseHas('penerimaans', [
            'id' => $receipt->id,
            'pemesan' => 'Bagian Pembelian',
            'pengambil_barang' => 'Kurir Ekspedisi',
            'metode_pembayaran' => 'Transfer',
            'tanpa_surat_jalan' => true,
            'alasan_tanpa_sj' => 'Surat jalan menyusul',
            'catatan' => 'Catatan Supplier Uji',
            'pelaksana_fisik_id' => $user->id,
        ]);
        $this->assertDatabaseHas('detail_penerimaans', [
            'penerimaan_id' => $receipt->id,
            'barang_id' => $barang->id,
            'kondisi' => 'Rusak dan Kurang',
            'qty_rusak' => 2,
            'qty_kurang' => 1,
            'qty_lebih' => 0,
            'pemakai' => 'TMS',
            'catatan' => 'Dus penyok',
            'total_netto' => 15000,
        ]);

        $this->actingAs($user)
            ->get(route('store.penerimaan.index', ['date_from' => '2026-12-15', 'date_to' => '2026-12-15']))
            ->assertOk()
            ->assertSee('Bagian Pembelian', false)
            ->assertSee('Kurir Ekspedisi', false)
            ->assertSee('Transfer', false)
            ->assertSee('Surat jalan menyusul', false)
            ->assertSee('TMS', false)
            ->assertSee('Dus penyok', false)
            ->assertSeeText('Belum ada')
            ->assertSeeText('Rusak')
            ->assertSeeText('Kurang');
    }

    public function test_supplier_receipt_menu_rejects_a_future_receipt_date(): void
    {
        $user = $this->createUserWithPermissions(['store_penerimaan.create']);

        $this->travelTo('2026-12-16 10:00:00');
        $this->actingAs($user)
            ->from(route('store.penerimaan.index'))
            ->post(route('store.penerimaan.store'), ['tanggal_diterima' => '2026-12-17'])
            ->assertSessionHasErrors(['tanggal_diterima']);

        $this->assertDatabaseCount('penerimaans', 0);
    }

    public function test_receipt_numbering_uses_posting_date_not_actual_receipt_date(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-NUM-001',
            'nama' => 'Sepatu Boot',
            'is_aktif' => true,
        ]);
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Pengujian',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_penerimaan.create', 'store_penerimaan.read'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');
        $prefix = 'RCV-STR-16122026021-';

        Penerimaan::query()->create([
            'nomor_penerimaan' => $prefix.'0001',
            'unit_bisnis_id' => $store->id,
            'sumber_penerimaan' => 'supplier',
            'supplier_id' => $supplier->id_supplier,
            'tanggal_penerimaan' => '2026-12-15',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('store.penerimaan.index'))
            ->assertOk()
            ->assertViewHas('receiptNextSequence', 2)
            ->assertViewHas('receiptUsedTokens', static fn (array $tokens): bool => in_array('021', $tokens, true))
            ->assertViewHas(
                'receiptSupplierPrefixes',
                static fn (array $prefixes): bool => ($prefixes['Supplier Pengujian'] ?? null) === $prefix,
            );

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => '2026-12-14',
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Pengujian',
                    'nomor_rcv_prefix' => $prefix,
                    'nomor_penerimaan_preview' => $prefix.'0002',
                    'pemesan' => 'Bagian Gudang',
                    'pengambil_barang' => 'Kurir',
                    'metode_pembayaran' => 'Tunai',
                    'tanpa_surat_jalan' => 'ada',
                    'items' => [[
                        'barang_id' => $barang->id,
                        'qty_diterima' => 1,
                        'satuan_id' => $unitOfMeasure->getKey(),
                        'harga_satuan' => 1000,
                        'kondisi' => 'Baik',
                    ]],
                ]],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $newReceipt = Penerimaan::query()->where('nomor_penerimaan', $prefix.'0002')->firstOrFail();
        $this->assertSame('2026-12-14', $newReceipt->tanggal_penerimaan?->toDateString());
    }

    public function test_supplier_receipt_keeps_zero_hpp_when_optional_harga_is_blank_despite_other_prices(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-NEG-001',
            'nama' => 'Masker',
            'harga_satuan' => 9000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'nilai_persediaan' => 50000,
            'hpp_terakhir' => 5000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_penerimaan.create'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');
        $prefix = 'RCV-STR-16122026099-';

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => now()->toDateString(),
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Pengujian',
                    'nomor_rcv_prefix' => $prefix,
                    'nomor_penerimaan_preview' => $prefix.'0001',
                    'pemesan' => 'Bagian Gudang',
                    'pengambil_barang' => 'Kurir',
                    'metode_pembayaran' => 'Tunai',
                    'tanpa_surat_jalan' => 'ada',
                    'items' => [[
                        'barang_id' => $barang->id,
                        'qty_diterima' => 5,
                        'satuan_id' => $unitOfMeasure->getKey(),
                        'kondisi' => 'Baik',
                    ]],
                ]],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $storeStok = Stok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->firstOrFail();
        $this->assertEquals(5, (float) $storeStok->qty);
        $this->assertEquals(0, (float) $storeStok->hpp_terakhir);
        $this->assertEquals(0, (float) $storeStok->nilai_persediaan);
        $this->assertDatabaseHas('detail_penerimaans', [
            'barang_id' => $barang->id,
            'qty_real' => 5,
            'cost' => 0,
            'total_netto' => 0,
        ]);
    }

    public function test_user_without_receipt_permission_cannot_post_supplier_receipt(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('store.penerimaan.store'), [])
            ->assertForbidden();
    }
}
