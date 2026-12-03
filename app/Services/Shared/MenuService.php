<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\Menu;
use App\Models\MenuPermission;
use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Database\Eloquent\Collection;

final class MenuService
{
    /**
     * @return array<int, array{key: string, label: string, route: string, permission: string, group: string, group_label: string, icon: string}>
     */
    public function visibleFor(User $user): array
    {
        $user->loadMissing(['permissions', 'roles.permissions']);
        $isSuperAdmin = $user->hasAnyRole(['Super Admin', 'super_admin']);

        return $this->activeMenus()
            ->filter(function (Menu $menu) use ($user, $isSuperAdmin): bool {
                if ($menu->key === 'admin.gudang') {
                    return false;
                }

                if (! $isSuperAdmin
                    && is_array($menu->required_roles)
                    && $menu->required_roles !== []
                    && ! $user->hasAnyRole($menu->required_roles)) {
                    return false;
                }

                $navigationPermission = $menu->permissionDefinitions->first(
                    static fn (MenuPermission $permission): bool => $permission->is_navigation
                        && $permission->guard_name === 'web',
                );

                $menuPermissions = $menu->permissionDefinitions
                    ->where('guard_name', 'web')
                    ->pluck('permission_name')
                    ->values()
                    ->all();

                return $navigationPermission !== null
                    && ($isSuperAdmin
                        || ($menuPermissions !== [] && PermissionAccess::allows($user, $menuPermissions)));
            })
            ->map(function (Menu $menu): array {
                $navigationPermission = $menu->permissionDefinitions->first(
                    static fn (MenuPermission $permission): bool => $permission->is_navigation
                        && $permission->guard_name === 'web',
                );
                abort_unless($navigationPermission !== null, 500);

                return [
                    'key' => $menu->key,
                    'label' => $menu->label,
                    'route' => $menu->route_name,
                    'permission' => $navigationPermission->permission_name,
                    'group' => $menu->group_key,
                    'group_label' => $menu->group_label,
                    'icon' => $menu->icon,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return $this->allMenus()
            ->flatMap(static fn (Menu $menu) => $menu->permissionDefinitions
                ->where('guard_name', 'web')
                ->pluck('permission_name'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<string, array{label: string, group_label: string}>
     */
    public function moduleMetadata(): array
    {
        $metadata = [];

        foreach ($this->allMenus() as $menu) {
            $metadata[$menu->module_key] ??= [
                'label' => $menu->label,
                'group_label' => $menu->group_label,
            ];
        }

        return $metadata;
    }

    public function firstDashboardFor(User $user): ?string
    {
        $menus = collect($this->visibleFor($user))->keyBy('key');
        $preferredKeys = $user->hasAnyRole(['Super Admin', 'super_admin'])
            ? ['admin.dashboard']
            : ['store.dashboard', 'unit.recording.dashboard', 'unit.admin.dashboard'];

        foreach ($preferredKeys as $key) {
            if (isset($menus[$key])) {
                return $menus[$key]['route'];
            }
        }

        return $menus->first()['route'] ?? null;
    }

    /**
     * @return Collection<int, Menu>
     */
    private function activeMenus(): Collection
    {
        return Menu::query()
            ->where('is_active', true)
            ->with('permissionDefinitions:id,menu_id,permission_name,guard_name,is_navigation')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Menu>
     */
    private function allMenus(): Collection
    {
        return Menu::query()
            ->with('permissionDefinitions:id,menu_id,permission_name,guard_name,is_navigation')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
