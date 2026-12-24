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

    public function test_read_request_lists_only_drafts_for_the_assigned_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-OPNAME-READ', 'Gudang Opname Terpilih');
        $otherUnit = $this->createUnitBisnis('TEST-OPNAME-OTHER', 'Gudang Opname Lain');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );
        $visibleDraft = $this->createDraftOpname($assignedUnit->id, $user->id, 'SO-READ-VISIBLE');
        $this->createDraftOpname($otherUnit->id, $user->id, 'SO-READ-HIDDEN');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.drafts'))
            ->assertOk()
            ->assertViewHas('drafts', fn ($drafts): bool => $drafts->getCollection()->modelKeys() === [$visibleDraft->id]);
    }

    public function test_index_renders_the_stocktake_workflow_for_the_assigned_unit(): void
    {
        $unit = $this->createUnitBisnis('TEST-OPNAME-INDEX', 'Gudang Umum Opname Index');
        $category = KategoriBarang::query()->create(['nama' => 'Perlengkapan Opname Index']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-INDEX-001',
            'nama' => 'Barang untuk Opname',
            'harga_satuan' => 100,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->getKey(),
            'qty' => 3,
            'nilai_persediaan' => 300,
            'hpp_terakhir' => 100,
            'minimum_stok' => 1,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->travelTo('2026-12-25 10:00:00');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertSee('Hitung Stok Fisik')
            ->assertSee($unit->nama)
            ->assertSee('OPNAME-INDEX-001')
            ->assertSee('name="items[0][qty_fisik]"', false)
            ->assertSee('Simpan draf');
    }

    public function test_create_request_saves_an_opname_draft_without_changing_stock(): void
    {
        $otherUnit = $this->createUnitBisnis('TEST-GU-1', 'Gudang Umum Satu');
        $assignedUnit = $this->createUnitBisnis('TEST-GU-2', 'Gudang Umum Dua');
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-GU-001',
            'nama' => 'Lampu',
            'harga_satuan' => 100,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            [
                'admin_gu.stok_opname.read',
                'admin_gu.stok_opname.create',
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
    }

    public function test_apply_request_posts_an_approved_opname_adjustment(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-APPLY', 'Gudang Umum Opname');
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan Opname']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-APPLY-001',
            'nama' => 'Lampu',
            'harga_satuan' => 100,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            [
                'admin_gu.stok_opname.create',
                'admin_gu.stok_opname.update',
                'opname.adjust.approve',
            ],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $this->travelTo('2026-12-16 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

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
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']));
        $opname = StokOpname::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('periode', '2026-12-01')
            ->firstOrFail();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.stok-opname.apply'), $payload)
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertSessionHas('success');

        $this->assertSame('selesai', $opname->fresh()->status);
        $this->assertSame('12.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(2, MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->count());
        $this->assertSame('disesuaikan', DetailStokOpname::query()
            ->where('stok_opname_id', $opname->id)
            ->where('barang_id', $barang->id)
            ->value('status_tindak_lanjut'));
    }

    private function createDraftOpname(int $unitBisnisId, int $userId, string $number): StokOpname
    {
        return StokOpname::query()->create([
            'nomor_opname' => $number,
            'unit_bisnis_id' => $unitBisnisId,
            'tanggal_opname' => '2026-12-16',
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'draft',
            'dicatat_oleh' => $userId,
        ]);
    }
}
