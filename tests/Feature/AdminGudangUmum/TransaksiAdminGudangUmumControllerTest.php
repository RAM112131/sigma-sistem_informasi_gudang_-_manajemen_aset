<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class TransaksiAdminGudangUmumControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_saves_receipt_as_draft_without_posting_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('LEMBAR-RCV-001');
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Pengujian',
            'is_aktif' => true,
        ]);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->id_supplier,
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_real' => 4,
                    'cost' => 125.5,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat']));

        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('draft', $receipt->status);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_post_request_adds_a_draft_receipt_once_for_its_assigned_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('TEST-GU-OTHER', 'Gudang Umum Lain');
        $barang = $this->createBarang('LEMBAR-RCV-POST-001');
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Pengujian',
            'is_aktif' => true,
        ]);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->id_supplier,
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_real' => 4,
                    'cost' => 125.5,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat']));
        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();

        $otherUser = $this->adminGudangUser($otherUnit, ['admin_gu.lembar_kerja.create']);
        $this->actingAs($otherUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat']));

        $this->assertSame('posted', $receipt->fresh()->status);
        $this->assertSame('4.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(1, MutasiStok::query()
            ->where('referensi_type', Penerimaan::class)
            ->where('referensi_id', $receipt->id)
            ->count());

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertForbidden();

        $this->assertSame('4.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
    }

    public function test_create_request_posts_an_issue_directly_and_reduces_unit_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('LEMBAR-ISS-001');
        $divisi = $this->createDivisi($unit);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'divisi_peminta_id' => $divisi->id_divisi_peminta,
                    'catatan' => 'Pengambilan pagi',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index', ['tab' => 'riwayat']));

        $issue = Pengeluaran::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('posted', $issue->status);
        $this->assertSame($user->id, $issue->posted_by);
        $this->assertSame('Pengambilan pagi', $issue->details()->first()->keterangan_detail);
        $this->assertSame('8.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));

        // Duplicate post on already-posted issue is forbidden
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $issue))
            ->assertForbidden();
    }

    public function test_reconcile_request_posts_a_legacy_draft_issue_and_reduces_unit_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('LEMBAR-ISS-RECONCILE-001');
        $divisi = $this->createDivisi($unit);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');
        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $issue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-16122026-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-16',
            'status' => 'draft',
            'dicatat_oleh' => $user->id,
        ]);
        $issue->details()->create([
            'barang_id' => $barang->id,
            'qty' => 2,
            'satuan_id' => $barang->satuan_id,
            'divisi_peminta_id' => $divisi->id_divisi_peminta,
        ]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $issue), [])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index', ['tab' => 'riwayat']));

        $this->assertSame('posted', $issue->fresh()->status);
        $this->assertSame('8.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(2, MutasiStok::query()
            ->where('barang_id', $barang->id)
            ->where('unit_bisnis_id', $unit->id)
            ->count());
    }

    public function test_valid_and_invalid_pelaksana_fisik_are_handled_without_server_error(): void
    {
        $unit = $this->createUnitBisnis('GU-PF', 'Gudang Umum PF');
        $otherUnit = $this->createUnitBisnis('GU-PF-OTHER', 'Gudang Umum PF Lain');
        $barang = $this->createBarang('PF-001');
        $supplier = Supplier::query()->create(['nama' => 'Supplier PF', 'is_aktif' => true]);

        $admin = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin GU PF',
            unitBisnis: $unit,
        );
        $recording = $this->createUserWithPermissions(
            ['recording_gu.operasional.report'],
            roleName: 'Recording Gudang Umum',
            unitBisnis: $unit,
        );
        $otherUnitRecording = $this->createUserWithPermissions(
            ['recording_gu.operasional.report'],
            roleName: 'Recording GU Lain',
            unitBisnis: $otherUnit,
        );

        // Valid Recording GU operator succeeds (previously crashed 500 BadMethodCallException)
        $this->actingAs($admin)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->id_supplier,
                'pelaksana_fisik_id' => $recording->id,
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_real' => 3,
                    'cost' => 1000,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat']));

        $this->assertDatabaseHas('penerimaans', [
            'unit_bisnis_id' => $unit->id,
            'dicatat_oleh' => $admin->id,
            'pelaksana_fisik_id' => $recording->id,
        ]);

        // Cross-unit operator returns 422 validation error instead of 500
        $this->actingAs($admin)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->id_supplier,
                'pelaksana_fisik_id' => $otherUnitRecording->id,
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_real' => 1,
                    'cost' => 1000,
                ]],
            ])
            ->assertSessionHasErrors('pelaksana_fisik_id');
    }

    public function test_empty_draft_receipt_cannot_be_posted_and_creator_is_preserved_on_issue_post(): void
    {
        $unit = $this->createUnitBisnis('GU-AUDIT', 'Gudang Umum Audit');
        $barang = $this->createBarang('AUD-001');
        $divisi = $this->createDivisi($unit);
        $creator = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin GU Creator',
            unitBisnis: $unit,
        );
        $poster = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin GU Poster',
            unitBisnis: $unit,
        );

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $creator->id,
        );

        $emptyReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-EMPTY-001',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'lainnya',
            'tanggal_penerimaan' => '2026-12-16',
            'status' => 'draft',
            'dicatat_oleh' => $creator->id,
        ]);

        $this->actingAs($poster)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $emptyReceipt))
            ->assertSessionHas('error');

        $this->assertSame('draft', $emptyReceipt->fresh()->status);

        // Legacy draft issue created by $creator, posted by $poster -> dicatat_oleh stays $creator
        $issue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-AUD-16122026-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-16',
            'status' => 'draft',
            'dicatat_oleh' => $creator->id,
        ]);
        $issue->details()->create([
            'barang_id' => $barang->id,
            'qty' => 2,
            'satuan_id' => $barang->satuan_id,
            'divisi_peminta_id' => $divisi->id_divisi_peminta,
        ]);

        $this->actingAs($poster)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $issue))
            ->assertRedirect();

        $freshIssue = $issue->fresh();
        $this->assertSame('posted', $freshIssue->status);
        $this->assertSame($creator->id, $freshIssue->dicatat_oleh);
        $this->assertSame($poster->id, $freshIssue->posted_by);
    }

    public function test_admin_gu_can_open_operasional_page_in_review_mode(): void
    {
        $unit = $this->createUnitBisnis('GU-REV', 'Gudang Umum Review');
        $admin = $this->createUserWithPermissions(
            ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin GU Review',
            unitBisnis: $unit,
        );

        $this->actingAs($admin)
            ->get(route('unit-bisnis.operasional-gu.index'))
            ->assertOk()
            ->assertSee('Mode Tinjauan Admin GU')
            ->assertDontSee('Kirim Bukti ke Admin GU');
    }

    private function adminGudangUser(UnitBisnis $unit, array $permissions): User
    {
        return $this->createUserWithPermissions(
            $permissions,
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
    }

    private function createBarang(string $kode): Barang
    {
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori '.$kode]);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);

        return Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => $kode,
            'nama' => 'Barang '.$kode,
            'is_aktif' => true,
        ]);
    }

    private function createDivisi(UnitBisnis $unit): DivisiPeminta
    {
        return DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Bagian Operasional',
            'is_aktif' => true,
        ]);
    }
}
