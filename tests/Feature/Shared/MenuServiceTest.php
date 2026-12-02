<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use App\Models\User;
use App\Services\Shared\MenuService;
use App\Support\Authorization\PermissionAccess;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class MenuServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MenuSeeder::class);
    }

    public function test_custom_role_permission_controls_visible_menu_and_first_destination(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('asset.read', 'web'));

        $menuService = app(MenuService::class);
        $menus = $menuService->visibleFor($user);

        self::assertSame([], $menus);

        $user->givePermissionTo(Permission::findOrCreate('barang.read', 'web'));
        $user->refresh();
        $menus = $menuService->visibleFor($user);

        self::assertSame(['master.barang'], array_column($menus, 'key'));
        self::assertSame('master.barang.index', $menuService->firstDashboardFor($user));

        $user->revokePermissionTo('barang.read');
        $user->refresh();

        self::assertSame([], $menuService->visibleFor($user));
        self::assertNull($menuService->firstDashboardFor($user));
    }

    public function test_admin_navigation_follows_permissions_for_super_admin_and_operational_roles(): void
    {
        $user = User::factory()->create();
        $menuService = app(MenuService::class);

        self::assertSame([], array_values(array_filter(
            $menuService->visibleFor($user),
            static fn (array $menu): bool => $menu['group'] === 'admin',
        )));

        $role = Role::findOrCreate('Admin Gudang Store', 'web');
        $role->givePermissionTo(Permission::findOrCreate('admin.dashboard', 'web'));
        $user->assignRole($role);
        $user->refresh();
        $adminMenus = array_values(array_filter(
            $menuService->visibleFor($user),
            static fn (array $menu): bool => $menu['group'] === 'admin',
        ));

        self::assertSame(['admin.dashboard'], array_column($adminMenus, 'key'));
        self::assertSame('admin.dashboard', $menuService->firstDashboardFor($user));

        $superAdmin = User::factory()->create();
        $superAdminRole = Role::findOrCreate('Super Admin', 'web');
        $superAdminRole->givePermissionTo([
            Permission::findOrCreate('admin.dashboard', 'web'),
            Permission::findOrCreate('admin.roles.read', 'web'),
            Permission::findOrCreate('store.dashboard', 'web'),
        ]);
        $superAdmin->assignRole($superAdminRole);
        self::assertTrue($superAdmin->hasRole('Super Admin'));
        self::assertFalse(
            PermissionAccess::allows($superAdmin, 'store.dashboard'),
            'PermissionAccess must deny operational permissions to Super Admin.',
        );
        self::assertFalse(
            $superAdmin->can('store.dashboard'),
            'The Gate must deny operational permissions to Super Admin.',
        );
        $superAdminMenus = array_values(array_filter(
            $menuService->visibleFor($superAdmin),
            static fn (array $menu): bool => $menu['group'] === 'admin',
        ));

        self::assertCount(2, $superAdminMenus);
        self::assertContains('admin.dashboard', array_column($superAdminMenus, 'key'));
        self::assertContains('admin.roles.index', array_column($superAdminMenus, 'route'));
        self::assertNotContains('admin.users.index', array_column($superAdminMenus, 'key'));
        self::assertNotContains('store.dashboard', array_column($menuService->visibleFor($superAdmin), 'route'));
    }

    public function test_visible_menu_data_includes_group_labels_and_icons(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Recording Gudang Umum', 'web'));
        $user->givePermissionTo(Permission::findOrCreate('recording_gu.penerimaan.read', 'web'));
        $menus = collect(app(MenuService::class)->visibleFor($user));

        self::assertTrue($menus->every(
            static fn (array $menu): bool => filled($menu['group_label']) && filled($menu['icon'])
        ));
        self::assertSame('Recording Gudang Umum', $menus->firstWhere('key', 'unit.penerimaan')['group_label']);
        self::assertSame('receipt', $menus->firstWhere('key', 'unit.penerimaan')['icon']);
    }

    public function test_admin_gu_and_recording_menus_follow_their_separate_permissions(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Admin Gudang Umum', 'web'));
        $admin->givePermissionTo(Permission::findOrCreate('admin_gu.permintaan_barang.read', 'web'));

        $recording = User::factory()->create();
        $recording->assignRole(Role::findOrCreate('Recording Gudang Umum', 'web'));
        $recording->givePermissionTo(Permission::findOrCreate('recording_gu.penerimaan.read', 'web'));

        $menuService = app(MenuService::class);
        $adminKeys = array_column($menuService->visibleFor($admin), 'key');
        $recordingKeys = array_column($menuService->visibleFor($recording), 'key');

        self::assertContains('unit.permintaan', $adminKeys);
        self::assertNotContains('unit.penerimaan', $adminKeys);
        self::assertContains('unit.penerimaan', $recordingKeys);
        self::assertNotContains('unit.permintaan', $recordingKeys);
    }

    public function test_legacy_unit_permissions_are_scoped_to_their_role(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Admin Gudang Umum', 'web'));
        $admin->givePermissionTo(Permission::findOrCreate('penerimaan.read', 'web'));

        $recording = User::factory()->create();
        $recording->assignRole(Role::findOrCreate('Recording Gudang Umum', 'web'));
        $recording->givePermissionTo(Permission::findOrCreate('penerimaan.read', 'web'));

        $menuService = app(MenuService::class);

        self::assertContains(
            'unit.reconcile.receipt',
            array_column($menuService->visibleFor($admin), 'key'),
        );
        self::assertNotContains(
            'unit.penerimaan',
            array_column($menuService->visibleFor($admin), 'key'),
        );
        self::assertContains(
            'unit.penerimaan',
            array_column($menuService->visibleFor($recording), 'key'),
        );
        self::assertNotContains(
            'unit.reconcile.receipt',
            array_column($menuService->visibleFor($recording), 'key'),
        );
    }
}
