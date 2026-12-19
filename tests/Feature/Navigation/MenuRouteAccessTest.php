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
            ->mapWithKeys(static fn (array $menu): array => [
                $menu['key'] => [$menu['key'], $menu['route_name'], $menu['permissions']],
            ])
            ->all();
    }

    public function test_every_menu_points_to_a_registered_route(): void
    {
        foreach ((new MenuService)->definitions() as $menu) {
            $this->assertTrue(
                Route::has($menu['route_name']),
                "Menu [{$menu['key']}] references missing route [{$menu['route_name']}].",
            );
        }
    }

    public function test_guest_is_redirected_to_login_from_every_menu_route(): void
    {
        foreach ((new MenuService)->definitions() as $menu) {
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
    ): void {
        $this->createDefaultUnits();
        $user = $this->userWithMenuPermissions($menuKey, $permissions);

        $this->actingAs($user)
            ->get(route($routeName))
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
            $expectedKeys = $definitions->pluck('key')->all();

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
