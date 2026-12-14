<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\User;
use App\Services\Shared\MenuService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final readonly class PermissionService
{
    public function __construct(
        private MenuService $menuService,
        private PermissionRegistrar $permissionRegistrar,
        private ActivityLogService $activityLogService,
    ) {}

    /**
     * @return array{created: list<string>, total: int, assigned_to_super_admin: int}
     */
    public function synchronizeDefinitions(
        ?User $actor = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($actor, $ipAddress, $userAgent): array {
            $created = [];
            $discoveredPermissions = $this->discoveredPermissionNames();

            foreach ($discoveredPermissions as $name) {
                $permission = Permission::query()->firstOrCreate([
                    'name' => $name,
                    'guard_name' => 'web',
                ]);

                if ($permission->wasRecentlyCreated) {
                    $created[] = $name;
                }
            }

            $assignedToSuperAdmin = Role::query()
                ->where('guard_name', 'web')
                ->whereIn('name', ['Super Admin', 'super_admin'])
                ->withCount('permissions')
                ->get()
                ->sum('permissions_count');

            $this->permissionRegistrar->forgetCachedPermissions();

            if ($actor !== null && $discoveredPermissions !== []) {
                $auditSubject = Permission::query()
                    ->where('name', $created[0] ?? $discoveredPermissions[0])
                    ->where('guard_name', 'web')
                    ->firstOrFail();

                $this->activityLogService->recordAccessChange(
                    $actor,
                    'SYNC_PERMISSIONS',
                    $auditSubject,
                    [],
                    [
                        'permissions' => $created,
                        'created_count' => count($created),
                        'discovered_count' => count($discoveredPermissions),
                    ],
                    $ipAddress,
                    $userAgent,
                    $created === []
                        ? 'Memeriksa sinkronisasi permission; tidak ada permission baru.'
                        : 'Menyinkronkan permission yang terhubung ke data menu.',
                );
            }

            return [
                'created' => $created,
                'total' => count($discoveredPermissions),
                'assigned_to_super_admin' => (int) $assignedToSuperAdmin,
            ];
        });
    }

    /**
     * @return list<string>
     */
    public function discoveredPermissionNames(): array
    {
        return collect([
            ...$this->menuService->permissionNames(),
            'opname.adjust.approve',
            'penerimaan.without_po',
            'pengembalian.post',
            'periode.reopen',
        ])
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<string, array{label: string, navigation_group: ?string, permissions: list<array{id: int|string|null, name: string, action: string, action_label: string, action_group: string, roles_count: int, users_count: int, discovered: bool, exists: bool}>}>
     */
    public function groupedPermissions(): array
    {
        $discoveredNames = $this->discoveredPermissionNames();
        $discoveredLookup = array_fill_keys($discoveredNames, true);
        $storedPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->withCount([
                'roles',
                'users',
            ])
            ->get(['id', 'name', 'guard_name'])
            ->keyBy('name');
        $menuModules = $this->menuService->moduleMetadata();
        $names = array_values(array_unique(array_merge(
            $discoveredNames,
            $storedPermissions->keys()->all(),
        )));
        sort($names, SORT_STRING);
        $groups = [];

        foreach ($names as $name) {
            [$module, $action] = $this->splitPermission($name);
            if (in_array($module, ['admin.gudang', 'admin.permissions'], true)) {
                continue;
            }
            $menu = $menuModules[$module] ?? null;
            $permission = $storedPermissions->get($name);
            $moduleLabels = [
                'admin.unit-bisnis' => 'Unit Bisnis',
                'barang' => 'Master Barang',
                'kategori' => 'Kategori Barang',
                'satuan' => 'Satuan Barang',
                'area' => 'User Peminta / Area',
                'supplier' => 'Supplier',
                'opname.adjust' => 'Release Gate: Persetujuan Opname',
                'penerimaan' => 'Release Gate: Penerimaan Tanpa PO',
                'pengembalian' => 'Release Gate: Posting Pengembalian Sisa',
                'periode' => 'Kontrol Periode Stok',
                'svp' => 'SVP Dashboard',
                'svp_po' => 'SVP Approval PO GU',
            ];
            $groups[$module] ??= [
                'label' => $moduleLabels[$module] ?? $menu['label'] ?? Str::of($module)->replace(['.', '_', '-'], ' ')->title()->toString(),
                'navigation_group' => $menu['group_label'] ?? null,
                'permissions' => [],
            ];
            $groups[$module]['permissions'][] = [
                'id' => $permission?->getKey(),
                'name' => $name,
                'action' => $action,
                'action_label' => $this->actionLabel($action),
                'action_group' => $this->actionGroup($action),
                'roles_count' => (int) ($permission?->roles_count ?? 0),
                'users_count' => (int) ($permission?->users_count ?? 0),
                'discovered' => isset($discoveredLookup[$name]),
                'exists' => $permission !== null,
            ];
        }

        ksort($groups, SORT_STRING);

        return $groups;
    }

    /**
     * @return array{string, string}
     */
    private function splitPermission(string $name): array
    {
        $separator = strrpos($name, '.');

        if ($separator === false) {
            return ['lainnya', $name];
        }

        return [substr($name, 0, $separator), substr($name, $separator + 1)];
    }

    private function actionLabel(string $action): string
    {
        return match (mb_strtolower($action)) {
            'create' => 'Buat',
            'read' => 'Lihat',
            'update' => 'Ubah',
            'delete' => 'Hapus',
            'import' => 'Impor',
            'export' => 'Ekspor',
            'approve' => 'Setujui',
            'reject' => 'Tolak',
            'print' => 'Cetak',
            'restore' => 'Pulihkan',
            'verify' => 'Verifikasi',
            default => Str::of($action)->replace(['_', '-'], ' ')->title()->toString(),
        };
    }

    private function actionGroup(string $action): string
    {
        return match (mb_strtolower($action)) {
            'create', 'buat', 'input', 'import', 'penerimaan' => 'create',
            'read', 'view', 'lihat', 'index', 'show', 'dashboard', 'export', 'print', 'cetak' => 'read',
            'delete', 'destroy', 'hapus' => 'delete',
            default => 'update',
        };
    }
}
