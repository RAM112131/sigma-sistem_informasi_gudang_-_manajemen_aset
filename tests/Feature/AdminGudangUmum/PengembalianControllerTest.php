<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DetailPengembalian;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Satuan;
use App\Models\Stok;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class PengembalianControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_read_request_shows_only_returns_for_the_assigned_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-RETURN-READ', 'Gudang Return Terpilih');
        $otherUnit = $this->createUnitBisnis('TEST-RETURN-OTHER', 'Gudang Return Lain');
        $user = $this->createUserWithPermissions(
            ['admin_gu.pengembalian.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );
        $visibleReturn = Pengembalian::query()->create([
            'nomor_pengembalian' => 'RET-READ-VISIBLE',
            'unit_bisnis_id' => $assignedUnit->id,
            'tanggal_pengembalian' => '2026-12-16',
            'dicatat_oleh' => $user->id,
            'status' => 'draft',
        ]);
        Pengembalian::query()->create([
            'nomor_pengembalian' => 'RET-READ-HIDDEN',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_pengembalian' => '2026-12-16',
            'dicatat_oleh' => $user->id,
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.transaksi.pengembalian.index'))
            ->assertOk()
            ->assertViewHas('pengembalians', fn ($returns): bool => $returns->getCollection()->modelKeys() === [$visibleReturn->id]);
    }

    public function test_admin_gu_return_is_tracked_per_divisi_and_posted_directly(): void
    {
        $unit = $this->createUnitBisnis();
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'RETURN-GU-001',
            'nama' => 'Kunci Pas',
            'is_aktif' => true,
        ]);
        $divisiA = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Jeroan',
            'is_aktif' => true,
        ]);
        $divisiB = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Bersih',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.pengembalian.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        // Divisi A: 2 pengeluaran (older HPP 100, latest HPP 150) -> total 10 pcs
        $issueAOld = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-14122026-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-14',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $issueAOld->id,
            'barang_id' => $barang->id,
            'divisi_peminta_id' => $divisiA->id_divisi_peminta,
            'qty' => 4,
            'satuan_id' => $satuan->id_satuan,
            'hpp_unit_saat_transaksi' => 100,
        ]);

        $issueANew = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-15122026-002',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-15',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $issueANew->id,
            'barang_id' => $barang->id,
            'divisi_peminta_id' => $divisiA->id_divisi_peminta,
            'qty' => 6,
            'satuan_id' => $satuan->id_satuan,
            'hpp_unit_saat_transaksi' => 150,
        ]);

        // Divisi B: 4 pcs of the SAME barang
        $issueB = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-15122026-003',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-15',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $issueB->id,
            'barang_id' => $barang->id,
            'divisi_peminta_id' => $divisiB->id_divisi_peminta,
            'qty' => 4,
            'satuan_id' => $satuan->id_satuan,
            'hpp_unit_saat_transaksi' => 120,
        ]);

        // Divisi A returns 5 pcs with kondisi='rusak' (even if client tampers qty_layak_pakai, backend must force 0)
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengembalian.store'), [
                'divisi_peminta_id' => $divisiA->id_divisi_peminta,
                'tanggal_pengembalian' => '2026-12-16',
                'dikembalikan_oleh_nama' => 'Si A',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_dikembalikan' => 5,
                    'qty_layak_pakai' => 5,
                    'qty_rusak' => 0,
                    'kondisi' => 'rusak',
                    'catatan' => 'Barang rusak',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengembalian.index', ['tab' => 'riwayat']));

        $returnA = Pengembalian::query()->where('divisi_peminta_id', $divisiA->id_divisi_peminta)->firstOrFail();
        $this->assertSame('posted', $returnA->status);
        $this->assertSame($issueANew->id, $returnA->pengeluaran_asal_id);
        // Stock stays 10 because status is 'rusak' (history only)
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $detailA = DetailPengembalian::query()->where('pengembalian_id', $returnA->id)->firstOrFail();
        $this->assertSame('0.0000', (string) $detailA->qty_layak_pakai);
        $this->assertSame('5.0000', (string) $detailA->qty_rusak);
        $this->assertSame('150.000000', (string) $detailA->nilai_unit_referensi);

        // Divisi A cannot exceed its own remaining balance (10 - 5 = 5)
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengembalian.store'), [
                'divisi_peminta_id' => $divisiA->id_divisi_peminta,
                'tanggal_pengembalian' => '2026-12-16',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_dikembalikan' => 6,
                    'qty_layak_pakai' => 6,
                    'qty_rusak' => 0,
                    'kondisi' => 'layak',
                ]],
            ])
            ->assertSessionHasErrors('items');

        // Divisi B returns 3 pcs with kondisi='layak' -> adds 3 to stock (10 + 3 = 13)
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengembalian.store'), [
                'divisi_peminta_id' => $divisiB->id_divisi_peminta,
                'tanggal_pengembalian' => '2026-12-16',
                'dikembalikan_oleh_nama' => 'Si B',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_dikembalikan' => 3,
                    'qty_layak_pakai' => 0,
                    'qty_rusak' => 3,
                    'kondisi' => 'layak',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengembalian.index', ['tab' => 'riwayat']));

        $this->assertSame('13.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $returnB = Pengembalian::query()->where('divisi_peminta_id', $divisiB->id_divisi_peminta)->firstOrFail();
        $this->assertSame($issueB->id, $returnB->pengeluaran_asal_id);
        $detailB = DetailPengembalian::query()->where('pengembalian_id', $returnB->id)->firstOrFail();
        $this->assertSame('3.0000', (string) $detailB->qty_layak_pakai);
        $this->assertSame('0.0000', (string) $detailB->qty_rusak);
        $this->assertSame('120.000000', (string) $detailB->nilai_unit_referensi);
    }
}
