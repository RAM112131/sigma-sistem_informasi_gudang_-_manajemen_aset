<?php

declare(strict_types=1);

namespace Tests\Feature\RecordingGudangUmum;

use App\Models\AuditLog;
use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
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

    public function test_recording_issue_is_reported_without_posting_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('REC-GU-001');
        $divisi = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Bagian Produksi',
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
            ->post(route('unit-bisnis.operasional-gu.bukti.store'), [
                'jenis' => 'pengeluaran',
                'tanggal' => '2026-12-16',
                'nomor_bukti_asal' => 'BPB-FISIK-001',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 3,
                    'divisi_peminta_id' => $divisi->id_divisi_peminta,
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengeluaran']));

        $report = AuditLog::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('action', 'gu.physical.report')
            ->firstOrFail();
        $this->assertSame('pengeluaran', $report->changes['jenis']);
        $this->assertSame($user->id, $report->causer_id);
        $this->assertSame('BPB-FISIK-001', $report->changes['nomor_bukti_asal']);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(1, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->count());
    }

    public function test_recording_return_preserves_condition_details_without_posting_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barangLayak = $this->createBarang('REC-GU-001');
        $barangRusak = $this->createBarang('REC-GU-002');
        $user = $this->recordingUser($unit, ['recording_gu.pengembalian.create']);

        foreach ([$barangLayak, $barangRusak] as $barang) {
            app(StockLedgerService::class)->recordInitialStock(
                unit: $unit,
                barang: $barang,
                qty: 5,
                hargaAwal: 100,
                tanggalAcuan: '2026-12-01',
                userId: $user->id,
            );
        }

        $this->actingAs($user)
            ->post(route('unit-bisnis.operasional-gu.bukti.store'), [
                'jenis' => 'pengembalian',
                'tanggal' => '2026-12-16',
                'pihak_terkait' => 'Bagian Produksi',
                'items' => [[
                    'barang_id' => $barangLayak->id,
                    'qty' => 3,
                    'qty_layak_pakai' => 3,
                    'qty_rusak' => 0,
                    'kondisi' => 'layak',
                ], [
                    'barang_id' => $barangRusak->id,
                    'qty' => 1,
                    'qty_layak_pakai' => 0,
                    'qty_rusak' => 1,
                    'kondisi' => 'rusak',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengembalian']));

        $report = AuditLog::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('action', 'gu.physical.report')
            ->firstOrFail();
        $this->assertSame('pengembalian', $report->changes['jenis']);
        $this->assertSame(3.0, (float) $report->changes['items'][0]['qty_layak_pakai']);
        $this->assertSame(1.0, (float) $report->changes['items'][1]['qty_rusak']);
        $this->assertCount(2, $report->changes['items']);
        $this->assertDatabaseCount('pengembalians', 0);
        $this->assertSame(2, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->count());
        $this->assertSame(
            ['5.0000', '5.0000'],
            Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->orderBy('barang_id')
                ->pluck('qty')
                ->all(),
        );
    }

    private function recordingUser(UnitBisnis $unit, array $permissions): User
    {
        return $this->createUserWithPermissions(
            $permissions,
            roleName: 'Recording Gudang Umum '.implode('-', $permissions),
            unitBisnis: $unit,
        );
    }

    private function createBarang(string $kode): Barang
    {
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori '.$kode]);
        $satuan = Satuan::query()->firstOrCreate(['nama' => 'Pcs'], ['nama_panjang' => 'Pcs']);

        return Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => $kode,
            'nama' => 'Sarung Tangan',
            'is_aktif' => true,
        ]);
    }
}
