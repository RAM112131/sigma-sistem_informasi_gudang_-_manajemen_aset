<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * @var array<string, list<string>>
     */
    private const PERMISSIONS_TO_REMOVE = [
        'Admin Gudang Umum' => [
            'penerimaan.create',
            'pengeluaran.create',
        ],
        'admin_gudang_umum' => [
            'penerimaan.create',
            'pengeluaran.create',
        ],
        'Recording Gudang Umum' => [
            'area.create',
            'area.manage',
            'stok_opname.input',
            'stok_opname.read',
            'stok_opname.create',
            'stok_opname.update',
            'penerimaan.update',
            'pengeluaran.update',
            'pemindahan.read',
            'pemindahan.update',
            'laporan.view',
            'laporan.read',
        ],
        'recording_gudang_umum' => [
            'area.create',
            'area.manage',
            'stok_opname.input',
            'stok_opname.read',
            'stok_opname.create',
            'stok_opname.update',
            'penerimaan.update',
            'pengeluaran.update',
            'pemindahan.read',
            'pemindahan.update',
            'laporan.view',
            'laporan.read',
        ],
    ];

    public function up(): void
    {
        $this->updateRolePermissions(restore: false);
    }

    public function down(): void
    {
        $this->updateRolePermissions(restore: true);
    }

    private function updateRolePermissions(bool $restore): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $rolePivot = $columnNames['role_pivot_key'] ?? 'role_id';
        $permissionPivot = $columnNames['permission_pivot_key'] ?? 'permission_id';

        DB::transaction(function () use ($tableNames, $rolePivot, $permissionPivot, $restore): void {
            foreach (self::PERMISSIONS_TO_REMOVE as $roleName => $permissionNames) {
                $roleIds = DB::table($tableNames['roles'])
                    ->where('name', $roleName)
                    ->where('guard_name', 'web')
                    ->pluck('id');

                if ($roleIds->isEmpty()) {
                    continue;
                }

                $permissionIds = DB::table($tableNames['permissions'])
                    ->where('guard_name', 'web')
                    ->whereIn('name', $permissionNames)
                    ->pluck('id');

                if ($permissionIds->isEmpty()) {
                    continue;
                }

                $pivotQuery = DB::table($tableNames['role_has_permissions'])
                    ->whereIn($rolePivot, $roleIds)
                    ->whereIn($permissionPivot, $permissionIds);

                if (! $restore) {
                    $pivotQuery->delete();

                    continue;
                }

                $rows = [];
                foreach ($roleIds as $roleId) {
                    foreach ($permissionIds as $permissionId) {
                        $rows[] = [
                            $rolePivot => $roleId,
                            $permissionPivot => $permissionId,
                        ];
                    }
                }

                DB::table($tableNames['role_has_permissions'])->insertOrIgnore($rows);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
