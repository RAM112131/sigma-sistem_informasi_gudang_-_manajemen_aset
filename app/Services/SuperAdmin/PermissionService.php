<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\User;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final readonly class PermissionService
{
    public function __construct(
        private Router $router,
        private PermissionRegistrar $permissionRegistrar,
        private ActivityLogService $activityLogService,
    ) {}

    /**
     * @return array{created: list<string>, total: int}
     */
    public function synchronize(User $actor, ?string $ipAddress, ?string $userAgent): array
    {
        return DB::transaction(function () use ($actor, $ipAddress, $userAgent): array {
            $result = $this->synchronizeDefinitions();

            if ($result['created'] !== []) {
                $subject = Permission::query()
                    ->where('guard_name', 'web')
                    ->whereIn('name', $result['created'])
                    ->orderBy('id')
                    ->firstOrFail();

                $this->activityLogService->recordAccessChange(
                    $actor,
                    'SYNC_PERMISSIONS',
                    $subject,
                    ['permissions' => []],
                    ['permissions' => $result['created']],
                    $ipAddress,
                    $userAgent,
                    'Menyinkronkan permission dari middleware route.',
                );
            }

            return $result;
        });
    }

    /**
     * @return array{created: list<string>, total: int}
     */
    public function synchronizeDefinitions(): array
    {
        return DB::transaction(function (): array {
            $permissionNames = $this->routePermissionNames();
            $created = [];

            foreach ($permissionNames as $permissionName) {
                $permission = Permission::query()->firstOrCreate([
                    'name' => $permissionName,
                    'guard_name' => 'web',
                ]);

                if ($permission->wasRecentlyCreated) {
                    $created[] = $permissionName;
                }
            }

            $permissions = Permission::query()
                ->where('guard_name', 'web')
                ->get();

            Role::query()
                ->where('guard_name', 'web')
                ->whereIn('name', ['Super Admin', 'super_admin'])
                ->get()
                ->each(static fn (Role $role): mixed => $role->syncPermissions($permissions));

            $this->permissionRegistrar->forgetCachedPermissions();

            return [
                'created' => $created,
                'total' => count($permissionNames),
            ];
        });
    }

    /**
     * @return array<string, list<array{key: string, name: string, label: string, actions: list<string>}>>
     */
    public function groupedPermissions(): array
    {
        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get(['name']);
        $groups = [];

        foreach ($permissions as $permission) {
            $name = $permission->name;
            $separator = strrpos($name, '.');
            $module = $separator === false ? 'other' : substr($name, 0, $separator);
            $action = $separator === false ? $name : substr($name, $separator + 1);
            $groupName = str($module)->replace(['.', '_', '-'], ' ')->title()->toString();

            $groups[$groupName][] = [
                'key' => $name,
                'name' => $name,
                'label' => str($name)->replace(['.', '_', '-'], ' ')->title()->toString(),
                'actions' => $this->matrixActions($module, $action),
            ];
        }

        return $groups;
    }

    /**
     * @return list<string>
     */
    private function routePermissionNames(): array
    {
        $names = [];

        foreach ($this->router->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! preg_match('/(?:^|\\\\)PermissionOrRoleMiddleware:(.+)$/', $middleware, $matches)
                    && ! preg_match('/^(?:permission|access):(.+)$/', $middleware, $matches)) {
                    continue;
                }

                foreach (explode('|', $matches[1]) as $ability) {
                    $ability = trim($ability);

                    if ($ability !== '' && str_contains($ability, '.')) {
                        $names[] = $ability;
                    }
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function matrixActions(string $module, string $action): array
    {
        return match ($action) {
            'view', 'read' => ['view'],
            'create' => ['create'],
            'update', 'edit' => ['update'],
            'delete', 'destroy' => ['delete'],
            'manage' => in_array($module, ['user', 'role', 'gudang'], true)
                ? ['create', 'update', 'delete']
                : ['update', 'delete'],
            default => [],
        };
    }
}
