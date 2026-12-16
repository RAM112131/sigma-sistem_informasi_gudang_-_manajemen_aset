<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailStokOpname;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\StokOpname;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class StokOpnameControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_opname_draft_keeps_stock_unchanged_and_approved_adjustment_is_posted_to_the_assigned_unit(): void
    {
        $otherUnit = $this->createUnitBisnis('TEST-GU-1', 'Gudang Umum Satu');
        $assignedUnit = $this->createUnitBisnis('TEST-GU-2', 'Gudang Umum Dua');
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $satuan = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $kategori->id,
            'satuan_id' => $satuan->id,
            'kode' => 'OPNAME-GU-001',
            'nama' => 'Lampu',
            'harga_satuan' => 100,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            [
                'admin_gu.stok_opname.read',
                'admin_gu.stok_opname.create',
                'admin_gu.stok_opname.update',
                'opname.adjust.approve',
            ],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );
        $this->travelTo('2026-12-16 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $assignedUnit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );
        app(StockLedgerService::class)->recordInitialStock(
            unit: $otherUnit,
            barang: $barang,
            qty: 3,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        StokOpname::query()->create([
            'nomor_opname' => 'SO-OTHER-202612',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_opname' => now(),
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'draft',
            'dicatat_oleh' => $user->id,
        ]);

        $payload = [
            'periode' => '2026-12',
            'items' => [[
                'barang_id' => $barang->id,
                'qty_fisik' => 12,
                'catatan' => 'Selisih hasil hitung fisik',
            ]],
        ];

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.stok-opname.draft'), $payload)
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertSessionHas('success');

        $opname = StokOpname::query()
            ->where('unit_bisnis_id', $assignedUnit->id)
            ->where('periode', '2026-12-01')
            ->firstOrFail();
        $this->assertSame($assignedUnit->id, $opname->unit_bisnis_id);
        $this->assertSame('draft', $opname->status);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $assignedUnit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame('3.0000', Stok::query()
            ->where('unit_bisnis_id', $otherUnit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertDatabaseHas('detail_stok_opname', [
            'stok_opname_id' => $opname->id,
            'barang_id' => $barang->id,
            'qty_sistem' => 10,
            'qty_fisik' => 12,
            'selisih_qty' => 2,
        ]);
        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertViewHas('opname', fn (StokOpname $visibleOpname): bool => $visibleOpname->is($opname));
        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.drafts'))
            ->assertOk()
            ->assertViewHas('drafts', fn ($drafts): bool => $drafts->getCollection()->modelKeys() === [$opname->id]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.stok-opname.apply'), $payload)
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertSessionHas('success');

        $this->assertSame('selesai', $opname->fresh()->status);
        $this->assertSame('12.0000', Stok::query()
            ->where('unit_bisnis_id', $assignedUnit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(2, MutasiStok::query()
            ->where('unit_bisnis_id', $assignedUnit->id)
            ->where('barang_id', $barang->id)
            ->count());
        $this->assertSame('disesuaikan', DetailStokOpname::query()
            ->where('stok_opname_id', $opname->id)
            ->where('barang_id', $barang->id)
            ->value('status_tindak_lanjut'));
    }
}
