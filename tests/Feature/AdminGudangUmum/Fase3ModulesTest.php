<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\RekomendasiPengadaan;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class Fase3ModulesTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_guest_is_redirected_from_rekomendasi_page(): void
    {
        $this->get(route('unit-bisnis.admin-gu.rekomendasi.index'))->assertRedirectToRoute('login');
    }

    public function test_rekomendasi_pengadaan_generates_finalizes_and_isolates_units_without_changing_stock(): void
    {
        $unitA = $this->createUnitBisnis('GU-A', 'Gudang Umum A');
        $unitB = $this->createUnitBisnis('GU-B', 'Gudang Umum B');
        $userA = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unitA,
        );
        $userB = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.lembar_kerja.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unitB,
        );

        $kategori = KategoriBarang::query()->create(['nama' => 'Kemasan']);
        $satuan = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $kategori->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'KMS-001',
            'nama' => 'Karton Box',
            'is_aktif' => true,
        ]);

        Stok::query()->create([
            'unit_bisnis_id' => $unitA->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'nilai_persediaan' => 20000,
            'hpp_terakhir' => 10000,
            'minimum_stok' => 10,
            'is_aktif' => true,
        ]);

        $this->actingAs($userA)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.store'), [
                'tanggal_laporan' => '2026-12-28',
                'periode_awal' => '2026-12-01',
                'periode_akhir' => '2026-12-28',
            ])
            ->assertRedirect();

        $rekomendasi = RekomendasiPengadaan::query()->where('unit_bisnis_id', $unitA->id)->firstOrFail();
        $this->assertSame('draft', $rekomendasi->status);
        $this->assertDatabaseHas('detail_rekomendasi_pengadaans', [
            'rekomendasi_id' => $rekomendasi->id,
            'barang_id' => $barang->id,
            'qty_rekomendasi' => 8,
            'estimasi_hpp' => 10000,
        ]);

        // Cross-unit user cannot view unit A's recommendation
        $this->actingAs($userB)
            ->get(route('unit-bisnis.admin-gu.rekomendasi.show', $rekomendasi))
            ->assertNotFound();

        // Update external refs metadata and finalize
        $this->actingAs($userA)
            ->patch(route('unit-bisnis.admin-gu.rekomendasi.refs', $rekomendasi), [
                'nomor_pr_eksternal' => 'PR-EXT-01',
                'nomor_po_eksternal' => 'PO-EXT-01',
            ])
            ->assertRedirect();

        $this->actingAs($userA)
            ->post(route('unit-bisnis.admin-gu.rekomendasi.finalize', $rekomendasi))
            ->assertRedirect();

        $this->assertSame('final', $rekomendasi->fresh()->status);
        $this->assertSame('PR-EXT-01', $rekomendasi->fresh()->nomor_pr_eksternal);
        // Stock must remain unchanged
        $this->assertSame('2.0000', Stok::query()
            ->where('unit_bisnis_id', $unitA->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));

        // Editing finalized recommendation must fail validation
        $this->actingAs($userA)
            ->put(route('unit-bisnis.admin-gu.rekomendasi.update', $rekomendasi), [
                'catatan' => 'Coba ubah final',
            ])
            ->assertSessionHasErrors('status');
    }
}
