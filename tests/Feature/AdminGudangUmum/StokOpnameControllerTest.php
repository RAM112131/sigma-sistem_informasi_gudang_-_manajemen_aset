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

    public function test_index_metrics_count_all_active_items_as_uncounted_before_draft_exists(): void
    {
        $unit = $this->createUnitBisnis('TEST-OPNAME-KPI', 'Gudang Opname KPI');
        $kategori = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPN-KPI-001',
            'nama' => 'Tepung',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'hpp_terakhir' => 10000,
            'nilai_persediaan' => 100000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertViewHas('metrics', static fn (array $metrics): bool => $metrics['total'] === 1
                && $metrics['dihitung'] === 0
                && $metrics['belum'] === 1);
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

    public function test_save_draft_accepts_indonesian_comma_decimal_qty_fisik(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-COMMA', 'Gudang Umum Koma');
        $kategori = KategoriBarang::query()->create(['nama' => 'Bahan Koma']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-KOMA-001',
            'nama' => 'Tepung Terigu',
            'harga_satuan' => 12000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.create', 'admin_gu.stok_opname.update'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $this->travelTo('2026-12-16 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 12000,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.stok-opname.draft'), [
                'periode' => '2026-12',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_fisik' => '12,5',
                    'catatan' => 'Kelebihan setengah kilo',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertSessionHas('success');

        $detail = DetailStokOpname::query()
            ->where('barang_id', $barang->id)
            ->firstOrFail();

        $this->assertEquals(12.5, (float) $detail->qty_fisik);
        $this->assertEquals(2.5, (float) $detail->selisih_qty);
    }

    public function test_opname_must_be_submitted_before_approval_posts_an_adjustment(): void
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
            ->post(route('unit-bisnis.admin-gu.stok-opname.submit'), $payload)
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => '2026-12']))
            ->assertSessionHas('success');

        $this->assertSame('diajukan', $opname->fresh()->status);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));

        $approver = $this->createUserWithPermissions(
            ['opname.adjust.approve'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.stok-opname.approve', $opname), [
                'catatan_keputusan' => 'Coba setujui sendiri.',
            ])
            ->assertSessionHasErrors('opname');

        $this->assertSame('diajukan', $opname->fresh()->status);

        $this->actingAs($approver)
            ->post(route('unit-bisnis.admin-gu.stok-opname.approve', $opname), [
                'catatan_keputusan' => 'Hitungan sudah diverifikasi.',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.adjustments'))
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

    public function test_destroy_draft_deletes_only_draft_for_assigned_unit(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-DEL-1', 'Gudang Hapus Satu');
        $otherUnit = $this->createUnitBisnis('TEST-DEL-2', 'Gudang Hapus Dua');
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori Hapus']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-DEL-001',
            'nama' => 'Barang Hapus',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read', 'admin_gu.stok_opname.update'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );
        $readOnlyUser = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read'],
            roleName: 'Admin Gudang Umum Read Only',
            unitBisnis: $assignedUnit,
        );

        $draft = $this->createDraftOpname($assignedUnit->id, $user->id, 'SO-DEL-DRAFT');
        DetailStokOpname::query()->create([
            'stok_opname_id' => $draft->id,
            'barang_id' => $barang->id,
            'qty_sistem' => 5,
            'qty_fisik' => 5,
            'selisih_qty' => 0,
            'status_tindak_lanjut' => 'belum',
        ]);
        $otherUnitDraft = $this->createDraftOpname($otherUnit->id, $user->id, 'SO-DEL-OTHER');
        $submitted = StokOpname::query()->create([
            'nomor_opname' => 'SO-DEL-SUBMITTED',
            'unit_bisnis_id' => $assignedUnit->id,
            'tanggal_opname' => '2026-11-16',
            'periode' => '2026-11-01',
            'jenis_opname' => 'periodik',
            'status' => 'diajukan',
            'dicatat_oleh' => $user->id,
        ]);

        $this->actingAs($readOnlyUser)
            ->delete(route('unit-bisnis.admin-gu.stok-opname.destroy-draft', $draft))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.stok-opname.destroy-draft', $otherUnitDraft))
            ->assertNotFound();

        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.stok-opname.destroy-draft', $submitted))
            ->assertSessionHasErrors('opname');

        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.stok-opname.destroy-draft', $draft))
            ->assertRedirect(route('unit-bisnis.admin-gu.stok-opname.drafts'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('stok_opnames', ['id' => $draft->id]);
        $this->assertDatabaseMissing('detail_stok_opname', ['stok_opname_id' => $draft->id]);
        $this->assertDatabaseHas('stok_opnames', ['id' => $otherUnitDraft->id]);
        $this->assertDatabaseHas('stok_opnames', ['id' => $submitted->id]);
    }

    public function test_review_detail_and_excel_export_are_unit_scoped_and_paginated(): void
    {
        $assignedUnit = $this->createUnitBisnis('TEST-REV-1', 'Gudang Review Satu');
        $otherUnit = $this->createUnitBisnis('TEST-REV-2', 'Gudang Review Dua');
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori Review']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-REV-001',
            'nama' => 'Tepung Review',
            'harga_satuan' => 5000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read'],
            roleName: 'Admin Gudang Umum Review',
            unitBisnis: $assignedUnit,
        );

        $opname = StokOpname::query()->create([
            'nomor_opname' => 'SO-REV-202612',
            'unit_bisnis_id' => $assignedUnit->id,
            'tanggal_opname' => '2026-12-20',
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'diajukan',
            'dicatat_oleh' => $user->id,
        ]);
        DetailStokOpname::query()->create([
            'stok_opname_id' => $opname->id,
            'barang_id' => $barang->id,
            'qty_sistem' => 10,
            'qty_fisik' => 8,
            'selisih_qty' => -2,
            'hpp_referensi' => 5000,
            'alasan_selisih' => 'Rusak',
            'status_tindak_lanjut' => 'belum',
        ]);
        $otherOpname = StokOpname::query()->create([
            'nomor_opname' => 'SO-REV-OTHER',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_opname' => '2026-12-20',
            'periode' => '2026-12-01',
            'jenis_opname' => 'periodik',
            'status' => 'diajukan',
            'dicatat_oleh' => $user->id,
        ]);

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.stok-opname.review-detail', $otherOpname))
            ->assertNotFound();

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.stok-opname.review-detail', [
                'opname' => $opname,
                'q' => 'Tepung',
                'scope' => 'selisih',
            ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('rows.0.no', 1)
            ->assertJsonPath('rows.0.kode', 'OPNAME-REV-001');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.export-excel', $otherOpname))
            ->assertNotFound();

        $response = $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.export-excel', $opname));
        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type'),
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.review-show', $otherOpname))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.stok-opname.review-show', [
                'opname' => $opname,
                'q' => 'Tepung',
                'scope' => 'selisih',
            ]))
            ->assertOk()
            ->assertSee('Tepung Review')
            ->assertSee('OPNAME-REV-001');
    }

    public function test_cannot_create_new_opname_draft_for_past_period(): void
    {
        $unit = $this->createUnitBisnis('TEST-PAST-1', 'Gudang Past');
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori Past']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OPNAME-PAST-001',
            'nama' => 'Barang Past',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create'],
            roleName: 'Admin Gudang Umum Past',
            unitBisnis: $unit,
        );
        $this->travelTo('2026-12-16 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 1000,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.stok-opname.draft'), [
                'periode' => '2026-11',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_fisik' => 10,
                ]],
            ])
            ->assertSessionHasErrors('periode');

        $this->assertDatabaseMissing('stok_opnames', [
            'unit_bisnis_id' => $unit->id,
            'periode' => '2026-11-01',
        ]);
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
