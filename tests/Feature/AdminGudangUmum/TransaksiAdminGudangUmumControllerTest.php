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
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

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
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));
        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();

        $otherUser = $this->adminGudangUser($otherUnit, ['admin_gu.lembar_kerja.create']);
        $this->actingAs($otherUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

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

    public function test_create_request_saves_an_issue_as_draft_without_changing_stock(): void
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
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'divisi_peminta_id' => $divisi->id_divisi_peminta,
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'));

        $issue = Pengeluaran::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('draft', $issue->status);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));

    }

    public function test_reconcile_request_posts_an_issue_and_reduces_unit_stock(): void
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

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'divisi_peminta_id' => $divisi->id_divisi_peminta,
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'));
        $issue = Pengeluaran::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $issue), [])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'));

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
