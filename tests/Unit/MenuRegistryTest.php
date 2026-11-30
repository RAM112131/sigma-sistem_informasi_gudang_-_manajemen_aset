<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use App\Support\Navigation\MenuRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class MenuRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_role_permission_controls_visible_menu_and_first_destination(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('asset.read', 'web'));

        $registry = app(MenuRegistry::class);
        $menus = $registry->visibleFor($user);

        self::assertSame([], $menus);

        $user->givePermissionTo(Permission::findOrCreate('barang.read', 'web'));
        $menus = $registry->visibleFor($user);

        self::assertSame(['master.barang'], array_column($menus, 'key'));
        self::assertSame('master.barang.index', $registry->firstDashboardFor($user));

        $user->revokePermissionTo('barang.read');

        self::assertSame([], $registry->visibleFor($user));
        self::assertNull($registry->firstDashboardFor($user));
    }

    public function test_administration_menus_are_visible_only_to_super_admin_and_are_their_first_destination(): void
    {
        $user = User::factory()->create();
        $registry = app(MenuRegistry::class);

        self::assertSame([], array_values(array_filter(
            $registry->visibleFor($user),
            static fn (array $menu): bool => $menu['group'] === 'admin',
        )));

        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $adminMenus = array_values(array_filter(
            $registry->visibleFor($user),
            static fn (array $menu): bool => $menu['group'] === 'admin',
        ));

        self::assertCount(6, $adminMenus);
        self::assertSame('admin.dashboard', $registry->firstDashboardFor($user));
    }

    public function test_registered_menus_include_their_group_labels_and_icons(): void
    {
        $registry = app(MenuRegistry::class);
        $menus = collect($registry->all());

        self::assertTrue($menus->every(
            static fn (array $menu): bool => filled($menu['group_label']) && filled($menu['icon'])
        ));
        self::assertSame('Operasional Unit Bisnis', $menus->firstWhere('key', 'unit.penerimaan')['group_label']);
        self::assertSame('receipt', $menus->firstWhere('key', 'unit.penerimaan')['icon']);
    }
}
