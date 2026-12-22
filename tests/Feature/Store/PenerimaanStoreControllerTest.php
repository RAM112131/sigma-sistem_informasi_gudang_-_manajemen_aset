<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\KategoriBarang;
use App\Models\Penerimaan;
use App\Models\Satuan;
use App\Models\Stok;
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

    public function test_supplier_receipt_menu_rejects_a_date_other_than_today(): void
    {
        $user = $this->createUserWithPermissions(['store_penerimaan.create']);

        $this->travelTo('2026-12-16 10:00:00');
        $this->actingAs($user)
            ->from(route('store.penerimaan.index'))
            ->post(route('store.penerimaan.store'), ['tanggal_diterima' => '2026-12-15'])
            ->assertSessionHasErrors(['tanggal_diterima']);

        $this->assertDatabaseCount('penerimaans', 0);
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

    public function test_supplier_receipt_persists_external_pr_and_po_references_per_supplier_group(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'RCV-STORE-REF-001',
            'nama' => 'Sarung Tangan',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_penerimaan.read', 'store_penerimaan.create'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');
        $prefixA = 'RCV-STR-16122026301-';
        $prefixB = 'RCV-STR-16122026302-';
        $items = [[
            'barang_id' => $barang->id,
            'qty_diterima' => 2,
            'satuan_id' => $unitOfMeasure->getKey(),
            'harga_satuan' => 1000,
            'kondisi' => 'Baik',
        ]];

        $this->actingAs($user)
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => now()->toDateString(),
                'source_groups' => [
                    [
                        'sumber_supplier' => 'Supplier A',
                        'nomor_pr_eksternal' => ' PR/2026/001 ',
                        'nomor_po_eksternal' => 'PO/2026/045',
                        'nomor_rcv_prefix' => $prefixA,
                        'nomor_penerimaan_preview' => $prefixA.'0001',
                        'pemesan' => 'Bagian Gudang',
                        'pengambil_barang' => 'Kurir',
                        'metode_pembayaran' => 'Tunai',
                        'tanpa_surat_jalan' => 'ada',
                        'items' => $items,
                    ],
                    [
                        'sumber_supplier' => 'Supplier B',
                        'nomor_pr_eksternal' => '   ',
                        'nomor_po_eksternal' => '',
                        'nomor_rcv_prefix' => $prefixB,
                        'nomor_penerimaan_preview' => $prefixB.'0002',
                        'pemesan' => 'Bagian Gudang',
                        'pengambil_barang' => 'Kurir',
                        'metode_pembayaran' => 'Transfer',
                        'tanpa_surat_jalan' => 'ada',
                        'items' => $items,
                    ],
                ],
            ])
            ->assertRedirect(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']));

        $this->assertDatabaseHas('penerimaans', [
            'nomor_penerimaan' => $prefixA.'0001',
            'nomor_pr_eksternal' => 'PR/2026/001',
            'nomor_po_eksternal' => 'PO/2026/045',
        ]);
        $this->assertDatabaseHas('penerimaans', [
            'nomor_penerimaan' => $prefixB.'0002',
            'nomor_pr_eksternal' => null,
            'nomor_po_eksternal' => null,
        ]);

        $this->actingAs($user)
            ->get(route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']))
            ->assertOk()
            ->assertSee('PR/2026/001')
            ->assertSee('PO/2026/045');
    }

    public function test_supplier_receipt_rejects_external_reference_longer_than_80_characters(): void
    {
        $user = $this->createUserWithPermissions(['store_penerimaan.create']);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->from(route('store.penerimaan.index'))
            ->post(route('store.penerimaan.store'), [
                'tanggal_diterima' => now()->toDateString(),
                'source_groups' => [[
                    'sumber_supplier' => 'Supplier Pengujian',
                    'nomor_pr_eksternal' => str_repeat('X', 81),
                    'nomor_rcv_prefix' => 'RCV-STR-16122026401-',
                    'nomor_penerimaan_preview' => 'RCV-STR-16122026401-0001',
                    'pemesan' => 'Bagian Gudang',
                    'pengambil_barang' => 'Kurir',
                    'metode_pembayaran' => 'Tunai',
                    'tanpa_surat_jalan' => 'ada',
                    'items' => [[
                        'barang_id' => 1,
                        'qty_diterima' => 1,
                        'satuan_id' => 1,
                        'kondisi' => 'Baik',
                    ]],
                ]],
            ])
            ->assertSessionHasErrors(['source_groups.0.nomor_pr_eksternal']);

        $this->assertDatabaseCount('penerimaans', 0);
    }

    public function test_user_without_receipt_permission_cannot_post_supplier_receipt(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('store.penerimaan.store'), [])
            ->assertForbidden();
    }
}
