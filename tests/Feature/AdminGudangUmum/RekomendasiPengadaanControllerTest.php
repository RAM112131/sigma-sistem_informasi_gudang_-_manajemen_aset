<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DetailRekomendasiPengadaan;
use App\Models\KategoriBarang;
use App\Models\Pengeluaran;
use App\Models\RekomendasiPengadaan;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class RekomendasiPengadaanControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_endpoints_require_authentication_and_authorization(): void
    {
        $this->get(route('unit-bisnis.admin-gu.rekomendasi.index'))->assertRedirectToRoute('login');

        $unit = $this->createUnitBisnis('GU-REK-AUTH', 'Gudang Umum Rekomendasi');
        $readOnly = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'GU Read Only',
            unitBisnis: $unit,
        );

        $rek = RekomendasiPengadaan::query()->create([
            'nomor_rekomendasi' => 'REK-20261229-0001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_laporan' => '2026-12-29',
            'periode_awal' => '2026-11-30',
            'periode_akhir' => '2026-12-29',
            'status' => 'draft',
            'dibuat_oleh' => $readOnly->id,
        ]);

        $this->actingAs($readOnly)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index'))
            ->assertOk();

        $this->actingAs($readOnly)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tanggal_laporan' => '2026-12-29',
            ])
            ->assertForbidden();

        $this->actingAs($readOnly)
            ->delete(route('unit-bisnis.admin-gu.rekomendasi.destroy', $rek))
            ->assertForbidden();

        $this->actingAs($readOnly)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.export-excel', $rek))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($readOnly)
            ->getJson(route('unit-bisnis.admin-gu.rekomendasi.export-excel', $rek))
            ->assertForbidden();
    }

    public function test_generate_draft_normalizes_usage_uses_sequential_number_and_keeps_stock_unchanged(): void
    {
        $unit = $this->createUnitBisnis('GU-REK-GEN', 'Gudang Umum Generate');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Bahan Baku']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'BRG-NORM-01',
            'nama' => 'Tepung Terigu',
            'is_aktif' => true,
        ]);

        $stok = Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => null,
            'qty' => 2,
            'minimum_stok' => 10,
            'maksimum_stok' => null,
            'nilai_persediaan' => 20000,
            'hpp_terakhir' => 10000,
            'is_aktif' => true,
        ]);

        $pengeluaran = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-REK-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => '2026-12-25',
            'jenis_penerima' => 'divisi',
            'status' => 'posted',
            'dicatat_oleh' => $user->id,
        ]);

        // 10-day window (2026-12-20 s/d 2026-12-29) usage = 10 => 1/day => 30-day normalized = 30.
        // Target = max(min=10, normalized=30) = 30. Qty = 2 => suggested = 28.
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $pengeluaran->id,
            'barang_id' => $barang->id,
            'qty' => 10,
            'hpp_satuan' => 10000,
            'nilai_pengeluaran' => 100000,
        ]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tanggal_laporan' => '2026-12-29',
                'periode_awal' => '2026-12-20',
                'periode_akhir' => '2026-12-29',
                'catatan' => 'Uji normalisasi 30 hari',
            ])
            ->assertRedirect();

        $first = RekomendasiPengadaan::query()->firstOrFail();
        $this->assertSame('REK-20261229-0001', $first->nomor_rekomendasi);
        $this->assertSame('draft', $first->status);

        $detail = DetailRekomendasiPengadaan::query()->where('rekomendasi_id', $first->id)->firstOrFail();
        $this->assertEqualsWithDelta(28.0, (float) $detail->qty_rekomendasi, 0.0001);
        $this->assertStringContainsString('normalisasi 30 hari dari 10 hari', (string) $detail->alasan);

        // Generate a second draft on the same date => sequence increments cleanly to 0002.
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tanggal_laporan' => '2026-12-29',
            ])
            ->assertRedirect();

        $second = RekomendasiPengadaan::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('REK-20261229-0002', $second->nomor_rekomendasi);

        // Stock must remain completely untouched.
        $this->assertEqualsWithDelta(2.0, (float) $stok->fresh()->qty, 0.0001);
    }

    public function test_validation_rejects_invalid_date_range_and_negative_qty(): void
    {
        $unit = $this->createUnitBisnis('GU-REK-VAL', 'Gudang Umum Validasi');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tanggal_laporan' => '2026-12-29',
                'periode_awal' => '2026-12-30',
                'periode_akhir' => '2026-12-20',
            ])
            ->assertSessionHasErrors('periode_akhir');

        $kategori = KategoriBarang::query()->create(['nama' => 'Umum']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'VAL-001',
            'nama' => 'Barang Validasi',
            'is_aktif' => true,
        ]);

        $rek = RekomendasiPengadaan::query()->create([
            'nomor_rekomendasi' => 'REK-20261229-0001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_laporan' => '2026-12-29',
            'status' => 'draft',
            'dibuat_oleh' => $user->id,
        ]);
        $detail = DetailRekomendasiPengadaan::query()->create([
            'rekomendasi_id' => $rek->id,
            'barang_id' => $barang->id,
            'qty_stok_saat_laporan' => 0,
            'qty_rekomendasi' => 5,
        ]);

        $this->actingAs($user)
            ->put(route('unit-bisnis.admin-gu.rekomendasi.update', $rek), [
                'items' => [
                    $detail->id => ['qty_rekomendasi' => -1],
                ],
            ])
            ->assertSessionHasErrors("items.{$detail->id}.qty_rekomendasi");
    }

    public function test_draft_can_be_deleted_but_finalized_cannot_be_edited_or_deleted(): void
    {
        $unit = $this->createUnitBisnis('GU-REK-LIFE', 'Gudang Umum Lifecycle');
        $otherUnit = $this->createUnitBisnis('GU-REK-OTHER', 'Gudang Umum Lain');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Umum']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'LC-001',
            'nama' => 'Barang Lifecycle',
            'is_aktif' => true,
        ]);

        $draftToDelete = RekomendasiPengadaan::query()->create([
            'nomor_rekomendasi' => 'REK-20261229-0001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_laporan' => '2026-12-29',
            'status' => 'draft',
            'dibuat_oleh' => $user->id,
        ]);

        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.rekomendasi.destroy', $draftToDelete))
            ->assertRedirect(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat']));

        $this->assertDatabaseMissing('rekomendasi_pengadaans', ['id' => $draftToDelete->id]);

        $rek = RekomendasiPengadaan::query()->create([
            'nomor_rekomendasi' => 'REK-20261229-0002',
            'unit_bisnis_id' => $unit->id,
            'tanggal_laporan' => '2026-12-29',
            'status' => 'draft',
            'dibuat_oleh' => $user->id,
        ]);
        DetailRekomendasiPengadaan::query()->create([
            'rekomendasi_id' => $rek->id,
            'barang_id' => $barang->id,
            'qty_stok_saat_laporan' => 0,
            'qty_rekomendasi' => 10,
        ]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.finalize', $rek))
            ->assertRedirect(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat']));

        $this->assertSame('final', $rek->fresh()->status);

        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.rekomendasi.destroy', $rek))
            ->assertSessionHasErrors('status');

        $this->actingAs($user)
            ->put(route('unit-bisnis.admin-gu.rekomendasi.update', $rek), [
                'catatan' => 'Coba ubah final',
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('rekomendasi_pengadaans', ['id' => $rek->id, 'status' => 'final']);

        // Cross-unit isolation
        $otherRek = RekomendasiPengadaan::query()->create([
            'nomor_rekomendasi' => 'REK-20261229-0099',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_laporan' => '2026-12-29',
            'status' => 'draft',
            'dibuat_oleh' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.show', $otherRek))
            ->assertNotFound();

        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.rekomendasi.destroy', $otherRek))
            ->assertNotFound();
    }

    public function test_one_screen_selection_supports_tujuan_and_direct_finalize(): void
    {
        $unit = $this->createUnitBisnis('GU-REK-1S', 'Gudang Umum One Screen');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Operasional']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);

        $barangA = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OS-001',
            'nama' => 'Sarung Tangan',
            'is_aktif' => true,
        ]);
        $barangB = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'OS-002',
            'nama' => 'Masker Debu',
            'is_aktif' => true,
        ]);

        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barangA->id,
            'lokasi_id' => null,
            'qty' => 0,
            'minimum_stok' => 5,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 5000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barangB->id,
            'lokasi_id' => null,
            'qty' => 1,
            'minimum_stok' => 10,
            'nilai_persediaan' => 2000,
            'hpp_terakhir' => 2000,
            'is_aktif' => true,
        ]);

        // Submitting items array with nothing selected must fail validation.
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tujuan' => 'store',
                'submit_action' => 'final',
                'items' => [
                    $barangA->id => ['selected' => '0', 'qty_rekomendasi' => 5],
                    $barangB->id => ['selected' => '0', 'qty_rekomendasi' => 9],
                ],
            ])
            ->assertSessionHasErrors('items');

        // Select only barangA with comma decimal qty and omit qty for unchecked barangB (matching browser disabled input behavior).
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tujuan' => 'store',
                'submit_action' => 'final',
                'catatan' => 'Kirim segera dari Store',
                'items' => [
                    $barangA->id => ['selected' => '1', 'qty_rekomendasi' => '12,5', 'catatan' => 'Urgent'],
                    $barangB->id => ['selected' => '0'],
                ],
            ])
            ->assertRedirect();

        $created = RekomendasiPengadaan::query()->with('details')->firstOrFail();
        $this->assertSame(RekomendasiPengadaan::TUJUAN_STORE, $created->tujuan);
        $this->assertSame('final', $created->status);
        $this->assertNotNull($created->finalized_at);
        $this->assertCount(1, $created->details);
        $this->assertSame($barangA->id, (int) $created->details->first()->barang_id);
        $this->assertEqualsWithDelta(12.5, (float) $created->details->first()->qty_rekomendasi, 0.0001);
        $this->assertSame('Urgent', $created->details->first()->catatan);

        $response = $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index', ['barang_id' => $barangB->id]))
            ->assertOk()
            ->assertSee('Masker Debu')
            ->assertSee('Store');

        // Sarung Tangan is already finalized, so it must NOT be offered as a checkbox candidate in Pengajuan Barang tab.
        $response->assertDontSee('aria-label="Pilih Sarung Tangan"', false);
        $response->assertSee('aria-label="Pilih Masker Debu"', false);
    }

    public function test_requested_items_are_hidden_from_active_tab_until_draft_is_deleted(): void
    {
        $unit = $this->createUnitBisnis('GU-REK-HIDE', 'Gudang Umum Hide');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Umum']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HD-001',
            'nama' => 'Sabun Cuci Unik',
            'is_aktif' => true,
        ]);

        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => null,
            'qty' => 0,
            'minimum_stok' => 5,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 3000,
            'is_aktif' => true,
        ]);

        // Before submitting, item appears in Pengajuan Barang tab.
        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index'))
            ->assertOk()
            ->assertSee('Sabun Cuci Unik');

        // Save as draft => item disappears from active list, empty state explains why.
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tujuan' => 'Purchasing HO',
                'submit_action' => 'draft',
                'items' => [
                    $barang->id => ['selected' => '1', 'qty_rekomendasi' => 5],
                ],
            ])
            ->assertRedirect();

        $draft = RekomendasiPengadaan::query()->firstOrFail();

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index'))
            ->assertOk()
            ->assertDontSee('aria-label="Pilih Sabun Cuci Unik"', false)
            ->assertSee('Semua barang kritis sudah dicatat');

        // Delete draft => item automatically returns to active list.
        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.rekomendasi.destroy', $draft))
            ->assertRedirect(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat']));

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index'))
            ->assertOk()
            ->assertSee('aria-label="Pilih Sabun Cuci Unik"', false);
    }

    public function test_finalized_request_can_be_cancelled_and_releases_items_back_to_active_tab(): void
    {
        $unit = $this->createUnitBisnis('GU-REK-BATAL', 'Gudang Umum Batal');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Umum']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'BTL-001',
            'nama' => 'Minyak Goreng Spesial',
            'is_aktif' => true,
        ]);

        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => null,
            'qty' => 0,
            'minimum_stok' => 5,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 15000,
            'is_aktif' => true,
        ]);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tujuan' => 'Supplier Luar',
                'submit_action' => 'final',
                'items' => [
                    $barang->id => ['selected' => '1', 'qty_rekomendasi' => 10],
                ],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat']));

        $final = RekomendasiPengadaan::query()->firstOrFail();
        $this->assertSame('final', $final->status);

        // Cancel finalized request => status becomes 'batal' and note records reason.
        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.cancel', $final), [
                'alasan' => 'Salah qty, ajukan ulang',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat']));

        $final->refresh();
        $this->assertSame('batal', $final->status);
        $this->assertStringContainsString('Salah qty, ajukan ulang', (string) $final->catatan);

        // Filter by status=batal shows the archived document.
        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat', 'status' => 'batal']))
            ->assertOk()
            ->assertSee($final->nomor_rekomendasi)
            ->assertSee('Minyak Goreng Spesial');

        // Item automatically reappears in Pengajuan Barang tab!
        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'ajukan']))
            ->assertOk()
            ->assertSee('Minyak Goreng Spesial');

        // Cancelled document can be deleted.
        $this->actingAs($user)
            ->delete(route('unit-bisnis.admin-gu.rekomendasi.destroy', $final))
            ->assertRedirect(route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat']));

        $this->assertDatabaseMissing('rekomendasi_pengadaans', ['id' => $final->id]);
    }
}
