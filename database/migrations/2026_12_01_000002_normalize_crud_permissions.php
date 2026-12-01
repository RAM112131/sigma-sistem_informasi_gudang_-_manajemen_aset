<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // A legacy manage grant represents the full CRUD permission set.
    /**
     * @var array<string, list<string>>
     */
    private const MANAGE_PERMISSION_MAP = [
        'barang.manage' => ['barang.create', 'barang.read', 'barang.update', 'barang.delete'],
        'kategori.manage' => ['kategori.create', 'kategori.read', 'kategori.update', 'kategori.delete'],
        'satuan.manage' => ['satuan.create', 'satuan.read', 'satuan.update', 'satuan.delete'],
        'area.manage' => ['area.create', 'area.read', 'area.update', 'area.delete'],
        'divisi.manage' => ['area.create', 'area.read', 'area.update', 'area.delete'],
    ];

    /**
     * @var array<string, string>
     */
    private const LEGACY_ACTION_MAP = [
        'buat' => 'create',
        'view' => 'read',
        'lihat' => 'read',
        'index' => 'read',
        'show' => 'read',
        'edit' => 'update',
        'destroy' => 'delete',
    ];

    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $permissionPivot = $columnNames['permission_pivot_key'] ?? 'permission_id';
        $rolePivot = $columnNames['role_pivot_key'] ?? 'role_id';

        DB::transaction(function () use ($tableNames, $permissionPivot, $rolePivot): void {
            $legacyPermissions = DB::table($tableNames['permissions'])
                ->where('guard_name', 'web')
                ->get(['id', 'name', 'guard_name']);

            foreach ($legacyPermissions as $legacyPermission) {
                $targetNames = $this->targetNames($legacyPermission->name);

                if ($targetNames === []) {
                    continue;
                }

                $targetIds = [];
                foreach ($targetNames as $targetName) {
                    DB::table($tableNames['permissions'])->insertOrIgnore([
                        'name' => $targetName,
                        'guard_name' => $legacyPermission->guard_name,
                    ]);

                    $targetId = DB::table($tableNames['permissions'])
                        ->where('name', $targetName)
                        ->where('guard_name', $legacyPermission->guard_name)
                        ->value('id');

                    if (! is_int($targetId) && ! is_string($targetId)) {
                        throw new RuntimeException("Gagal membentuk permission kanonis: {$targetName}");
                    }

                    $targetIds[] = $targetId;
                }

                $this->mergeRoleAssignments(
                    $tableNames['role_has_permissions'],
                    $rolePivot,
                    $permissionPivot,
                    $legacyPermission->id,
                    $targetIds,
                );
                $this->mergeUserAssignments(
                    $tableNames['model_has_permissions'],
                    $permissionPivot,
                    $legacyPermission->id,
                    $targetIds,
                );
                $this->mergeMenuDefinitions(
                    $legacyPermission->name,
                    $legacyPermission->guard_name,
                    $targetNames,
                );

                DB::table($tableNames['permissions'])
                    ->where('id', $legacyPermission->id)
                    ->delete();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Splitting a broad permission into independently assignable CRUD grants
        // cannot be reversed safely without potentially restoring excessive access.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return list<string>
     */
    private function targetNames(string $name): array
    {
        if (isset(self::MANAGE_PERMISSION_MAP[$name])) {
            return self::MANAGE_PERMISSION_MAP[$name];
        }

        $separator = strrpos($name, '.');
        if ($separator === false) {
            return [];
        }

        $module = substr($name, 0, $separator);
        $action = substr($name, $separator + 1);

        if ($action === 'manage') {
            throw new RuntimeException("Permission manage belum memiliki pemetaan CRUD: {$name}");
        }

        return isset(self::LEGACY_ACTION_MAP[$action])
            ? ["{$module}.".self::LEGACY_ACTION_MAP[$action]]
            : [];
    }

    /**
     * @param  list<int|string>  $targetIds
     */
    private function mergeRoleAssignments(
        string $table,
        string $rolePivot,
        string $permissionPivot,
        int|string $sourceId,
        array $targetIds,
    ): void {
        $assignments = DB::table($table)->where($permissionPivot, $sourceId)->get();

        foreach ($assignments as $assignment) {
            foreach ($targetIds as $targetId) {
                DB::table($table)->insertOrIgnore([
                    $rolePivot => $assignment->{$rolePivot},
                    $permissionPivot => $targetId,
                ]);
            }
        }

        DB::table($table)->where($permissionPivot, $sourceId)->delete();
    }

    /**
     * @param  list<int|string>  $targetIds
     */
    private function mergeUserAssignments(
        string $table,
        string $permissionPivot,
        int|string $sourceId,
        array $targetIds,
    ): void {
        if (! Schema::hasTable($table)) {
            return;
        }

        $assignments = DB::table($table)->where($permissionPivot, $sourceId)->get();

        foreach ($assignments as $assignment) {
            $values = (array) $assignment;
            unset($values['id']);

            foreach ($targetIds as $targetId) {
                $values[$permissionPivot] = $targetId;
                DB::table($table)->insertOrIgnore($values);
            }
        }

        DB::table($table)->where($permissionPivot, $sourceId)->delete();
    }

    /**
     * @param  list<string>  $targetNames
     */
    private function mergeMenuDefinitions(string $sourceName, string $guardName, array $targetNames): void
    {
        if (! Schema::hasTable('menu_permissions')) {
            return;
        }

        $definitions = DB::table('menu_permissions')
            ->where('permission_name', $sourceName)
            ->where('guard_name', $guardName)
            ->get();

        foreach ($definitions as $definition) {
            $navigationTarget = collect($targetNames)->first(
                static fn (string $targetName): bool => str_ends_with($targetName, '.read'),
            ) ?? $targetNames[0];

            foreach ($targetNames as $targetName) {
                $isNavigation = $definition->is_navigation
                    && $targetName === $navigationTarget;

                $existing = DB::table('menu_permissions')
                    ->where('menu_id', $definition->menu_id)
                    ->where('permission_name', $targetName)
                    ->where('guard_name', $guardName)
                    ->first();

                if ($existing !== null) {
                    if ($isNavigation && ! $existing->is_navigation) {
                        DB::table('menu_permissions')
                            ->where('id', $existing->id)
                            ->update(['is_navigation' => true]);
                    }

                    continue;
                }

                DB::table('menu_permissions')->insert([
                    'menu_id' => $definition->menu_id,
                    'permission_name' => $targetName,
                    'guard_name' => $guardName,
                    'is_navigation' => $isNavigation,
                ]);
            }

            DB::table('menu_permissions')->where('id', $definition->id)->delete();
        }
    }
};
