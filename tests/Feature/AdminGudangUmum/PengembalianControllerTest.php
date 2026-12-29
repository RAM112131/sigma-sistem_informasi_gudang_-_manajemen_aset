<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DetailPengembalian;
use App\Models\KategoriBarang;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Satuan;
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

    public function test_admin_gu_return_is_saved_as_a_draft_without_posting_stock(): void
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
        $user = $this->createUserWithPermissions(
            ['admin_gu.pengembalian.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $pengeluaran = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'ISS-RETURN-SOURCE-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-15',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $pengeluaran->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'satuan_id' => $satuan->id_satuan,
            'hpp_unit_saat_transaksi' => 100,
        ]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.transaksi.pengembalian.store'), [
                'pengeluaran_asal_id' => $pengeluaran->id,
                'tanggal_pengembalian' => '2026-12-16',
                'dikembalikan_oleh_nama' => 'Bagian Pemeliharaan',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_dikembalikan' => 3,
                    'qty_layak_pakai' => 0,
                    'qty_rusak' => 3,
                    'kondisi' => 'rusak',
                    'catatan' => 'Tidak layak digunakan',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.transaksi.pengembalian.index'));

        $return = Pengembalian::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('draft', $return->status);
        $this->assertSame($user->id, $return->dicatat_oleh);
        $this->assertDatabaseHas('detail_pengembalians', [
            'pengembalian_id' => $return->id,
            'barang_id' => $barang->id,
            'qty_dikembalikan' => 3,
            'qty_layak_pakai' => 0,
            'qty_rusak' => 3,
            'kondisi' => 'rusak',
        ]);
        $this->assertSame(1, DetailPengembalian::query()->where('pengembalian_id', $return->id)->count());
    }
}
