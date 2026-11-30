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

    public function test_super_admin_sees_all_registered_menus(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $registry = app(MenuRegistry::class);

        self::assertCount(count($registry->all()), $registry->visibleFor($user));
        self::assertSame('admin.dashboard', $registry->firstDashboardFor($user));
    }
}
