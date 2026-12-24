<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\User;
use App\Services\Store\PengeluaranStoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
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
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'ISSUE-STORE-0001',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'petugas' => 'Petugas Store',
                'catatan' => 'Pemakaian internal',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 3,
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $issue = Pengeluaran::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^OUT-STR-16122026\d{3}-\d{4}$/', $issue->nomor_pengeluaran);
        $this->assertNotSame('ISSUE-STORE-0001', $issue->nomor_pengeluaran);
        $this->assertDatabaseHas('pengeluarans', [
            'id' => $issue->id,
            'unit_bisnis_id' => $store->id,
            'status' => 'posted',
            'sumber_pencatatan' => 'dokumen_internal',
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

    public function test_internal_issue_menu_shows_harga_per_unit_and_total_harga_on_histori_and_print(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-STORE-003',
            'nama' => 'Baut',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'nilai_persediaan' => 15000,
            'hpp_terakhir' => 1500,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_pengeluaran.read'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'ISSUE-STORE-0003',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'petugas' => 'Petugas Store',
                'catatan' => 'Pemakaian internal',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $issue = Pengeluaran::query()->firstOrFail();
        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $issue->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'hpp_unit_saat_transaksi' => 1500,
            'hpp_unit_snapshot' => 1500,
            'nilai_pengeluaran' => 3000,
        ]);

        $this->actingAs($user)
            ->get(route('store.pengeluaran.index', ['tab' => 'histori']))
            ->assertOk()
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga')
            ->assertSeeText('Teknisi');

        $printDoc = app(PengeluaranStoreService::class)
            ->getPrintDocument($issue->nomor_pengeluaran, $store->id);
        $this->assertNotNull($printDoc);
        $this->assertSame(1, $printDoc['totalJenis']);
        $this->assertEquals(1500, (float) $printDoc['items'][0]['harga_satuan']);
        $this->assertEquals(3000, (float) $printDoc['items'][0]['total_harga']);
    }

    public function test_internal_issue_and_search_do_not_use_global_master_price_or_another_units_hpp(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-STORE-NEG-001',
            'nama' => 'Sekrup',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $ownStok = Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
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
            'qty_perubahan' => 10,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 10,
            'harga_satuan' => 0,
            'nilai_mutasi' => 0,
            'saldo_nilai_setelah' => 0,
            'status' => 'posted',
        ]);
        $otherStok = Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'nilai_persediaan' => 90000,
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
            'qty_perubahan' => 10,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 10,
            'harga_satuan' => 9000,
            'nilai_mutasi' => 90000,
            'saldo_nilai_setelah' => 90000,
            'status' => 'posted',
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_pengeluaran.read', 'store_stok.read'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->getJson(route('store.pengeluaran.barang-search', ['q' => 'Sekrup']))
            ->assertOk()
            ->assertJsonPath('data.0.harga_satuan', 0)
            ->assertJsonPath('data.0.stok_tersedia', 10);

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'ISSUE-STORE-NEG-0001',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'petugas' => 'Petugas Store',
                'catatan' => 'Tanpa HPP awal',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $this->assertDatabaseHas('detail_pengeluarans', [
            'barang_id' => $barang->id,
            'qty' => 2,
            'hpp_unit_saat_transaksi' => 0,
            'nilai_pengeluaran' => 0,
        ]);

        $issue = Pengeluaran::query()->firstOrFail();
        $printDoc = app(PengeluaranStoreService::class)
            ->getPrintDocument($issue->nomor_pengeluaran, $store->id);
        $this->assertNotNull($printDoc);
        $this->assertEquals(0, (float) $printDoc['items'][0]['harga_satuan']);
        $this->assertEquals(0, (float) $printDoc['items'][0]['total_harga']);
    }

    public function test_barang_search_returns_harga_per_unit_from_store_stock(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'SEARCH-HPP-001',
            'nama' => 'Mur',
            'harga_satuan' => 500,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 7,
            'nilai_persediaan' => 14000,
            'hpp_terakhir' => 2000,
            'is_aktif' => true,
        ]);
        MutasiStok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'tanggal' => '2026-12-01',
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'arah' => 'masuk',
            'qty_perubahan' => 7,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 7,
            'harga_satuan' => 2000,
            'nilai_mutasi' => 14000,
            'saldo_nilai_setelah' => 14000,
            'status' => 'posted',
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_stok.read'],
            unitBisnis: $store,
        );

        $this->actingAs($user)
            ->getJson(route('store.pengeluaran.barang-search', ['q' => 'Mur']))
            ->assertOk()
            ->assertJsonPath('data.0.harga_satuan', 2000)
            ->assertJsonPath('data.0.stok_tersedia', 7);
    }

    public function test_store_expense_form_only_exposes_prd_fields(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $this->createUnitBisnis('TEST-TUJUAN', 'Gudang Umum Tujuan', 'gudang_umum');
        DivisiPeminta::query()->create([
            'unit_bisnis_id' => $store->id,
            'nama' => 'Divisi Produksi',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_pengeluaran.create'], unitBisnis: $store);

        $this->assertCount(
            5,
            app(PengeluaranStoreService::class)->getFormData($store->id)['oldItems'],
        );

        $this->actingAs($user)
            ->get(route('store.pengeluaran.index'))
            ->assertOk()
            ->assertSeeText('Tanggal Pengeluaran')
            ->assertSeeText('Penerima')
            ->assertSeeText('Tujuan')
            ->assertSeeText('Perorangan / Karyawan')
            ->assertSeeText('Divisi / Area Store')
            ->assertSeeText('Unit Bisnis')
            ->assertSeeText('Gudang Umum Tujuan')
            ->assertSeeText('Divisi Produksi')
            ->assertSeeText('No. Pengeluaran')
            ->assertSee('id="nomor-pengeluaran"', false)
            ->assertSee('OUT-STR-')
            ->assertSee('name="jenis_penerima"', false)
            ->assertSee('name="pemohon"', false)
            ->assertSee('name="divisi_peminta_id"', false)
            ->assertSee('name="unit_tujuan_id"', false)
            ->assertSee('id="jenis-penerima"', false)
            ->assertSee('id="recipient-detail"', false)
            ->assertSee('id="recipient-divisi"', false)
            ->assertSee('id="recipient-unit"', false)
            ->assertSee('selectJenisPenerima($event.target.value)', false)
            ->assertDontSee('Penerima / Tujuan')
            ->assertDontSee('recipient-accordion', false)
            ->assertDontSee('Terima barang atas nama pribadi')
            ->assertDontSee('Kirim ke unit bisnis lain')
            ->assertSeeText('Daftar Barang yang Dikeluarkan')
            ->assertDontSeeText('Belum diisi')
            ->assertDontSeeText('Nomor dibuat otomatis oleh sistem saat disimpan.')
            ->assertDontSeeText('Jenis Penerima')
            ->assertDontSeeText('Posting (kurangi stok)')
            ->assertDontSee('name="petugas"', false)
            ->assertDontSee('name="unit_peminta_teks"', false)
            ->assertDontSee('name="sumber_pencatatan"', false)
            ->assertDontSee('name="nomor_bukti_asal"', false)
            ->assertDontSee('name="tanggal_bukti_asal"', false)
            ->assertDontSee('name="foto_dokumen"', false)
            ->assertDontSee('name="catatan"', false)
            ->assertDontSee('items[0][kategori_penggunaan]', false);
    }

    public function test_store_expense_to_store_division_saves_division_on_detail(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $divisi = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $store->id,
            'nama' => 'Produksi Store',
            'is_aktif' => true,
        ]);
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-STORE-DIV-001',
            'nama' => 'Tali',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'nilai_persediaan' => 5000,
            'hpp_terakhir' => 500,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_pengeluaran.read'],
            unitBisnis: $store,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'divisi',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'divisi_peminta_id' => $divisi->id_divisi_peminta,
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $issue = Pengeluaran::query()->firstOrFail();
        $this->assertSame('divisi', $issue->jenis_penerima);
        $this->assertNull($issue->unit_tujuan_id);
        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $issue->id,
            'barang_id' => $barang->id,
            'divisi_peminta_id' => $divisi->id_divisi_peminta,
            'qty' => 2,
            'nilai_pengeluaran' => 1000,
        ]);

        $this->actingAs($user)
            ->get(route('store.pengeluaran.index', ['tab' => 'histori']))
            ->assertOk()
            ->assertSeeText('Produksi Store');
    }

    public function test_internal_issue_menu_rejects_quantity_above_available_stock_without_writing_a_document(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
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
            ->post(route('store.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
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

    public function test_store_expense_draft_reserves_available_stock_and_posts_once(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-DRAFT-001',
            'nama' => 'Selang',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'nilai_persediaan' => 5000,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_pengeluaran.read'],
            'Store Draft Tester',
            $store,
        );
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'ISSUE-DRAFT-0001',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'status' => 'draft',
                'items' => [['barang_id' => $barang->id, 'qty' => 2]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $draft = Pengeluaran::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^OUT-STR-16122026\d{3}-\d{4}$/', $draft->nomor_pengeluaran);
        $this->assertSame('draft', $draft->status);
        $this->assertDatabaseHas('stoks', ['unit_bisnis_id' => $store->id, 'barang_id' => $barang->id, 'qty' => 5]);
        $this->assertDatabaseMissing('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_KELUAR,
        ]);

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'ISSUE-DRAFT-0002',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'status' => 'draft',
                'items' => [['barang_id' => $barang->id, 'qty' => 4]],
            ])
            ->assertSessionHasErrors(['items']);

        $this->actingAs($user)
            ->post(route('store.pengeluaran.post', $draft))
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $this->assertDatabaseHas('pengeluarans', ['id' => $draft->id, 'status' => 'posted']);
        $this->assertDatabaseHas('stoks', ['unit_bisnis_id' => $store->id, 'barang_id' => $barang->id, 'qty' => 3]);
        $this->assertSame(1, MutasiStok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->where('jenis_mutasi', MutasiStok::JENIS_KELUAR)
            ->count());

        $this->actingAs($user)
            ->from(route('store.pengeluaran.index', ['tab' => 'histori']))
            ->post(route('store.pengeluaran.post', $draft))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('stoks', ['unit_bisnis_id' => $store->id, 'barang_id' => $barang->id, 'qty' => 3]);
        $this->assertSame(1, MutasiStok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->where('jenis_mutasi', MutasiStok::JENIS_KELUAR)
            ->count());
    }

    public function test_store_expense_persists_all_fields_and_uses_posting_date_for_ledger_and_numbering(): void
    {
        Storage::fake('public');
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-STORE-FULL-001',
            'nama' => 'Bracket',
            'harga_satuan' => 9000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'nilai_persediaan' => 12000,
            'hpp_terakhir' => 1200,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_pengeluaran.read'],
            'Admin Store Penguji',
            $store,
        );
        $this->travelTo('2026-12-20 09:15:00');

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'nomor_pengeluaran' => 'CLIENT-NUMBER-001',
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Budi Pemohon',
                'petugas' => 'Sari Petugas',
                'unit_peminta_teks' => 'Produksi Line 2',
                'sumber_pencatatan' => 'bukti_kertas',
                'nomor_bukti_asal' => 'BK-123',
                'tanggal_bukti_asal' => '2026-12-15',
                'foto_dokumen' => UploadedFile::fake()->image('bukti.jpg'),
                'catatan' => 'Catatan pengeluaran lengkap',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'kategori_penggunaan' => 'produksi',
                    'keterangan_detail' => 'Untuk mesin produksi',
                ]],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $issue = Pengeluaran::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^OUT-STR-20122026\d{3}-\d{4}$/', $issue->nomor_pengeluaran);
        $this->assertSame('2026-12-16', $issue->tanggal_pengeluaran?->toDateString());
        $this->assertSame('2026-12-20 09:15:00', $issue->posted_at?->format('Y-m-d H:i:s'));
        $this->assertSame('Budi Pemohon', $issue->pemohon);
        $this->assertSame('Sari Petugas', $issue->petugas);
        $this->assertSame('Produksi Line 2', $issue->unit_peminta_teks);
        $this->assertSame('bukti_kertas', $issue->sumber_pencatatan);
        $this->assertSame('BK-123', $issue->nomor_bukti_asal);
        $this->assertSame('2026-12-15', $issue->tanggal_bukti_asal?->toDateString());
        $this->assertSame('Catatan pengeluaran lengkap', $issue->catatan);
        $this->assertNotNull($issue->file_bukti_path);
        Storage::disk('public')->assertExists((string) $issue->file_bukti_path);

        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $issue->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'kategori_penggunaan' => 'produksi',
            'keterangan_detail' => 'Untuk mesin produksi',
            'hpp_unit_snapshot' => 1200,
            'hpp_unit_saat_transaksi' => 1200,
            'nilai_pengeluaran' => 2400,
        ]);
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'jenis_mutasi' => MutasiStok::JENIS_KELUAR,
            'qty_perubahan' => -2,
            'status' => 'posted',
        ]);
        $mutation = MutasiStok::query()
            ->where('unit_bisnis_id', $store->id)
            ->where('barang_id', $barang->id)
            ->where('jenis_mutasi', MutasiStok::JENIS_KELUAR)
            ->firstOrFail();
        $this->assertSame('2026-12-20', $mutation->tanggal?->toDateString());

        $this->actingAs($user)
            ->get(route('store.pengeluaran.index', ['tab' => 'histori']))
            ->assertOk()
            ->assertSeeText('Budi Pemohon')
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga')
            ->assertDontSeeText('Produksi Line 2')
            ->assertDontSeeText('BK-123')
            ->assertDontSeeText('Catatan pengeluaran lengkap')
            ->assertDontSeeText(basename((string) $issue->file_bukti_path));

        $printDoc = app(PengeluaranStoreService::class)
            ->getPrintDocument($issue->nomor_pengeluaran, $store->id);
        $this->assertNotNull($printDoc);
        $this->assertSame('Budi Pemohon', $printDoc['pemohon']);
        $this->assertSame('Sari Petugas', $printDoc['petugas']);
        $this->assertSame('BK-123', $printDoc['nomorBuktiAsal']);
    }

    public function test_store_expense_rejects_future_document_and_evidence_dates(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-STORE-DATE-001',
            'nama' => 'Rantai',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_pengeluaran.create'], unitBisnis: $store);
        $this->travelTo('2026-12-20 09:15:00');

        $this->actingAs($user)
            ->from(route('store.pengeluaran.index'))
            ->post(route('store.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-21',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'items' => [['barang_id' => $barang->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors(['tanggal_pengeluaran']);

        $this->actingAs($user)
            ->from(route('store.pengeluaran.index'))
            ->post(route('store.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-20',
                'tanggal_bukti_asal' => '2026-12-21',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'items' => [['barang_id' => $barang->id, 'qty' => 1]],
            ])
            ->assertSessionHasErrors(['tanggal_bukti_asal']);

        $this->assertDatabaseCount('pengeluarans', 0);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barang->id,
            'qty' => 5,
        ]);
    }

    public function test_store_expense_uses_each_details_own_store_hpp_snapshot(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $firstBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-HPP-001',
            'nama' => 'Baut',
            'harga_satuan' => 99999,
            'is_aktif' => true,
        ]);
        $secondBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-HPP-002',
            'nama' => 'Mur',
            'harga_satuan' => 88888,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $firstBarang->id,
            'qty' => 10,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $secondBarang->id,
            'qty' => 10,
            'hpp_terakhir' => 2500,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_pengeluaran.create'], unitBisnis: $store);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('store.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'jenis_penerima' => 'karyawan',
                'pemohon' => 'Teknisi',
                'items' => [
                    ['barang_id' => $firstBarang->id, 'qty' => 2],
                    ['barang_id' => $secondBarang->id, 'qty' => 3],
                ],
            ])
            ->assertRedirect(route('store.pengeluaran.index', ['tab' => 'histori']));

        $issue = Pengeluaran::query()->firstOrFail();
        $this->assertEquals(1000, (float) $issue->hpp_unit_snapshot);
        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $issue->id,
            'barang_id' => $firstBarang->id,
            'qty' => 2,
            'hpp_unit_snapshot' => 1000,
            'nilai_pengeluaran' => 2000,
        ]);
        $this->assertDatabaseHas('detail_pengeluarans', [
            'pengeluaran_id' => $issue->id,
            'barang_id' => $secondBarang->id,
            'qty' => 3,
            'hpp_unit_snapshot' => 2500,
            'nilai_pengeluaran' => 7500,
        ]);
    }

    public function test_barang_search_only_lists_active_store_stock_for_the_current_unit(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $activeBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-SCOPE-001',
            'nama' => 'Filter Aktif',
            'is_aktif' => true,
        ]);
        $otherUnitBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-SCOPE-002',
            'nama' => 'Filter Unit Lain',
            'is_aktif' => true,
        ]);
        $inactiveStockBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'ISSUE-SCOPE-003',
            'nama' => 'Filter Stok Nonaktif',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $activeBarang->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $otherUnitBarang->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $inactiveStockBarang->id,
            'qty' => 5,
            'hpp_terakhir' => 1000,
            'is_aktif' => false,
        ]);
        $user = $this->createUserWithPermissions(
            ['store_pengeluaran.create', 'store_stok.read'],
            unitBisnis: $store,
        );

        $response = $this->actingAs($user)
            ->getJson(route('store.pengeluaran.barang-search', ['q' => 'Filter']))
            ->assertOk();

        $returnedIds = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$activeBarang->id], $returnedIds);
    }

    public function test_user_without_store_issue_permission_cannot_create_an_internal_issue(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('store.pengeluaran.store'), [])
            ->assertForbidden();
    }
}
