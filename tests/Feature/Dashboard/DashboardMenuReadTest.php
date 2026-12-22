<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DashboardMenuReadTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_super_admin_dashboard_reads_summary_metrics(): void
    {
        $user = $this->createUserWithPermissions(['admin.dashboard']);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('super-admin.dashboard')
            ->assertViewHas('summary', static function (array $summary): bool {
                return array_key_exists('active_users', $summary)
                    && array_key_exists('active_units', $summary)
                    && array_key_exists('activity_7_days', $summary)
                    && ! array_key_exists('transactions_7_days', $summary);
            })
            ->assertViewHas('charts', static function (array $charts): bool {
                return array_keys($charts) === ['activity', 'actions', 'roles', 'top_users'];
            });
    }

    public function test_store_dashboard_reads_stock_and_activity_summaries(): void
    {
        $unit = $this->createUnitBisnis('TEST-STORE', 'Gudang Store Test', 'store');
        $user = $this->createUserWithPermissions(['store.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertViewIs('store.dashboard')
            ->assertViewHas('jumlahStokKritis', 0)
            ->assertViewHas('totalItemStok', 0)
            ->assertViewHas('totalHargaStok', 0.0)
            ->assertViewHas('totalPenerimaanHariIni', 0)
            ->assertViewHas('totalPengeluaranHariIni', 0)
            ->assertViewHas('pengeluaranTerbaru', static fn ($rows): bool => $rows->isEmpty())
            ->assertViewMissing('jumlahPermintaanBelumDiproses')
            ->assertViewMissing('jumlahPemindahanBerjalan')
            ->assertViewMissing('permintaanBelumDiproses')
            ->assertViewMissing('pemindahanBerjalan');
    }

    public function test_store_dashboard_shows_harga_per_unit_and_total_harga_for_low_stock_items(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis('TEST-STORE', 'Gudang Store Test', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-HPP-001',
            'nama' => 'Sekop',
            'minimum_stok' => 5,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'nilai_persediaan' => 3000,
            'hpp_terakhir' => 1500,
            'minimum_stok' => 5,
            'is_aktif' => true,
        ]);
        MutasiStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal' => today()->toDateString(),
            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
            'arah' => 'masuk',
            'referensi_type' => Stok::class,
            'referensi_id' => $stok->id,
            'qty_perubahan' => 2,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 2,
            'harga_satuan' => 1500,
            'nilai_mutasi' => 3000,
            'saldo_nilai_setelah' => 3000,
            'status' => 'posted',
        ]);
        $user = $this->createUserWithPermissions(['store.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga')
            ->assertViewHas('stokKritis', function ($stokKritis): bool {
                $row = $stokKritis->first();

                return $row !== null
                    && (int) $row->stok_aktual === 2
                    && (float) $row->harga_per_unit === 1500.0
                    && (float) $row->total_harga === 3000.0;
            });
    }

    public function test_store_dashboard_does_not_use_global_master_price_or_another_units_hpp(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis('TEST-STORE', 'Gudang Store Test', 'store');
        $otherUnit = $this->createUnitBisnis('TEST-STORE-OTHER', 'Gudang Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-HPP-NEG-001',
            'nama' => 'Golok',
            'minimum_stok' => 5,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 0,
            'minimum_stok' => 5,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'nilai_persediaan' => 18000,
            'hpp_terakhir' => 9000,
            'minimum_stok' => 5,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertSeeText('Harga per unit')
            ->assertSeeText('Total harga')
            ->assertViewHas('totalItemStok', 1)
            ->assertViewHas('totalHargaStok', 0.0)
            ->assertViewHas('stokKritis', function ($stokKritis) use ($barang): bool {
                $row = $stokKritis->firstWhere('id', $barang->id);

                return $row !== null
                    && (float) $row->harga_per_unit === 0.0
                    && (float) $row->total_harga === 0.0;
            });
    }

    public function test_store_dashboard_uses_unit_minimum_stock_without_master_fallback(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis('TEST-STORE', 'Gudang Store Test', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-MIN-001',
            'nama' => 'Palu',
            'minimum_stok' => 10,
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $stok = Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'nilai_persediaan' => 3000,
            'hpp_terakhir' => 1500,
            'minimum_stok' => null,
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertViewHas('jumlahStokKritis', 0);

        $stok->update(['minimum_stok' => 5]);
        Cache::flush();

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertViewHas('jumlahStokKritis', 1)
            ->assertViewHas('stokKritis', function ($stokKritis) use ($barang): bool {
                $row = $stokKritis->firstWhere('id', $barang->id);

                return $row !== null && (int) $row->minimum_stok === 5;
            });
    }

    public function test_store_dashboard_counts_only_own_unit_today_posted_receipts_and_expenses(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis('TEST-STORE', 'Gudang Store Test', 'store');
        $otherUnit = $this->createUnitBisnis('TEST-STORE-OTHER', 'Gudang Store Lain', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-ACT-001',
            'nama' => 'Tang',
            'minimum_stok' => 0,
            'harga_satuan' => 0,
            'is_aktif' => true,
        ]);

        Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-TEST-001',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'posted',
        ]);
        Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-TEST-002',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->subDay()->toDateString(),
            'status' => 'posted',
        ]);
        Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-TEST-003',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'draft',
        ]);
        Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-TEST-OTHER',
            'unit_bisnis_id' => $otherUnit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'posted',
        ]);

        $pengeluaran = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-001',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'sumber_pencatatan' => 'internal_store',
            'status' => 'posted',
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $pengeluaran->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'satuan_id' => $unitOfMeasure->getKey(),
            'hpp_unit_saat_transaksi' => 1500,
            'nilai_pengeluaran' => 3000,
        ]);
        Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-002',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => today()->subDay()->toDateString(),
            'sumber_pencatatan' => 'internal_store',
            'status' => 'posted',
        ]);
        Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-003',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'sumber_pencatatan' => 'internal_store',
            'status' => 'draft',
        ]);
        Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-TEST-OTHER',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'sumber_pencatatan' => 'internal_store',
            'status' => 'posted',
        ]);

        $user = $this->createUserWithPermissions(['store.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertSeeText('Pengeluaran Store Terbaru')
            ->assertSeeText('Total harga')
            ->assertDontSeeText('PO GU SIAP TRANSFER')
            ->assertDontSeeText('PEMINDAHAN DALAM TRANSIT')
            ->assertDontSeeText('Permintaan Barang Unit')
            ->assertViewHas('totalPenerimaanHariIni', 1)
            ->assertViewHas('totalPengeluaranHariIni', 1)
            ->assertViewHas('pengeluaranTerbaru', static function ($rows) use ($pengeluaran): bool {
                $row = $rows->first();

                return $rows->count() === 2
                    && $row !== null
                    && (int) $row->id === (int) $pengeluaran->id
                    && (int) $row->details_count === 1
                    && (float) $row->details_sum_nilai_pengeluaran === 3000.0;
            });
    }

    public function test_admin_gu_dashboard_reads_a_custom_chart_date_range(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);
        $startDate = today()->subDays(2)->toDateString();
        $endDate = today()->toDateString();

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]))
            ->assertOk()
            ->assertJsonPath('chartRange.period', 'custom')
            ->assertJsonPath('chartRange.start_date', $startDate)
            ->assertJsonPath('chartRange.end_date', $endDate)
            ->assertJsonStructure(['movements']);
    }

    public function test_admin_gu_dashboard_rejects_an_invalid_json_date_range(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => today()->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_date']);
    }

    public function test_recording_gu_dashboard_reads_only_the_assigned_unit_summary(): void
    {
        $unit = $this->createUnitBisnis('TEST-RECORDING', 'Gudang Umum Recording');
        $user = $this->createUserWithPermissions(['recording_gu.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('unit-bisnis.recording-gu.dashboard'))
            ->assertOk()
            ->assertViewIs('unit-bisnis.recording-gudang-umum.dashboard')
            ->assertViewHas('unit', static fn ($dashboardUnit): bool => $dashboardUnit->is($unit))
            ->assertViewHas('totalItems', 0)
            ->assertViewHas('lowStockCount', 0);
    }

    public function test_guest_cannot_read_dashboard_menus(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('store.dashboard'))->assertRedirect(route('login'));
        $this->get(route('unit-bisnis.admin-gu.dashboard'))->assertRedirect(route('login'));
        $this->get(route('unit-bisnis.recording-gu.dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_without_dashboard_permission_cannot_read_dashboard(): void
    {
        $user = $this->createUserWithPermissions(['admin.users.read']);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertRedirectToRoute('admin.users.index');
    }
}
