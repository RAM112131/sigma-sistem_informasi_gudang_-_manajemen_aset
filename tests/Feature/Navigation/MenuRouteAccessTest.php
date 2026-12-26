<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class MenuRouteAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function menuDefinitions(): array
    {
        return collect((new MenuService)->definitions())
            ->filter(static fn (array $menu): bool => is_string($menu['route_name']))
            ->mapWithKeys(static fn (array $menu): array => [
                $menu['key'] => [
                    $menu['key'],
                    $menu['route_name'],
                    $menu['permissions'],
                    $menu['route_parameters'] ?? [],
                ],
            ])
            ->all();
    }

    public function test_every_menu_points_to_a_registered_route(): void
    {
        foreach ((new MenuService)->definitions() as $menu) {
            $this->assertTrue(
                is_string($menu['route_name']) && Route::has($menu['route_name']),
                "Menu [{$menu['key']}] references missing route [{$menu['route_name']}].",
            );
        }
    }

    public function test_admin_gu_navigation_uses_inventory_and_recap_menu_groups(): void
    {
        $menuService = new MenuService;
        $menus = collect($menuService->definitions())->keyBy('key');

        $this->assertEquals([
            'unit.admin.transaksi.penerimaan',
            'unit.admin.transaksi.pengeluaran',
            'unit.admin.pengembalian',
            'unit.admin.koreksi',
        ], $menus
            ->filter(static fn (array $menu): bool => $menu['group_key'] === 'admin_gu_transaksi')
            ->keys()
            ->all());

        $this->assertEquals([
            'unit.admin.stok',
            'unit.admin.kartu-stok',
            'unit.admin.hpp-harian',
            'unit.admin.saldo-awal',
        ], $menus
            ->filter(static fn (array $menu): bool => $menu['group_key'] === 'admin_gu_persediaan')
            ->keys()
            ->all());

        $this->assertEquals([
            'unit.opname',
        ], $menus
            ->filter(static fn (array $menu): bool => $menu['group_key'] === 'admin_gu_kontrol')
            ->keys()
            ->all());

        $this->assertEquals([
            'admin.dashboard',
            'admin.unit-bisnis',
            'admin.users',
            'admin.roles',
            'admin.activity-log',
            'unit.admin.periode',
            'unit.admin.persetujuan',
            'admin.print-export-settings',
        ], $menus
            ->filter(static fn (array $menu): bool => $menu['group_key'] === 'admin')
            ->keys()
            ->all());

        $this->assertEquals([
            'unit.admin.rekap.pengeluaran',
            'unit.admin.rekap.pembelian',
            'unit.admin.rekap.supplier',
            'unit.admin.rekap.kontrol-total',
            'unit.admin.rekap.kontrol-fisik',
            'unit.admin.rekap.persediaan',
            'unit.admin.rekap.area',
            'unit.admin.rekap.minimum',
            'unit.admin.rekap.kwh',
            'unit.admin.rekap.opname',
            'unit.admin.rekap.export',
        ], $menus
            ->filter(static fn (array $menu): bool => $menu['group_key'] === 'admin_gu_rekap')
            ->keys()
            ->all());

        $this->assertArrayNotHasKey('unit.admin.lembar_kerja', $menus);
        $this->assertArrayNotHasKey('unit.admin.pemindahan', $menus);
        $this->assertArrayNotHasKey('unit.laporan', $menus);
        $this->assertSame(
            'unit-bisnis.admin-gu.transaksi.penerimaan.index',
            $menus['unit.admin.transaksi.penerimaan']['route_name'],
        );
        $this->assertSame(
            'unit-bisnis.admin-gu.transaksi.pengeluaran.index',
            $menus['unit.admin.transaksi.pengeluaran']['route_name'],
        );
        $this->assertSame(
            'Transaksi Persediaan GU',
            $menuService->moduleMetadata()['admin_gu.lembar_kerja']['label'],
        );
        $this->assertSame('unit-bisnis.admin-gu.menu', $menus['unit.admin.rekap.pengeluaran']['route_name']);
        $this->assertSame(
            ['menu' => 'unit.admin.rekap.pengeluaran'],
            $menus['unit.admin.rekap.pengeluaran']['route_parameters'],
        );
        $this->assertSame(
            ['tab' => 'matriks'],
            $menus['unit.admin.rekap.area']['route_parameters'],
        );
        $this->assertSame(
            ['tab' => 'stok_saat_ini'],
            $menus['unit.admin.stok']['route_parameters'],
        );
        $this->assertSame(
            ['tab' => 'kartu_stok'],
            $menus['unit.admin.kartu-stok']['route_parameters'],
        );
        $this->assertSame(
            'unit-bisnis.stok.hpp-harian',
            $menus['unit.admin.hpp-harian']['route_name'],
        );
        $this->assertSame(
            ['tab' => 'saldo_awal'],
            $menus['unit.admin.saldo-awal']['route_parameters'],
        );
        $this->assertSame(
            ['status' => 'critical'],
            $menus['unit.admin.rekap.minimum']['route_parameters'],
        );
        $this->assertSame(
            ['tab' => 'pemasukan'],
            $menus['unit.admin.rekap.pembelian']['route_parameters'],
        );
        $this->assertSame('Pengguna', $menus['admin.users']['label']);
        $this->assertSame('Hak Akses', $menus['admin.roles']['label']);
        $this->assertSame('unit-bisnis.admin-gu.periode.index', $menus['unit.admin.periode']['route_name']);
        $this->assertSame('unit-bisnis.admin-gu.menu', $menus['unit.admin.persetujuan']['route_name']);
        $this->assertSame('unit-bisnis.admin-gu.menu', $menus['admin.print-export-settings']['route_name']);
    }

    public function test_new_report_menu_has_an_active_page_with_its_own_scope(): void
    {
        $this->createDefaultUnits();
        $user = $this->userWithMenuPermission('admin_gu.laporan.read');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.menu', ['menu' => 'unit.admin.rekap.supplier']))
            ->assertOk()
            ->assertSee('Rekap Supplier / Mitra')
            ->assertSee('Menu aktif')
            ->assertSee('nilai pembanding workbook belum disahkan')
            ->assertDontSee('aria-disabled="true"', false);
    }

    public function test_user_without_menu_permission_cannot_open_that_menu_page(): void
    {
        $this->createDefaultUnits();
        $user = $this->userWithMenuPermission('admin_gu.laporan.read');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.menu', ['menu' => 'admin.print-export-settings']))
            ->assertForbidden();
    }

    public function test_unknown_menu_key_returns_not_found(): void
    {
        $this->createDefaultUnits();
        $user = $this->userWithMenuPermission('admin_gu.laporan.read');

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.menu', ['menu' => 'unknown.menu']))
            ->assertNotFound();
    }

    public function test_import_only_user_can_open_initial_stock_menu(): void
    {
        $this->createDefaultUnits();
        $user = $this->userWithMenuPermission('admin_gu.stok.import');

        $response = $this->actingAs($user)
            ->get(route('unit-bisnis.stok.index', ['tab' => 'import_data_awal']));

        $this->assertSame(
            200,
            $response->status(),
            'Initial stock navigation redirected to '.($response->headers->get('Location') ?? 'an unknown location').'.',
        );
        $response->assertSee('Unggah file Excel');
    }

    public function test_guest_is_redirected_to_login_from_every_menu_route(): void
    {
        foreach ((new MenuService)->definitions() as $menu) {
            if (! is_string($menu['route_name'])) {
                continue;
            }

            $this->get(route($menu['route_name']))
                ->assertRedirectToRoute('login');
        }
    }

    public function test_user_without_any_menu_permission_is_sent_to_pending_access(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertRedirectToRoute('pending-access');
    }

    public function test_user_without_permission_is_redirected_to_their_first_available_menu(): void
    {
        $user = $this->userWithMenuPermission('store.dashboard');

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertRedirectToRoute('store.dashboard')
            ->assertSessionHas('error');
    }

    #[DataProvider('menuDefinitions')]
    public function test_user_with_menu_permissions_can_open_menu_page(
        string $menuKey,
        string $routeName,
        array $permissions,
        array $routeParameters,
    ): void {
        $this->createDefaultUnits();
        $user = $this->userWithMenuPermissions($menuKey, $permissions);

        $this->actingAs($user)
            ->get(route($routeName, $routeParameters))
            ->assertOk();
    }

    public function test_permissions_assigned_through_roles_show_only_the_matching_menu_group(): void
    {
        $definitionsByGroup = collect((new MenuService)->definitions())->groupBy('group_key');

        foreach ($definitionsByGroup as $groupKey => $definitions) {
            $role = Role::findOrCreate('Test '.str_replace('_', ' ', $groupKey), 'web');
            $permissions = $definitions
                ->flatMap(static fn (array $menu): array => $menu['permissions'])
                ->unique()
                ->map(static fn (string $name): Permission => Permission::findOrCreate($name, 'web'));
            $role->syncPermissions($permissions);

            $user = User::factory()->create();
            $user->assignRole($role);

            $visibleKeys = collect(app(MenuService::class)->visibleFor($user))
                ->pluck('key')
                ->all();
            $groupPermissions = $definitions
                ->flatMap(static fn (array $menu): array => $menu['permissions'])
                ->unique();
            $expectedKeys = collect((new MenuService)->definitions())
                ->filter(static fn (array $menu): bool => collect($menu['permissions'])
                    ->intersect($groupPermissions)
                    ->isNotEmpty())
                ->pluck('key')
                ->all();

            $this->assertEqualsCanonicalizing($expectedKeys, $visibleKeys);
        }
    }

    private function userWithMenuPermission(string $permission): User
    {
        return $this->userWithMenuPermissions('single', [$permission]);
    }

    private function userWithMenuPermissions(string $menuKey, array $permissions): User
    {
        $role = Role::findOrCreate('Test '.str_replace(['.', '_', '-'], ' ', $menuKey), 'web');
        $rolePermissions = collect($permissions)
            ->map(static fn (string $name): Permission => Permission::findOrCreate($name, 'web'));
        $role->syncPermissions($rolePermissions);

        $user = User::factory()->create();
        $user->assignRole($role);

        $unitIds = UnitBisnis::query()
            ->where('is_aktif', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($unitIds !== []) {
            $user->update(['unit_bisnis_ids' => $unitIds]);

            DB::table('model_has_roles')
                ->where('model_type', $user->getMorphClass())
                ->where('model_id', $user->getKey())
                ->where('role_id', $role->getKey())
                ->update(['unit_bisnis_id' => $unitIds[0]]);
        }

        return $user;
    }

    private function createDefaultUnits(): void
    {
        UnitBisnis::query()->create([
            'kode' => 'TEST-STORE',
            'nama' => 'Test Store',
            'jenis' => 'store',
            'is_aktif' => true,
        ]);
        UnitBisnis::query()->create([
            'kode' => 'TEST-GU',
            'nama' => 'Test Gudang Umum',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ]);
    }
}
