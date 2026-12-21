<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\MasterData\MasterBarangService;
use App\Services\Store\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class GlobalBarangAccessTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_non_super_admin_create_attaches_all_assigned_active_units(): void
    {
        $unitA = $this->createUnitBisnis('TEST-GU-A', 'Gudang Umum A', 'gudang_umum');
        $unitB = $this->createUnitBisnis('TEST-GU-B', 'Gudang Umum B', 'gudang_umum');
        $inactiveUnit = UnitBisnis::query()->create([
            'kode' => 'TEST-GU-OFF',
            'nama' => 'Gudang Umum Nonaktif',
            'jenis' => 'gudang_umum',
            'is_aktif' => false,
        ]);
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $user = $this->createUserWithPermissions(['barang.create'], unitBisnis: $unitA);
        $user->update(['unit_bisnis_ids' => [$unitA->id, $unitB->id, $inactiveUnit->id]]);

        $this->actingAs($user)
            ->post(route('master.barang.store'), [
                'kode' => 'itm-multi-001',
                'nama' => 'Barang Multi Unit',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
                'unit_bisnis_ids' => [$inactiveUnit->id],
            ])
            ->assertRedirect(route('master.barang.index'));

        $barang = Barang::query()->where('kode', 'ITM-MULTI-001')->firstOrFail();
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitA->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitB->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $inactiveUnit->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_super_admin_create_requires_at_least_one_unit(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-SA', 'Gudang Umum SA', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->from(route('master.barang.index'))
            ->post(route('master.barang.store'), [
                'kode' => 'ITM-SA-NO-UNIT',
                'nama' => 'Barang SA Tanpa Unit',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertSessionHasErrors(['unit_bisnis_ids']);

        $this->assertDatabaseMissing('barangs', ['kode' => 'ITM-SA-NO-UNIT']);

        $this->actingAs($superAdmin)
            ->post(route('master.barang.store'), [
                'kode' => 'ITM-SA-WITH-UNIT',
                'nama' => 'Barang SA Dengan Unit',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
                'unit_bisnis_ids' => [$unit->id],
            ])
            ->assertRedirect(route('master.barang.index'));

        $barang = Barang::query()->where('kode', 'ITM-SA-WITH-UNIT')->firstOrFail();
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
    }

    public function test_recording_role_is_read_only_for_master_and_quick_add(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-REC', 'Gudang Umum Recording', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $recording = $this->createUserWithPermissions(
            ['barang.read'],
            roleName: 'Recording Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($recording)
            ->post(route('master.barang.store'), [
                'kode' => 'ITM-REC-001',
                'nama' => 'Barang Recording',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertForbidden();

        $this->actingAs($recording)
            ->postJson('/api/quick-add/barang', [
                'nama' => 'Barang Recording Quick Add',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('barangs', ['kode' => 'ITM-REC-001']);
        $this->assertDatabaseMissing('barangs', ['nama' => 'Barang Recording Quick Add']);
    }

    public function test_global_case_insensitive_uniqueness_for_master_create_and_update(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-UNIQ', 'Gudang Umum Unik', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $user = $this->createUserWithPermissions(['barang.create', 'barang.update'], unitBisnis: $unit);
        $first = $this->makeBarang('UNIQ-001', 'Klem Kabel', $category, $unitOfMeasure);
        $second = $this->makeBarang('UNIQ-002', 'Selang Air', $category, $unitOfMeasure);
        $this->attachStok($first, $unit);
        $this->attachStok($second, $unit);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.barang.store'), [
                'kode' => 'uniq-001',
                'nama' => 'Barang Kode Beda Nama Sama',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertSessionHasErrors(['kode']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.barang.store'), [
                'kode' => 'UNIQ-003',
                'nama' => '  klem   kabel ',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertSessionHasErrors(['nama']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->put(route('master.barang.update', $second), [
                'kode' => 'uniq-001',
                'nama' => 'Selang Air',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
                'is_aktif' => true,
            ])
            ->assertSessionHasErrors(['kode']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->put(route('master.barang.update', $second), [
                'kode' => 'UNIQ-002',
                'nama' => 'KLEM KABEL',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
                'is_aktif' => true,
            ])
            ->assertSessionHasErrors(['nama']);

        $this->assertDatabaseMissing('barangs', ['kode' => 'UNIQ-003']);
        $this->assertDatabaseHas('barangs', [
            'id' => $second->id,
            'kode' => 'UNIQ-002',
            'nama' => 'Selang Air',
        ]);
    }

    public function test_super_admin_cannot_revoke_unit_access_with_balance_or_transactions(): void
    {
        $unitA = $this->createUnitBisnis('TEST-GU-REV-A', 'Gudang Umum Revoke A', 'gudang_umum');
        $unitB = $this->createUnitBisnis('TEST-GU-REV-B', 'Gudang Umum Revoke B', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = $this->makeBarang('REVOKE-001', 'Barang Revoke', $category, $unitOfMeasure);
        $stokA = $this->attachStok($barang, $unitA, ['qty' => 5]);
        $this->attachStok($barang, $unitB);
        $superAdmin = $this->createSuperAdmin();

        $payload = [
            'kode' => 'REVOKE-001',
            'nama' => 'Barang Revoke',
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'is_aktif' => true,
            'unit_bisnis_ids' => [$unitB->id],
            'unit_bisnis_ids_submitted' => 1,
        ];

        $this->actingAs($superAdmin)
            ->from(route('master.barang.index'))
            ->put(route('master.barang.update', $barang), $payload)
            ->assertSessionHasErrors(['unit_bisnis_ids']);

        $this->assertTrue(Stok::query()->findOrFail($stokA->id)->is_aktif);

        $stokA->update(['qty' => 0]);
        DB::table('mutasi_stoks')->insert([
            'unit_bisnis_id' => $unitA->id,
            'barang_id' => $barang->id,
            'tanggal' => '2026-12-01',
            'jenis_mutasi' => MutasiStok::JENIS_MASUK,
            'arah' => 'masuk',
            'qty_perubahan' => 0,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 0,
            'status' => 'posted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->from(route('master.barang.index'))
            ->put(route('master.barang.update', $barang), $payload)
            ->assertSessionHasErrors(['unit_bisnis_ids']);

        $this->assertTrue(Stok::query()->findOrFail($stokA->id)->is_aktif);

        DB::table('mutasi_stoks')->where('barang_id', $barang->id)->delete();

        $this->actingAs($superAdmin)
            ->put(route('master.barang.update', $barang), $payload)
            ->assertRedirect(route('master.barang.index'));

        $this->assertFalse(Stok::query()->findOrFail($stokA->id)->is_aktif);
        $this->assertTrue(Stok::query()
            ->where('barang_id', $barang->id)
            ->where('unit_bisnis_id', $unitB->id)
            ->value('is_aktif'));
    }

    public function test_super_admin_submitting_no_units_is_rejected(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-EMPTY', 'Gudang Umum Empty', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = $this->makeBarang('EMPTY-UNIT-001', 'Barang Unit Kosong', $category, $unitOfMeasure);
        $this->attachStok($barang, $unit);
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->from(route('master.barang.index'))
            ->put(route('master.barang.update', $barang), [
                'kode' => 'EMPTY-UNIT-001',
                'nama' => 'Barang Unit Kosong',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
                'is_aktif' => true,
                'unit_bisnis_ids' => [],
                'unit_bisnis_ids_submitted' => 1,
            ])
            ->assertSessionHasErrors(['unit_bisnis_ids']);

        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
    }

    public function test_unit_stock_revocation_is_blocked_while_balance_exists(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-DEL', 'Gudang Umum Delete', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $barang = $this->makeBarang('STOK-REVOKE-001', 'Barang Stok Revoke', $category, $unitOfMeasure);
        $this->attachStok($barang, $unit, ['qty' => 4]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.delete'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->from(route('unit-bisnis.stok.index'))
            ->delete(route('unit-bisnis.stok.destroy', $barang))
            ->assertSessionHasErrors(['barang']);

        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
    }

    public function test_master_listing_is_global_and_registration_filter_uses_active_stok(): void
    {
        $unitA = $this->createUnitBisnis('TEST-GU-LIST-A', 'Gudang Umum List A', 'gudang_umum');
        $unitB = $this->createUnitBisnis('TEST-GU-LIST-B', 'Gudang Umum List B', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $registered = $this->makeBarang('LIST-REG-001', 'Barang Terdaftar', $category, $unitOfMeasure);
        $unregistered = $this->makeBarang('LIST-UNREG-001', 'Barang Belum Terdaftar', $category, $unitOfMeasure);
        $inactive = $this->makeBarang('LIST-INACTIVE-001', 'Barang Akses Nonaktif', $category, $unitOfMeasure);
        $otherUnit = $this->makeBarang('LIST-OTHER-001', 'Barang Unit Lain', $category, $unitOfMeasure);
        $this->attachStok($registered, $unitA);
        $this->attachStok($inactive, $unitA, ['is_aktif' => false]);
        $this->attachStok($otherUnit, $unitB);
        $service = app(MasterBarangService::class);

        $all = $service->getListingData(registrasi: 'semua')['masterBarangs'];
        $this->assertTrue($all->contains('id', $registered->id));
        $this->assertTrue($all->contains('id', $unregistered->id));
        $this->assertTrue($all->contains('id', $otherUnit->id));

        $unregisteredList = $service->getListingData(registrasi: 'belum')['masterBarangs'];
        $this->assertTrue($unregisteredList->contains('id', $unregistered->id));
        $this->assertTrue($unregisteredList->contains('id', $inactive->id));
        $this->assertFalse($unregisteredList->contains('id', $registered->id));
        $this->assertFalse($unregisteredList->contains('id', $otherUnit->id));

        $summary = $service->getSummaryData();
        $this->assertSame(4, $summary['totalMasterBarang']);
        $this->assertSame(2, $summary['unregisteredMasterBarang']);
    }

    public function test_unit_stock_listing_summary_and_initial_catalog_only_include_active_stok_in_unit(): void
    {
        $unitA = $this->createUnitBisnis('TEST-GU-STOK-A', 'Gudang Umum Stok A', 'gudang_umum');
        $unitB = $this->createUnitBisnis('TEST-GU-STOK-B', 'Gudang Umum Stok B', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $active = $this->makeBarang('STOK-ACTIVE-001', 'Barang Aktif Unit A', $category, $unitOfMeasure);
        $inactive = $this->makeBarang('STOK-INACTIVE-001', 'Barang Nonaktif Unit A', $category, $unitOfMeasure);
        $missing = $this->makeBarang('STOK-MISSING-001', 'Barang Tanpa Stok', $category, $unitOfMeasure);
        $other = $this->makeBarang('STOK-OTHER-001', 'Barang Unit B', $category, $unitOfMeasure);
        $this->attachStok($active, $unitA);
        $this->attachStok($inactive, $unitA, ['is_aktif' => false]);
        $this->attachStok($other, $unitB);
        $service = app(StokService::class);

        $listing = $service->getListingData([], 'unit_bisnis', 15, $unitA->id);
        $listedIds = collect($listing['barangs']->items())
            ->map(static fn (array $item): int => (int) $item['model']->id)
            ->all();
        $this->assertSame([$active->id], $listedIds);
        $this->assertSame(1, $service->getStockSummary('unit_bisnis', $unitA->id)['total_barang']);
        $this->assertSame(
            [$active->id],
            $service->getAvailableBarangsForInitialStock('unit_bisnis', $unitA->id)->pluck('id')->all(),
        );

        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unitA,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.index'))
            ->assertOk()
            ->assertSee('Barang Aktif Unit A')
            ->assertDontSee('Barang Nonaktif Unit A')
            ->assertDontSee('Barang Tanpa Stok')
            ->assertDontSee('Barang Unit B');
    }

    public function test_initial_stock_requires_active_unit_access_for_store_and_unit_bisnis(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-AWAL', 'Gudang Umum Awal', 'gudang_umum');
        $store = $this->createUnitBisnis('TEST-STORE-AWAL', 'Tamanhati Store Awal', 'store');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $inactiveBarang = $this->makeBarang('AWAL-INACTIVE-001', 'Barang Awal Nonaktif', $category, $unitOfMeasure);
        $missingBarang = $this->makeBarang('AWAL-MISSING-001', 'Barang Awal Tanpa Akses', $category, $unitOfMeasure);
        $this->attachStok($inactiveBarang, $unit, ['is_aktif' => false]);
        $this->attachStok($missingBarang, $store, ['is_aktif' => false]);
        $unitUser = $this->createUserWithPermissions(
            ['admin_gu.stok.import'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $storeUser = $this->createUserWithPermissions(
            ['store_stok.create'],
            roleName: 'Admin Gudang Store',
            unitBisnis: $store,
        );

        foreach ([$inactiveBarang, $missingBarang] as $barang) {
            $this->actingAs($unitUser)
                ->from(route('unit-bisnis.stok.index'))
                ->post(route('unit-bisnis.stok.awal.store'), [
                    'barang_id' => $barang->id,
                    'qty' => 2,
                    'harga_awal' => 100,
                    'tanggal_acuan' => '2026-12-01',
                ])
                ->assertSessionHasErrors(['barang_id']);
        }

        $this->actingAs($storeUser)
            ->from(route('store.stok.index'))
            ->post(route('store.stok.awal.store'), [
                'barang_id' => $missingBarang->id,
                'qty' => 2,
                'tanggal_acuan' => '2026-12-01',
            ])
            ->assertSessionHasErrors(['barang_id']);

        $this->assertDatabaseCount('mutasi_stoks', 0);
    }

    public function test_initial_stock_forms_show_quick_add_modal_only_with_barang_create_permission(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-MODAL', 'Gudang Umum Modal', 'gudang_umum');
        $store = $this->createUnitBisnis('TEST-STORE-MODAL', 'Tamanhati Store Modal', 'store');
        $withPermission = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.stok.import', 'barang.create'],
            roleName: 'Admin Gudang Umum Modal With',
            unitBisnis: $unit,
        );
        $withoutPermission = $this->createUserWithPermissions(
            ['admin_gu.stok.read', 'admin_gu.stok.import'],
            roleName: 'Admin Gudang Umum Modal Without',
            unitBisnis: $unit,
        );
        $storeWithoutPermission = $this->createUserWithPermissions(
            ['store_stok.read', 'store_stok.create'],
            roleName: 'Admin Gudang Store',
            unitBisnis: $store,
        );

        $this->actingAs($withPermission)
            ->get(route('unit-bisnis.stok.index'))
            ->assertOk()
            ->assertSee('Quick-Add Barang Master Baru');

        $this->actingAs($withoutPermission)
            ->get(route('unit-bisnis.stok.index'))
            ->assertOk()
            ->assertDontSee('Quick-Add Barang Master Baru');

        $this->actingAs($storeWithoutPermission)
            ->get(route('store.stok.index'))
            ->assertOk()
            ->assertDontSee('Quick-Add Barang Master Baru');
    }

    public function test_master_import_uses_central_gate_and_unit_access(): void
    {
        $unitA = $this->createUnitBisnis('TEST-GU-IMP-A', 'Gudang Umum Import A', 'gudang_umum');
        $unitB = $this->createUnitBisnis('TEST-GU-IMP-B', 'Gudang Umum Import B', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan', 'is_aktif' => true]);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs', 'is_aktif' => true]);
        $existing = $this->makeBarang('IMP-EXIST-001', 'Barang Import Lama', $category, $unitOfMeasure);
        $nameOwner = $this->makeBarang('IMP-OTHER-001', 'Barang Lain Lama', $category, $unitOfMeasure);
        $this->attachStok($existing, $unitA);
        $service = app(MasterBarangService::class);

        $rows = [
            [
                'line' => 1,
                'kode_barang' => 'IMP-NEW-001',
                'nama_barang' => 'Barang Import Baru',
                'kategori' => 'Peralatan',
                'satuan' => 'Pcs',
                'deskripsi' => 'Baru dari import',
            ],
            [
                'line' => 2,
                'kode_barang' => 'IMP-EXIST-001',
                'nama_barang' => 'Barang Import Lama',
                'kategori' => 'Peralatan',
                'satuan' => 'Pcs',
                'deskripsi' => '',
            ],
            [
                'line' => 3,
                'kode_barang' => 'IMP-DUP-001',
                'nama_barang' => '  barang   lain lama ',
                'kategori' => 'Peralatan',
                'satuan' => 'Pcs',
                'deskripsi' => '',
            ],
        ];

        $analysisForA = $service->analyzeRows($rows, [$unitA->id]);
        $this->assertSame('new', $analysisForA['rows'][0]['status']);
        $this->assertSame('registered', $analysisForA['rows'][1]['status']);
        $this->assertSame('conflict', $analysisForA['rows'][2]['status']);

        $analysisForB = $service->analyzeRows($rows, [$unitB->id]);
        $this->assertSame('reused', $analysisForB['rows'][1]['status']);

        $result = $service->confirmRows(array_slice($rows, 0, 2), [$unitB->id]);
        $this->assertSame(2, $result['success_count']);

        $newBarang = Barang::query()->where('kode', 'IMP-NEW-001')->firstOrFail();
        $this->assertSame(0, (int) $newBarang->minimum_stok);
        $this->assertEquals(0, (float) $newBarang->harga_satuan);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitB->id,
            'barang_id' => $newBarang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitB->id,
            'barang_id' => $existing->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitA->id,
            'barang_id' => $existing->id,
            'is_aktif' => true,
        ]);
    }

    public function test_audit_command_reports_clean_and_anomalous_data(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-AUDIT', 'Tamanhati Store Audit', 'store');
        $unit = $this->createUnitBisnis('TEST-GU-AUDIT', 'Gudang Umum Audit', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $clean = $this->makeBarang('AUDIT-CLEAN-001', 'Barang Audit Bersih', $category, $unitOfMeasure);
        $this->attachStok($clean, $store);

        $this->artisan('master-data:audit-global-barang', ['--json' => true])
            ->assertExitCode(0);

        $inactive = $this->makeBarang('AUDIT-INACTIVE-001', 'Barang Audit Nonaktif', $category, $unitOfMeasure);
        $this->attachStok($inactive, $unit, ['qty' => 3, 'is_aktif' => false]);

        DB::table('barangs')->insert([
            [
                'kode' => 'AUDIT-DUP-001',
                'nama' => 'Nama Duplikat Audit',
                'is_aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'kode' => 'audit-dup-001',
                'nama' => 'nama duplikat audit',
                'is_aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        foreach (DB::table('barangs')->whereIn('kode', ['AUDIT-DUP-001', 'audit-dup-001'])->pluck('id') as $duplicateId) {
            DB::table('stoks')->insert([
                'unit_bisnis_id' => $store->id,
                'barang_id' => $duplicateId,
                'qty' => 0,
                'is_aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $exitCode = Artisan::call('master-data:audit-global-barang', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);

        $this->assertSame(1, $exitCode);
        $this->assertSame(0, $report['summary']['legacy_store_scope_without_store_access']);
        $this->assertSame(1, $report['summary']['inactive_stok_with_balance']);
        $this->assertSame(1, $report['summary']['duplicate_codes']);
        $this->assertSame(1, $report['summary']['duplicate_names']);
    }

    public function test_quick_add_non_super_admin_attaches_all_assigned_units_and_global_minimum_stays_zero(): void
    {
        $unitA = $this->createUnitBisnis('TEST-GU-QA-A', 'Gudang Umum QA A', 'gudang_umum');
        $unitB = $this->createUnitBisnis('TEST-GU-QA-B', 'Gudang Umum QA B', 'gudang_umum');
        $inactiveUnit = UnitBisnis::query()->create([
            'kode' => 'TEST-GU-QA-OFF',
            'nama' => 'Gudang Umum QA Off',
            'jenis' => 'gudang_umum',
            'is_aktif' => false,
        ]);
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $adminGu = $this->createUserWithPermissions(
            ['barang.create'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unitA,
        );
        $adminGu->update(['unit_bisnis_ids' => [$unitA->id, $unitB->id, $inactiveUnit->id]]);

        $this->actingAs($adminGu)
            ->postJson('/api/quick-add/barang', [
                'nama' => 'Barang Quick Add Unit',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
                'minimum_stok' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('barang.nama', 'Barang Quick Add Unit');

        $barang = Barang::query()->where('nama', 'Barang Quick Add Unit')->firstOrFail();
        $this->assertStringStartsWith('BRG-', $barang->kode);
        $this->assertSame(0, (int) $barang->minimum_stok);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitA->id,
            'barang_id' => $barang->id,
            'minimum_stok' => 4,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unitB->id,
            'barang_id' => $barang->id,
            'minimum_stok' => 4,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $inactiveUnit->id,
            'barang_id' => $barang->id,
        ]);
    }

    public function test_quick_add_reuses_existing_item_and_rejects_global_name_or_code_conflicts(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-QA-DUP', 'Gudang Umum QA Dup', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $existing = $this->makeBarang('QA-EXIST-001', 'Selang Air', $category, $unitOfMeasure);
        $adminStore = $this->createUserWithPermissions(
            ['barang.create'],
            roleName: 'Admin Gudang Store',
            unitBisnis: $unit,
        );

        $this->actingAs($adminStore)
            ->postJson('/api/quick-add/barang', [
                'nama' => 'selang   air',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);

        $this->actingAs($adminStore)
            ->postJson('/api/quick-add/barang', [
                'kode' => 'qa-exist-001',
                'nama' => 'Selang Lain',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['kode']);

        $this->actingAs($adminStore)
            ->postJson('/api/quick-add/barang', [
                'kode' => 'qa-exist-001',
                'nama' => 'SELANG AIR',
                'kategori_id' => $category->getKey(),
                'satuan_id' => $unitOfMeasure->getKey(),
            ])
            ->assertOk()
            ->assertJsonPath('barang.id', $existing->id);

        $this->assertSame(1, Barang::query()->whereRaw('LOWER(nama) = ?', ['selang air'])->count());
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $existing->id,
            'is_aktif' => true,
        ]);
    }

    public function test_quick_add_super_admin_requires_explicit_active_unit(): void
    {
        $unit = $this->createUnitBisnis('TEST-GU-QA-SA', 'Gudang Umum QA SA', 'gudang_umum');
        $inactiveUnit = UnitBisnis::query()->create([
            'kode' => 'TEST-GU-QA-SA-OFF',
            'nama' => 'Gudang Umum QA SA Off',
            'jenis' => 'gudang_umum',
            'is_aktif' => false,
        ]);
        $category = KategoriBarang::query()->create(['nama' => 'Peralatan']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);
        $superAdmin = $this->createSuperAdmin();
        $basePayload = [
            'nama' => 'Barang Quick Add SA',
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
        ];

        $this->actingAs($superAdmin)
            ->postJson('/api/quick-add/barang', $basePayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['unit_bisnis_ids']);

        $this->actingAs($superAdmin)
            ->postJson('/api/quick-add/barang', [
                ...$basePayload,
                'unit_bisnis_id' => $inactiveUnit->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['unit_bisnis_ids']);

        $this->actingAs($superAdmin)
            ->postJson('/api/quick-add/barang', [
                ...$basePayload,
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertOk();

        $barang = Barang::query()->where('nama', 'Barang Quick Add SA')->firstOrFail();
        $this->assertDatabaseHas('stoks', [
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'is_aktif' => true,
        ]);
        $this->assertDatabaseMissing('stoks', [
            'unit_bisnis_id' => $inactiveUnit->id,
            'barang_id' => $barang->id,
        ]);
    }

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

        return $user;
    }

    private function makeBarang(
        string $kode,
        string $nama,
        KategoriBarang $category,
        Satuan $unitOfMeasure,
    ): Barang {
        return Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => $kode,
            'nama' => $nama,
            'is_aktif' => true,
        ]);
    }

    private function attachStok(Barang $barang, UnitBisnis $unit, array $overrides = []): Stok
    {
        $existing = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->first();

        if ($existing instanceof Stok) {
            $existing->update($overrides);

            return $existing;
        }

        return Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'qty' => 0,
            'is_aktif' => true,
            ...$overrides,
        ]);
    }
}
