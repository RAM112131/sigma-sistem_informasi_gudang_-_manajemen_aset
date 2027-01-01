<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Models\AuditLog;
use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\User;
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
        $user = $this->createUserWithPermissions(['admin.dashboard', 'admin.activity-log.read']);
        AuditLog::query()->create([
            'causer_type' => User::class,
            'causer_id' => $user->getKey(),
            'action' => 'read',
            'description' => 'Mengakses dashboard pengujian',
        ]);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('super-admin.dashboard')
            ->assertSeeText('Aktivitas Terbaru')
            ->assertSeeText('Lihat semua')
            ->assertSeeText('terbaru')
            ->assertSeeText('Mengakses dashboard pengujian')
            ->assertSeeText('Pelaku')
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

        $response = $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]));

        $response
            ->assertOk()
            ->assertJsonPath('chartRange.period', 'custom')
            ->assertJsonPath('chartRange.start_date', $startDate)
            ->assertJsonPath('chartRange.end_date', $endDate)
            ->assertJsonPath('movements.has_data', false)
            ->assertJsonStructure(['movements' => ['labels', 'incoming', 'outgoing']]);
    }

    public function test_admin_gu_dashboard_uses_only_unit_stock_values_and_minimums(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('OTHER-GU', 'Gudang Umum Lain');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);

        $masterMinimumOnly = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-GU-MIN-MASTER',
            'nama' => 'Barang dengan minimum master',
            'minimum_stok' => 100,
            'harga_satuan' => 5000,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $masterMinimumOnly->id,
            'qty' => 50,
            'nilai_persediaan' => 5000,
            'hpp_terakhir' => 100,
            'minimum_stok' => null,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $masterMinimumOnly->id,
            'qty' => 25,
            'nilai_persediaan' => 225000,
            'hpp_terakhir' => 9000,
            'minimum_stok' => 30,
            'is_aktif' => true,
        ]);

        $unitMinimum = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-GU-MIN-UNIT',
            'nama' => 'Barang dengan minimum unit',
            'minimum_stok' => 0,
            'harga_satuan' => 500,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $unitMinimum->id,
            'qty' => 3,
            'nilai_persediaan' => 6000,
            'hpp_terakhir' => 2000,
            'minimum_stok' => 4,
            'is_aktif' => true,
        ]);

        $outOfStock = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-GU-EMPTY',
            'nama' => 'Barang habis',
            'minimum_stok' => 0,
            'harga_satuan' => 0,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $outOfStock->id,
            'qty' => 0,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 0,
            'minimum_stok' => 0,
            'is_aktif' => true,
        ]);

        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertSeeText('Dashboard Gudang Umum')
            ->assertSeeText('Barang dengan minimum unit')
            ->assertViewHas('stats', static function (array $stats): bool {
                return $stats['active_sku_count'] === 3
                    && $stats['minimum_configured_sku_count'] === 1
                    && $stats['low_stock_count'] === 1
                    && $stats['out_of_stock_count'] === 1
                    && $stats['stock_attention_count'] === 2
                    && $stats['estimated_inventory_value'] === 11000.0;
            })
            ->assertViewHas('lowStockItems', static function (array $items) use ($masterMinimumOnly, $unitMinimum, $outOfStock): bool {
                $codes = array_column($items, 'kode');

                return in_array($unitMinimum->kode, $codes, true)
                    && in_array($outOfStock->kode, $codes, true)
                    && ! in_array($masterMinimumOnly->kode, $codes, true);
            });
    }

    public function test_admin_gu_dashboard_chart_sums_posted_item_quantities_for_the_active_unit(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('OTHER-GU', 'Gudang Umum Lain');
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-GU-MOVEMENT-001',
            'nama' => 'Tang kombinasi',
            'minimum_stok' => 0,
            'harga_satuan' => 0,
            'is_aktif' => true,
        ]);
        $startDate = today()->subDays(2)->toDateString();
        $middleDate = today()->subDay()->toDateString();
        $endDate = today()->toDateString();

        foreach ([
            ['RCV-GU-START', $unit, $startDate, 'posted', 2.5],
            ['RCV-GU-END', $unit, $endDate, 'posted', 1.25],
            ['RCV-GU-DRAFT', $unit, $middleDate, 'draft', 99],
            ['RCV-GU-OTHER', $otherUnit, $endDate, 'posted', 100],
        ] as [$number, $receiptUnit, $date, $status, $quantity]) {
            $receipt = Penerimaan::query()->create([
                'nomor_penerimaan' => $number,
                'unit_bisnis_id' => $receiptUnit->id,
                'sumber_penerimaan' => 'supplier',
                'tanggal_penerimaan' => $date,
                'status' => $status,
            ]);
            DetailPenerimaan::query()->create([
                'penerimaan_id' => $receipt->id,
                'barang_id' => $barang->id,
                'qty_real' => $quantity,
                'satuan_id' => $unitOfMeasure->getKey(),
            ]);
        }

        foreach ([
            ['OUT-GU-MIDDLE', $unit, $middleDate, 'posted', 3],
            ['OUT-GU-DRAFT', $unit, $startDate, 'draft', 50],
            ['OUT-GU-OTHER', $otherUnit, $endDate, 'posted', 70],
        ] as [$number, $issueUnit, $date, $status, $quantity]) {
            $issue = Pengeluaran::query()->create([
                'nomor_pengeluaran' => $number,
                'unit_bisnis_id' => $issueUnit->id,
                'tanggal_pengeluaran' => $date,
                'status' => $status,
            ]);
            DetailPengeluaran::query()->create([
                'pengeluaran_id' => $issue->id,
                'barang_id' => $barang->id,
                'qty' => $quantity,
                'satuan_id' => $unitOfMeasure->getKey(),
            ]);
        }

        $response = $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]));

        $response
            ->assertOk()
            ->assertJsonPath('movements.labels', [
                today()->subDays(2)->format('d/m'),
                today()->subDay()->format('d/m'),
                today()->format('d/m'),
            ])
            ->assertJsonPath('movements.incoming', [2.5, 0, 1.25])
            ->assertJsonPath('movements.outgoing', [0, 3, 0])
            ->assertJsonPath('movements.incoming_total', 3.75)
            ->assertJsonPath('movements.outgoing_total', 3);
    }

    public function test_admin_gu_dashboard_week_chart_uses_day_names(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);
        $expectedLabels = collect(range(6, 0))
            ->map(static fn (int $daysAgo): string => ucfirst(
                today()->subDays($daysAgo)->locale('id')->translatedFormat('l'),
            ))
            ->all();

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertJsonPath('movements.labels', $expectedLabels);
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

    public function test_admin_gu_dashboard_rejects_custom_chart_ranges_longer_than_90_days(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => today()->subDays(90)->toDateString(),
                'end_date' => today()->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_date'])
            ->assertJsonPath('errors.end_date.0', 'Rentang grafik paling lama 90 hari.');
    }

    public function test_admin_gu_dashboard_accepts_a_custom_chart_range_of_90_days(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);
        $startDate = today()->subDays(89)->toDateString();
        $endDate = today()->toDateString();

        $response = $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]))
            ->assertOk();

        $response
            ->assertJsonPath('movements.labels.0', today()->subDays(89)->format('d/m'))
            ->assertJsonPath('movements.labels.89', today()->format('d/m'));
        $this->assertCount(90, $response->json('movements.labels'));
    }

    public function test_admin_gu_dashboard_shows_scoped_work_queues_and_operational_statuses(): void
    {
        Cache::flush();
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('OTHER-GU', 'Gudang Umum Lain');
        $storeUnit = $this->createUnitBisnis('TEST-STORE-GU', 'Gudang Store Test', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'DASH-GU-QUEUE-001',
            'nama' => 'Tang kombinasi',
            'minimum_stok' => 0,
            'harga_satuan' => 0,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 3,
            'nilai_persediaan' => 300,
            'hpp_terakhir' => 100,
            'minimum_stok' => 0,
            'is_aktif' => true,
        ]);

        $storeIssue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-STORE-WAITING-GU',
            'unit_bisnis_id' => $storeUnit->id,
            'jenis_penerima' => 'unit_bisnis',
            'unit_tujuan_id' => $unit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'status' => 'posted',
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $storeIssue->id,
            'barang_id' => $barang->id,
            'qty' => 2,
            'satuan_id' => $unitOfMeasure->getKey(),
            'hpp_unit_saat_transaksi' => 100,
            'nilai_pengeluaran' => 200,
        ]);

        $draftReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-GU-DRAFT-QUEUE',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'draft',
        ]);
        DetailPenerimaan::query()->create([
            'penerimaan_id' => $draftReceipt->id,
            'barang_id' => $barang->id,
            'qty_real' => 2,
            'satuan_id' => $unitOfMeasure->getKey(),
            'cost' => 0,
        ]);

        $postedReceipt = Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-GU-TODAY',
            'unit_bisnis_id' => $unit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'posted',
            'posted_at' => now(),
        ]);
        Penerimaan::query()->create([
            'nomor_penerimaan' => 'RCV-GU-OTHER-TODAY',
            'unit_bisnis_id' => $otherUnit->id,
            'sumber_penerimaan' => 'supplier',
            'tanggal_penerimaan' => today()->toDateString(),
            'status' => 'posted',
            'posted_at' => now(),
        ]);

        $postedIssue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-GU-TODAY',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'status' => 'posted',
            'posted_at' => now(),
        ]);
        Pengembalian::query()->create([
            'nomor_pengembalian' => 'RET-GU-DRAFT-TODAY',
            'unit_bisnis_id' => $unit->id,
            'pengeluaran_asal_id' => $postedIssue->id,
            'tanggal_pengembalian' => today()->toDateString(),
            'status' => 'draft',
        ]);
        Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-GU-OTHER-TODAY',
            'unit_bisnis_id' => $otherUnit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'status' => 'posted',
            'posted_at' => now(),
        ]);
        $pendingIssue = Pengeluaran::query()->create([
            'nomor_pengeluaran' => 'OUT-GU-DRAFT-TODAY',
            'unit_bisnis_id' => $unit->id,
            'tanggal_pengeluaran' => today()->toDateString(),
            'status' => 'draft',
            'posted_at' => now(),
        ]);
        DetailPengeluaran::query()->create([
            'pengeluaran_id' => $pendingIssue->id,
            'barang_id' => $barang->id,
            'qty' => 3,
            'satuan_id' => $unitOfMeasure->getKey(),
            'hpp_unit_saat_transaksi' => 100,
            'nilai_pengeluaran' => 300,
        ]);
        $user = $this->createUserWithPermissions([
            'admin_gu.dashboard',
            'admin_gu.lembar_kerja.read',
            'admin_gu.pengembalian.read',
            'admin_gu.stok_opname.read',
        ], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.dashboard'))
            ->assertOk()
            ->assertSeeText('Jumlah item barang')
            ->assertSeeText('Kiriman Store belum diterima penuh')
            ->assertSeeText('Draft penerimaan')
            ->assertSeeText('Lengkapi harga beli')
            ->assertSeeText('Pengeluaran draft atau perlu rekonsiliasi')
            ->assertSeeText($pendingIssue->nomor_pengeluaran)
            ->assertSeeText('Pengembalian perlu diproses')
            ->assertSeeText('RET-GU-DRAFT-TODAY')
            ->assertSeeText('KWH hari ini')
            ->assertSeeText('Opname bulan ini')
            ->assertDontSeeText('Diposting')
            ->assertDontSeeText('Aktivitas hari ini')
            ->assertDontSeeText('Pengeluaran & laporan fisik')
            ->assertViewHas('stats', static fn (array $stats): bool => $stats['pending_receipt_count'] === 1
                && $stats['active_sku_count'] === 1
                && $stats['draft_receipt_count'] === 1
                && $stats['pending_issue_count'] === 1
                && $stats['pending_return_count'] === 1
                && $stats['pending_follow_up_count'] === 4)
            ->assertViewHas('pendingStoreReceiptQueue', static fn (array $queue): bool => count($queue) === 1
                && $queue[0]['document'] === 'OUT-STORE-WAITING-GU')
            ->assertViewHas('pendingIssueQueue', static fn (array $queue): bool => count($queue) === 1
                && $queue[0]['document'] === $pendingIssue->nomor_pengeluaran)
            ->assertViewHas('pendingReturnQueue', static fn (array $queue): bool => count($queue) === 1
                && $queue[0]['document'] === 'RET-GU-DRAFT-TODAY')
            ->assertViewHas('operationalStatus', static fn (array $status): bool => $status['kwh']['state'] === 'missing'
                && $status['opname']['state'] === 'missing')
            ->assertViewHas('chartData', static function (array $chartData): bool {
                return $chartData['movements']['has_data'] === false;
            });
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
