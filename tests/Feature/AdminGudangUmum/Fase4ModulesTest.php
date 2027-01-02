<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\PeriodeStok;
use App\Models\PrintExportProfile;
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

    public function test_persetujuan_inbox_is_unit_scoped_and_requires_auth(): void
    {
        $this->get(route('unit-bisnis.admin-gu.persetujuan.index'))->assertRedirectToRoute('login');

        $unitA = $this->createUnitBisnis('GU-P-A', 'Gudang Umum A');
        $unitB = $this->createUnitBisnis('GU-P-B', 'Gudang Umum B');
        $userA = $this->createUserWithPermissions(['admin_gu.stok_opname.read'], roleName: 'Admin Gudang Umum', unitBisnis: $unitA);

        StokOpname::query()->create([
            'nomor_opname' => 'SO-A-001',
            'unit_bisnis_id' => $unitA->id,
            'tanggal_opname' => now(),
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'diajukan',
            'dicatat_oleh' => $userA->id,
            'diajukan_at' => now(),
        ]);

        StokOpname::query()->create([
            'nomor_opname' => 'SO-B-001',
            'unit_bisnis_id' => $unitB->id,
            'tanggal_opname' => now(),
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'diajukan',
            'dicatat_oleh' => $userA->id,
            'diajukan_at' => now(),
        ]);

        $this->actingAs($userA)
            ->get(route('unit-bisnis.admin-gu.persetujuan.index'))
            ->assertOk()
            ->assertSee('SO-A-001')
            ->assertDontSee('SO-B-001');
    }

    public function test_print_export_settings_saves_per_unit_and_enforces_permission(): void
    {
        $unit = $this->createUnitBisnis('GU-PE', 'Gudang Umum Cetak');
        $unauthorized = $this->createUserWithPermissions(['admin_gu.laporan.read'], roleName: 'Admin GU Read Only', unitBisnis: $unit);
        $authorized = $this->createUserWithPermissions(['admin_gu.laporan.export'], roleName: 'Admin GU Export Only', unitBisnis: $unit);

        $this->actingAs($unauthorized)
            ->put(route('unit-bisnis.admin-gu.print-export-settings.update'), [
                'excel_nama_perusahaan' => 'PT X',
                'excel_judul_header' => 'Judul X',
                'excel_orientasi' => 'landscape',
            ])
            ->assertForbidden();

        $this->actingAs($authorized)
            ->get(route('unit-bisnis.admin-gu.print-export-settings.index'))
            ->assertOk()
            ->assertSee('Pengaturan Ekspor Excel')
            ->assertDontSee('PDF');

        $this->actingAs($authorized)
            ->put(route('unit-bisnis.admin-gu.print-export-settings.update'), [
                'excel_nama_perusahaan' => 'PT Uji Nusantara',
                'excel_judul_header' => 'Laporan Gudang Umum',
                'excel_alamat' => 'Jl. Contoh 1',
                'excel_orientasi' => 'portrait',
                'excel_footer_text' => 'Arsip resmi.',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.print-export-settings.index'));

        $this->actingAs($authorized)
            ->from(route('unit-bisnis.admin-gu.print-export-settings.index'))
            ->put(route('unit-bisnis.admin-gu.print-export-settings.update'), [
                'excel_nama_perusahaan' => 'PT Uji Nusantara',
                'excel_judul_header' => 'Laporan Gudang Umum',
                'excel_orientasi' => 'diagonal',
            ])
            ->assertSessionHasErrors('excel_orientasi');

        $profile = PrintExportProfile::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('PT Uji Nusantara', $profile->nama_perusahaan);
        $this->assertSame('portrait', $profile->orientasi);
        $this->assertSame('Arsip resmi.', $profile->footer_text);

        $otherUnit = $this->createUnitBisnis('GU-PE-B', 'Gudang Umum Lain');
        $otherUser = $this->createUserWithPermissions(
            ['admin_gu.laporan.export'],
            roleName: 'Admin GU Export Unit Lain',
            unitBisnis: $otherUnit,
        );

        $this->actingAs($otherUser)
            ->put(route('unit-bisnis.admin-gu.print-export-settings.update'), [
                'excel_nama_perusahaan' => 'PT Unit Lain',
                'excel_judul_header' => 'Laporan Unit Lain',
                'excel_orientasi' => 'landscape',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.print-export-settings.index'));

        $this->assertSame(
            'PT Uji Nusantara',
            PrintExportProfile::query()->where('unit_bisnis_id', $unit->id)->value('nama_perusahaan'),
        );
        $this->assertSame(
            'PT Unit Lain',
            PrintExportProfile::query()->where('unit_bisnis_id', $otherUnit->id)->value('nama_perusahaan'),
        );
    }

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
