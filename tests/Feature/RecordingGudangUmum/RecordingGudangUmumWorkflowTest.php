<?php

declare(strict_types=1);

namespace Tests\Feature\RecordingGudangUmum;

use App\Models\Barang;
use App\Models\DetailPengembalian;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class RecordingGudangUmumWorkflowTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_recording_issue_waits_for_admin_reconciliation_without_changing_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('REC-GU-001');
        $divisi = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'kode' => 'DIV-REC-001',
            'nama' => 'Bagian Produksi',
            'dapat_mengajukan' => true,
            'dapat_menerima' => true,
            'is_aktif' => true,
        ]);
        $user = $this->recordingUser($unit, ['recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create']);

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.recording-gu.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'nomor_bukti_asal' => 'BPB-FISIK-001',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 3,
                    'divisi_peminta_id' => $divisi->id,
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.recording-gu.pengeluaran.index'));

        $issue = Pengeluaran::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('menunggu_rekonsiliasi', $issue->status);
        $this->assertSame($user->id, $issue->dicatat_oleh);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(1, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->count());
    }

    public function test_recording_return_is_queued_for_verification_and_keeps_good_and_damaged_quantities(): void
    {
        $unit = $this->createUnitBisnis();
        $barangLayak = $this->createBarang('REC-GU-001');
        $barangRusak = $this->createBarang('REC-GU-002');
        $user = $this->recordingUser($unit, ['recording_gu.pengembalian.create']);

        $this->actingAs($user)
            ->post(route('unit-bisnis.recording-gu.pengembalian.store'), [
                'tanggal_pengembalian' => '2026-12-16',
                'dikembalikan_oleh_nama' => 'Bagian Produksi',
                'items' => [[
                    'barang_id' => $barangLayak->id,
                    'qty_dikembalikan' => 3,
                    'qty_layak_pakai' => 3,
                    'qty_rusak' => 0,
                    'kondisi' => 'layak',
                ], [
                    'barang_id' => $barangRusak->id,
                    'qty_dikembalikan' => 1,
                    'qty_layak_pakai' => 0,
                    'qty_rusak' => 1,
                    'kondisi' => 'rusak',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.recording-gu.pengembalian.index'));

        $return = Pengembalian::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('menunggu_verifikasi', $return->status);
        $this->assertSame($user->id, $return->diperiksa_oleh);
        $this->assertSame(3.0, (float) DetailPengembalian::query()
            ->where('pengembalian_id', $return->id)
            ->where('barang_id', $barangLayak->id)
            ->value('qty_layak_pakai'));
        $this->assertSame(1.0, (float) DetailPengembalian::query()
            ->where('pengembalian_id', $return->id)
            ->where('barang_id', $barangRusak->id)
            ->value('qty_rusak'));
        $this->assertSame(2, DetailPengembalian::query()->where('pengembalian_id', $return->id)->count());
    }

    private function recordingUser(UnitBisnis $unit, array $permissions): User
    {
        return $this->createUserWithPermissions(
            $permissions,
            roleName: 'Recording Gudang Umum',
            unitBisnis: $unit,
        );
    }

    private function createBarang(string $kode): Barang
    {
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori '.$kode]);
        $satuan = Satuan::query()->create(['kode' => $kode, 'nama' => 'Pcs']);

        return Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $kategori->id,
            'satuan_id' => $satuan->id,
            'kode' => $kode,
            'nama' => 'Sarung Tangan',
            'is_aktif' => true,
        ]);
    }
}
