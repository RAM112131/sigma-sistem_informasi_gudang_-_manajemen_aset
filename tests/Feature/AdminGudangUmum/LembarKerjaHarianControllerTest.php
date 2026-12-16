<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\KwhRecord;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class LembarKerjaHarianControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_saves_receipt_as_draft_without_posting_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('LEMBAR-RCV-001');
        $supplier = Supplier::query()->create([
            'kode' => 'SUP-LEMBAR-001',
            'nama' => 'Supplier Pengujian',
            'is_aktif' => true,
        ]);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->id,
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_real' => 4,
                    'cost' => 125.5,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-16']));

        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('draft', $receipt->status);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_post_request_adds_a_draft_receipt_once_for_its_assigned_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('TEST-GU-OTHER', 'Gudang Umum Lain');
        $barang = $this->createBarang('LEMBAR-RCV-POST-001');
        $supplier = Supplier::query()->create([
            'kode' => 'SUP-LEMBAR-POST',
            'nama' => 'Supplier Pengujian',
            'is_aktif' => true,
        ]);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.store'), [
                'tanggal_penerimaan' => '2026-12-16',
                'sumber_penerimaan' => 'supplier',
                'supplier_id' => $supplier->id,
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty_real' => 4,
                    'cost' => 125.5,
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-16']));
        $receipt = Penerimaan::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();

        $otherUser = $this->adminGudangUser($otherUnit, ['admin_gu.lembar_kerja.create']);
        $this->actingAs($otherUser)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.post', $receipt))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.post', $receipt))
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan']));

        $this->assertSame('posted', $receipt->fresh()->status);
        $this->assertSame('4.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(1, MutasiStok::query()
            ->where('referensi_type', Penerimaan::class)
            ->where('referensi_id', $receipt->id)
            ->count());

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.post', $receipt))
            ->assertForbidden();

        $this->assertSame('4.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
    }

    public function test_create_request_saves_an_issue_as_draft_without_changing_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('LEMBAR-ISS-001');
        $divisi = $this->createDivisi($unit);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');

        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'divisi_peminta_id' => $divisi->id,
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-16']));

        $issue = Pengeluaran::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('draft', $issue->status);
        $this->assertSame('10.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));

    }

    public function test_reconcile_request_posts_an_issue_and_reduces_unit_stock(): void
    {
        $unit = $this->createUnitBisnis();
        $barang = $this->createBarang('LEMBAR-ISS-RECONCILE-001');
        $divisi = $this->createDivisi($unit);
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $this->travelTo('2026-12-16 10:00:00');
        app(StockLedgerService::class)->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: 10,
            hargaAwal: 100,
            tanggalAcuan: '2026-12-01',
            userId: $user->id,
        );

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran.store'), [
                'tanggal_pengeluaran' => '2026-12-16',
                'status' => 'draft',
                'items' => [[
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'divisi_peminta_id' => $divisi->id,
                    'kategori_penggunaan' => 'operasional',
                ]],
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-16']));
        $issue = Pengeluaran::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran.reconcile', $issue), [])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'pengeluaran']));

        $this->assertSame('posted', $issue->fresh()->status);
        $this->assertSame('8.0000', Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->value('qty'));
        $this->assertSame(2, MutasiStok::query()
            ->where('barang_id', $barang->id)
            ->where('unit_bisnis_id', $unit->id)
            ->count());
    }

    public function test_create_request_saves_a_first_kwh_meter_reading(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.kwh.store'), [
                'tanggal_catat' => '2026-12-15',
                'meter_lwbp' => 100,
                'meter_wbp' => 200,
                'ct_factor' => 2,
                'tarif_lwbp' => 0.5,
                'tarif_wbp' => 1,
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-15']));

        $this->assertDatabaseHas('kwh_records', [
            'unit_bisnis_id' => $unit->id,
            'meter_lwbp' => 100,
            'meter_wbp' => 200,
        ]);
        $this->assertSame(1, KwhRecord::query()->where('unit_bisnis_id', $unit->id)->count());
    }

    public function test_create_request_calculates_meter_delta_and_cost_from_the_previous_record(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.kwh.store'), [
                'tanggal_catat' => '2026-12-15',
                'meter_lwbp' => 100,
                'meter_wbp' => 200,
                'ct_factor' => 2,
                'tarif_lwbp' => 0.5,
                'tarif_wbp' => 1,
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-15']));

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.kwh.store'), [
                'tanggal_catat' => '2026-12-16',
                'meter_lwbp' => 130,
                'meter_wbp' => 220,
                'ct_factor' => 2,
                'tarif_lwbp' => 0.5,
                'tarif_wbp' => 1,
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-16']));

        $record = KwhRecord::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereDate('tanggal_catat', '2026-12-16')
            ->firstOrFail();
        $this->assertSame('60.0000', $record->selisih_lwbp);
        $this->assertSame('40.0000', $record->selisih_wbp);
        $this->assertSame('70.0000', $record->total_biaya);
    }

    public function test_repeated_kwh_date_updates_the_existing_meter_reading(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->adminGudangUser($unit, ['admin_gu.lembar_kerja.create']);
        $payload = [
            'tanggal_catat' => '2026-12-15',
            'meter_lwbp' => 100,
            'meter_wbp' => 200,
            'ct_factor' => 2,
            'tarif_lwbp' => 0.5,
            'tarif_wbp' => 1,
        ];

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.kwh.store'), $payload)
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-15']));
        $record = KwhRecord::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.lembar-kerja.kwh.store'), [
                ...$payload,
                'meter_lwbp' => 115,
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => '2026-12-15']));

        $this->assertSame(1, KwhRecord::query()->where('unit_bisnis_id', $unit->id)->count());
        $this->assertSame($record->id, KwhRecord::query()->where('unit_bisnis_id', $unit->id)->value('id'));
        $this->assertSame('115.0000', $record->fresh()->meter_lwbp);
    }

    private function adminGudangUser(UnitBisnis $unit, array $permissions): User
    {
        return $this->createUserWithPermissions(
            $permissions,
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
    }

    private function createBarang(string $kode): Barang
    {
        $kategori = KategoriBarang::query()->create(['nama' => 'Kategori '.$kode]);
        $satuan = Satuan::query()->create(['kode' => 'pcs', 'nama' => 'Pcs']);

        return Barang::query()->create([
            'scope' => 'unit_bisnis',
            'kategori_id' => $kategori->id,
            'satuan_id' => $satuan->id,
            'kode' => $kode,
            'nama' => 'Barang '.$kode,
            'is_aktif' => true,
        ]);
    }

    private function createDivisi(UnitBisnis $unit): DivisiPeminta
    {
        return DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'kode' => 'DIV-LEMBAR',
            'nama' => 'Bagian Operasional',
            'dapat_mengajukan' => true,
            'dapat_menerima' => true,
            'is_aktif' => true,
        ]);
    }
}
