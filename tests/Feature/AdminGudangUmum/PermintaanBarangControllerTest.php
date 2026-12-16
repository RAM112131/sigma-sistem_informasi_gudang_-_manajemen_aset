<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPermintaan;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\PermintaanBarang;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class PermintaanBarangControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_saves_details_to_the_users_assigned_unit_and_division(): void
    {
        $otherUnit = $this->createUnitBisnis('TEST-GU-1', 'Gudang Umum Satu');
        $assignedUnit = $this->createUnitBisnis('TEST-GU-2', 'Gudang Umum Dua');
        $kategori = KategoriBarang::query()->create(['nama' => 'Perlengkapan']);
        $satuan = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);
        $barang = Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $kategori->id,
            'satuan_id' => $satuan->id,
            'kode' => 'REQ-GU-001',
            'nama' => 'Baut',
            'is_aktif' => true,
        ]);
        $divisi = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $assignedUnit->id,
            'kode' => 'DIV-REQ-001',
            'nama' => 'Pemeliharaan',
            'dapat_mengajukan' => true,
            'dapat_menerima' => true,
            'is_aktif' => true,
        ]);
        PermintaanBarang::query()->create([
            'nomor_permintaan' => 'REQ-OTHER-001',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_permintaan' => now(),
            'jenis_permintaan' => 'kebutuhan_internal',
            'status' => 'diajukan',
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.permintaan_barang.read', 'admin_gu.permintaan_barang.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.permintaan.store'), [
                'nomor_pr' => 'REQ-TMS-001',
                'divisi_peminta_id' => $divisi->id,
                'catatan' => 'Kebutuhan rutin',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_diminta' => 5,
                    'catatan' => 'Untuk pemeliharaan',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.permintaan.index', ['tab' => 'riwayat_permintaan']));

        $request = PermintaanBarang::query()->where('nomor_permintaan', 'REQ-TMS-001')->firstOrFail();
        $this->assertSame($assignedUnit->id, $request->unit_bisnis_id);
        $this->assertSame($divisi->id, $request->divisi_peminta_id);
        $this->assertSame('diajukan', $request->status);
        $this->assertSame($user->id, $request->dibuat_oleh);
        $this->assertDatabaseHas('detail_permintaans', [
            'permintaan_id' => $request->id,
            'barang_id' => $barang->id,
            'qty_diminta' => 5,
            'catatan' => 'Untuk pemeliharaan',
        ]);
        $this->assertSame(1, DetailPermintaan::query()->where('permintaan_id', $request->id)->count());

    }

    public function test_read_request_lists_only_requests_for_the_assigned_unit(): void
    {
        $otherUnit = $this->createUnitBisnis('TEST-REQ-OTHER', 'Gudang Umum Lain');
        $assignedUnit = $this->createUnitBisnis('TEST-REQ-ASSIGNED', 'Gudang Umum Saya');
        $visibleRequest = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'REQ-READ-VISIBLE',
            'unit_bisnis_id' => $assignedUnit->id,
            'tanggal_permintaan' => now(),
            'jenis_permintaan' => 'kebutuhan_internal',
            'status' => 'diajukan',
        ]);
        PermintaanBarang::query()->create([
            'nomor_permintaan' => 'REQ-READ-HIDDEN',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_permintaan' => now(),
            'jenis_permintaan' => 'kebutuhan_internal',
            'status' => 'diajukan',
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.permintaan_barang.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $assignedUnit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.permintaan.index'))
            ->assertOk()
            ->assertViewHas('permintaans', fn ($requests): bool => $requests->getCollection()->modelKeys() === [$visibleRequest->id]);
    }

    public function test_user_without_request_permission_cannot_submit_a_request(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('unit-bisnis.admin-gu.permintaan.store'), [])
            ->assertForbidden();

        $this->assertDatabaseCount('permintaan_barangs', 0);
    }
}
