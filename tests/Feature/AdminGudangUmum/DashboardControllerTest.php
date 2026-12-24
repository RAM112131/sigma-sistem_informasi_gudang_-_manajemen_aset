<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\KategoriBarang;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DashboardControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_dashboard_stock_summary_and_cache_are_scoped_to_the_assigned_unit(): void
    {
        $firstUnit = $this->createUnitBisnis('TEST-GU-DASH-1', 'Gudang Umum Dashboard Satu');
        $secondUnit = $this->createUnitBisnis('TEST-GU-DASH-2', 'Gudang Umum Dashboard Dua');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan Dashboard']);
        $unit = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $firstBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unit->getKey(),
            'kode' => 'DASH-SCOPE-001',
            'nama' => 'Barang Dashboard Satu',
            'is_aktif' => true,
        ]);
        $secondBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unit->getKey(),
            'kode' => 'DASH-SCOPE-002',
            'nama' => 'Barang Dashboard Dua',
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $firstUnit->id,
            'barang_id' => $firstBarang->getKey(),
            'qty' => 2,
            'nilai_persediaan' => 20,
            'hpp_terakhir' => 10,
            'minimum_stok' => 5,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $secondUnit->id,
            'barang_id' => $secondBarang->getKey(),
            'qty' => 20,
            'nilai_persediaan' => 200,
            'hpp_terakhir' => 10,
            'minimum_stok' => 5,
            'is_aktif' => true,
        ]);
        $firstUser = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $firstUnit,
        );
        $secondUser = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $secondUnit,
        );

        $this->actingAs($firstUser)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertSee($firstUnit->nama)
            ->assertViewHas('stats', static fn (array $stats): bool => $stats['active_sku_count'] === 1
                && $stats['low_stock_count'] === 1
                && $stats['estimated_inventory_value'] === 20.0);

        $this->actingAs($secondUser)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertSee($secondUnit->nama)
            ->assertViewHas('stats', static fn (array $stats): bool => $stats['active_sku_count'] === 1
                && $stats['low_stock_count'] === 0
                && $stats['estimated_inventory_value'] === 200.0);
    }

    public function test_dashboard_transaction_counts_and_pending_receipts_are_unit_scoped(): void
    {
        $firstUnit = $this->createUnitBisnis('TEST-GU-DASH-TRX-1', 'Gudang Umum Transaksi Satu');
        $secondUnit = $this->createUnitBisnis('TEST-GU-DASH-TRX-2', 'Gudang Umum Transaksi Dua');
        $store = $this->createUnitBisnis('TEST-STORE-DASH-TRX', 'Tamanhati Store Transaksi', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan Transaksi']);
        $unit = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unit->getKey(),
            'kode' => 'DASH-TRX-001',
            'nama' => 'Barang Transaksi Dashboard',
            'is_aktif' => true,
        ]);
        $today = today()->toDateString();

        foreach ([[$firstUnit, 1], [$secondUnit, 2]] as [$businessUnit, $issueCount]) {
            for ($index = 1; $index <= $issueCount; $index++) {
                $issue = Pengeluaran::query()->create([
                    'nomor_pengeluaran' => 'GU-OUT-'.$businessUnit->id.'-'.$index,
                    'unit_bisnis_id' => $businessUnit->id,
                    'tanggal_pengeluaran' => $today,
                    'status' => 'posted',
                    'posted_at' => now()->startOfDay()->addHours(10 + $index),
                ]);
                DetailPengeluaran::query()->create([
                    'pengeluaran_id' => $issue->getKey(),
                    'barang_id' => $barang->getKey(),
                    'qty' => 1,
                ]);
            }

            $storeIssue = Pengeluaran::query()->create([
                'nomor_pengeluaran' => 'STORE-OUT-'.$businessUnit->id,
                'unit_bisnis_id' => $store->id,
                'jenis_penerima' => 'unit_bisnis',
                'unit_tujuan_id' => $businessUnit->id,
                'tanggal_pengeluaran' => $today,
                'status' => 'posted',
                'posted_at' => now()->startOfDay()->addHours(8),
            ]);
            $storeIssueDetail = DetailPengeluaran::query()->create([
                'pengeluaran_id' => $storeIssue->getKey(),
                'barang_id' => $barang->getKey(),
                'qty' => 8,
            ]);

            if ($businessUnit->is($firstUnit)) {
                $receipt = Penerimaan::query()->create([
                    'nomor_penerimaan' => 'GU-RCV-'.$businessUnit->id,
                    'unit_bisnis_id' => $businessUnit->id,
                    'pengeluaran_store_id' => $storeIssue->getKey(),
                    'sumber_penerimaan' => 'store',
                    'tanggal_penerimaan' => $today,
                    'status' => 'posted',
                    'posted_at' => now()->startOfDay()->addHours(12),
                ]);
                DetailPenerimaan::query()->create([
                    'penerimaan_id' => $receipt->getKey(),
                    'detail_pengeluaran_id' => $storeIssueDetail->getKey(),
                    'barang_id' => $barang->getKey(),
                    'qty_real' => 8,
                ]);
            } else {
                $receipt = Penerimaan::query()->create([
                    'nomor_penerimaan' => 'GU-SUPPLIER-RCV-'.$businessUnit->id,
                    'unit_bisnis_id' => $businessUnit->id,
                    'sumber_penerimaan' => 'supplier',
                    'tanggal_penerimaan' => $today,
                    'status' => 'posted',
                    'posted_at' => now()->startOfDay()->addHours(12),
                ]);
                DetailPenerimaan::query()->create([
                    'penerimaan_id' => $receipt->getKey(),
                    'barang_id' => $barang->getKey(),
                    'qty_real' => 4,
                    'cost' => 15,
                ]);
            }
        }

        $firstUser = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $firstUnit,
        );
        $secondUser = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $secondUnit,
        );

        $firstResponse = $this->actingAs($firstUser)
            ->get(route('unit-bisnis.admin-gu.dashboard', ['unit_bisnis_id' => $secondUnit->id]))
            ->assertOk()
            ->assertViewHas('stats', static fn (array $stats): bool => $stats['pending_receipt_count'] === 0
                && $stats['incoming_today_count'] === 1
                && $stats['outgoing_today_count'] === 1);
        $this->assertSame(1, $firstResponse->viewData('chartData')['movements']['outgoing_total']);
        $this->assertSame(1, $firstResponse->viewData('chartData')['movements']['incoming_total']);

        $secondResponse = $this->actingAs($secondUser)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', static fn (array $stats): bool => $stats['pending_receipt_count'] === 1
                && $stats['incoming_today_count'] === 1
                && $stats['outgoing_today_count'] === 2);
        $this->assertSame(2, $secondResponse->viewData('chartData')['movements']['outgoing_total']);
        $this->assertSame(1, $secondResponse->viewData('chartData')['movements']['incoming_total']);
    }

    public function test_dashboard_shows_draft_and_posted_activity_only_with_worksheet_permission(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-DASH-ACTIVITY', 'Gudang Umum Aktivitas Dashboard');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan Aktivitas Dashboard']);
        $measure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pieces']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $measure->getKey(),
            'kode' => 'DASH-ACTIVITY-001',
            'nama' => 'Barang Aktivitas Dashboard',
            'is_aktif' => true,
        ]);
        $draftReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-DRAFT-DASH',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'draft',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $draftReceipt->getKey(),
            'barang_id' => $barang->getKey(),
            'qty_real' => 2,
            'cost' => 10,
        ]);
        $postedReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-POSTED-DASH',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'posted',
            'posted_at' => now()->startOfDay()->addHours(9),
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $postedReceipt->getKey(),
            'barang_id' => $barang->getKey(),
            'qty_real' => 2,
            'cost' => 10,
        ]);
        $postedIssue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-POSTED-DASH',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'status' => 'posted',
            'posted_at' => now()->startOfDay()->addHours(14),
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $postedIssue->getKey(),
            'barang_id' => $barang->getKey(),
            'qty' => 1,
            'hpp_unit_saat_transaksi' => 10,
        ]);
        $dashboardOnlyUser = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Dashboard Only Tester',
            unitBisnis: $unit,
        );
        $worksheetUser = $this->createUserWithPermissions(
            ['admin_gu.dashboard', 'admin_gu.lembar_kerja.read'],
            roleName: 'Dashboard Worksheet Tester',
            unitBisnis: $unit,
        );

        $dashboardOnlyResponse = $this->actingAs($dashboardOnlyUser)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertDontSee('RCV-DRAFT-DASH')
            ->assertDontSee('RCV-POSTED-DASH')
            ->assertDontSee('OUT-POSTED-DASH');
        $this->assertSame(0, $dashboardOnlyResponse->viewData('stats')['draft_receipt_count']);

        $response = $this->actingAs($worksheetUser)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertSee('RCV-DRAFT-DASH')
            ->assertSee('RCV-POSTED-DASH')
            ->assertSee('OUT-POSTED-DASH')
            ->assertSee('Penerimaan & Pengeluaran Hari Ini');

        $this->assertCount(1, $response->viewData('draftReceipts'));
        $this->assertSame(1, $response->viewData('stats')['draft_receipt_count']);
        $this->assertSame(
            ['Pengeluaran', 'Penerimaan'],
            array_column($response->viewData('activity'), 'type'),
        );
    }
}
