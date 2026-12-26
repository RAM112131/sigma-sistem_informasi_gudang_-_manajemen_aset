<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\HppHistory;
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

final class KoreksiReversalControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_posted_receipt_can_be_reversed_and_stock_is_reduced(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('REV-RCV-001');
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Reversal',
            'is_aktif' => true,
        ]);
        $user = $this->adminUser($unit, [
            'admin_gu.lembar_kerja.create',
            'admin_gu.koreksi.reverse',
        ]);
        $this->travelTo('2026-12-26 10:00:00');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->getKey(),
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->getKey(),
                    'qty_real' => 4,
                    'cost' => 100,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->getKey())->firstOrFail();
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));
        $this->assertSame('4.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('barang_id', $barang->getKey())
            ->value('qty'));

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.koreksi.store'), [
                'jenis' => 'penerimaan',
                'transaksi_id' => $receipt->getKey(),
                'alasan' => 'Qty penerimaan salah dicatat.',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.koreksi.history'))
            ->assertSessionHas('success');

        $this->assertSame('reversed', $receipt->fresh()->status);
        $this->assertSame('0.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('barang_id', $barang->getKey())
            ->value('qty'));
        $this->assertSame('4.0000', HppHistory::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('barang_id', $barang->getKey())
            ->whereDate('tanggal_efektif', '2026-12-16')
            ->value('qty_akhir'));
        $this->assertSame('0.0000', HppHistory::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('barang_id', $barang->getKey())
            ->whereDate('tanggal_efektif', '2026-12-26')
            ->value('qty_akhir'));
        $sourceMutation = MutasiStok::query()
            ->where('referensi_type', Penerimaan::class)
            ->where('referensi_id', $receipt->getKey())
            ->whereNull('reversal_of_id')
            ->firstOrFail();
        $this->assertDatabaseHas('mutasi_stoks', [
            'unit_bisnis_id' => $unit->getKey(),
            'barang_id' => $barang->getKey(),
            'jenis_mutasi' => MutasiStok::JENIS_REVERSAL,
            'reversal_of_id' => $sourceMutation->getKey(),
        ]);
    }

    public function test_posted_issue_can_be_reversed_and_stock_is_restored(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('REV-ISS-001');
        $divisi = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->getKey(),
            'nama' => 'Bagian Pengujian',
            'is_aktif' => true,
        ]);
        $user = $this->adminUser($unit, [
            'admin_gu.lembar_kerja.create',
            'admin_gu.koreksi.reverse',
        ]);
        $this->travelTo('2026-12-26 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->getKey(),
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->getKey(),
                    'qty' => 3,
                    'divisi_peminta_id' => $divisi->getKey(),
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'));

        $issue = Pengeluaran::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->firstOrFail();
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $issue))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'));
        $this->assertSame('7.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('barang_id', $barang->getKey())
            ->value('qty'));

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.koreksi.store'), [
                'jenis' => 'pengeluaran',
                'transaksi_id' => $issue->getKey(),
                'alasan' => 'Pengeluaran dibatalkan oleh unit.',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.koreksi.history'))
            ->assertSessionHas('success');

        $this->assertSame('reversed', $issue->fresh()->status);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('barang_id', $barang->getKey())
            ->value('qty'));
    }

    public function test_reversal_requires_permission_and_cannot_target_other_transaction_types_or_units(): void
    {
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('OTHER-GU', 'Gudang Umum Lain');
        $barang = $this->createBarang('REV-AUTH-001');
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Reversal',
            'is_aktif' => true,
        ]);
        $owner = $this->adminUser($unit, [
            'admin_gu.lembar_kerja.create',
            'admin_gu.koreksi.reverse',
        ]);
        $this->travelTo('2026-12-26 10:00:00');

        $this->actingAs($owner)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->getKey(),
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->getKey(),
                    'qty_real' => 2,
                    'cost' => 50,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));
        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->getKey())->firstOrFail();
        $this->actingAs($owner)
            ->post(route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $receipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.penerimaan.index'));

        $unprivileged = $this->adminUser($unit, ['admin_gu.koreksi.read']);
        $this->actingAs($unprivileged)
            ->post(route('unit-bisnis.admin-gu.transaksi.koreksi.store'), [
                'jenis' => 'penerimaan',
                'transaksi_id' => $receipt->getKey(),
                'alasan' => 'Tidak berwenang melakukan reversal.',
            ])
            ->assertForbidden();

        $otherUnitUser = $this->adminUser($otherUnit, ['admin_gu.koreksi.reverse']);
        $this->actingAs($otherUnitUser)
            ->post(route('unit-bisnis.admin-gu.transaksi.koreksi.store'), [
                'jenis' => 'penerimaan',
                'transaksi_id' => $receipt->getKey(),
                'alasan' => 'Tidak boleh lintas unit.',
            ])
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('unit-bisnis.admin-gu.transaksi.koreksi.store'), [
                'jenis' => 'pengembalian',
                'transaksi_id' => $receipt->getKey(),
                'alasan' => 'Pengembalian tidak dapat direversal.',
            ])
            ->assertSessionHasErrors('jenis');

        $this->assertSame('posted', $receipt->fresh()->status);
    }

    private function adminUser(UnitBisnis $unit, array $permissions): User
    {
        return $this->createUserWithPermissions(
            $permissions,
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
    }

    private function createBarang(string $kode): Barang
    {
        $category = KategoriBarang::query()->create(['nama' => 'Kategori '.$kode]);
        $unitOfMeasure = Satuan::query()->create([
            'nama' => 'Pcs',
            'nama_panjang' => 'Pcs',
        ]);

        return Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => $kode,
            'nama' => 'Barang '.$kode,
            'is_aktif' => true,
        ]);
    }
}
