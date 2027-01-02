<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\PeriodeStok;
use App\Models\SaldoStokPeriode;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\StokOpname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class Fase4ModulesTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_closing_period_creates_reusable_snapshot_and_blocks_pending_opname(): void
    {
        $unit = $this->createUnitBisnis('GU-CL', 'Gudang Umum Tutup');
        $user = $this->createUserWithPermissions(
            ['admin_gu.periode.close', 'periode.reopen'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Umum']);
        $satuan = Satuan::query()->create(['nama' => 'Unit', 'nama_panjang' => 'Unit']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'SNAP-001',
            'nama' => 'Barang Snapshot',
            'is_aktif' => true,
        ]);

        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => null,
            'qty' => 25,
            'nilai_persediaan' => 250000,
            'hpp_terakhir' => 10000,
            'is_aktif' => true,
        ]);

        $periode = PeriodeStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'kode_periode' => '2026-12',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'terbuka',
            'dibuka_oleh' => $user->id,
        ]);

        $opname = StokOpname::query()->create([
            'nomor_opname' => 'SO-PEND-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_opname' => '2026-12-20 10:00:00',
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'diajukan',
            'dicatat_oleh' => $user->id,
        ]);

        // Pending opname blocks close
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.close', $periode))
            ->assertSessionHas('error');
        $this->assertSame('terbuka', $periode->fresh()->status);

        // Once resolved, close writes snapshot
        $opname->update(['status' => 'selesai']);
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.close', $periode))
            ->assertRedirect(route('unit-bisnis.admin-gu.periode.index'));

        $this->assertSame('ditutup', $periode->fresh()->status);
        $this->assertSame(1, SaldoStokPeriode::query()->where('periode_stok_id', $periode->id)->count());
        $snapshot = SaldoStokPeriode::query()->where('periode_stok_id', $periode->id)->firstOrFail();
        $this->assertSame('25.0000', $snapshot->qty_akhir);
        $this->assertSame('closed', $snapshot->status);

        // Reopen and re-close must replace snapshot cleanly (no duplicate NULL lokasi_id rows)
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.reopen', $periode), [
                'alasan_buka_kembali' => 'Uji tutup ulang',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.close', $periode))
            ->assertRedirect();

        $this->assertSame(1, SaldoStokPeriode::query()->where('periode_stok_id', $periode->id)->count());
    }
}
