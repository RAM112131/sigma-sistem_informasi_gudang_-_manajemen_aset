<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Menu;
use App\Services\Shared\MenuService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $adminMenus = collect(app(MenuService::class)->definitions())
            ->where('group_key', 'admin')
            ->values();

        DB::transaction(function () use ($adminMenus): void {
            Menu::query()->where('key', 'admin.gudang')->delete();

            foreach ($adminMenus as $definition) {
                $permissions = $definition['permissions'];
                $navigationPermission = $definition['navigation_permission'];
                unset($definition['permissions'], $definition['navigation_permission']);
                $definition['required_roles'] = null;

                $menu = Menu::query()->updateOrCreate(
                    ['key' => $definition['key']],
                    $definition,
                );

                foreach ($permissions as $permissionName) {
                    $menu->permissionDefinitions()->updateOrCreate(
                        [
                            'permission_name' => $permissionName,
                            'guard_name' => 'web',
                        ],
                        [
                            'is_navigation' => $permissionName === $navigationPermission,
                        ],
                    );
                }

                $menu->permissionDefinitions()
                    ->where('guard_name', 'web')
                    ->whereNotIn('permission_name', $permissions)
                    ->delete();
            }
        });
    }
}
