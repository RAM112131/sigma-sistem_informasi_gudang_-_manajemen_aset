<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;

final class PermissionAccess
{
    /** @param  string|list<string>  $permissions */
    public static function allows(?User $user, string|array $permissions): bool
    {
        if ($user === null) {
            return false;
        }

        $permissions = is_array($permissions) ? $permissions : [$permissions];

        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            $adminPermissions = array_values(array_filter(
                $permissions,
                static fn (string $permission): bool => str_starts_with($permission, 'admin.'),
            ));

            if ($adminPermissions === []) {
                return false;
            }

            $user->loadMissing('roles.permissions');

            return $user->roles
                ->flatMap(static fn ($role) => $role->permissions)
                ->contains(static fn ($permission): bool => $permission->guard_name === 'web'
                    && in_array($permission->name, $adminPermissions, true));
        }

        $permissions = array_values(array_unique(array_merge(
            $permissions,
            ...array_map(fn (string $permission): array => [
                ...self::permissionAliases($permission),
                ...self::legacyRoleAliases($user, $permission),
            ], $permissions),
        )));

        return $user->canAny($permissions);
    }

    /**
     * @return list<string>
     */
    private static function legacyRoleAliases(User $user, string $permission): array
    {
        $storeAliases = [
            'store_laporan.read' => ['laporan.read'],
            'store_laporan.export' => ['laporan.export'],
        ];
        $adminGudangUmumAliases = [
            'admin_gu.dashboard' => ['unit.admin.dashboard'],
            'admin_gu.laporan.read' => ['laporan.read'],
            'admin_gu.laporan.export' => ['laporan.export'],
            'admin_gu.stok_opname.read' => ['stok_opname.read', 'stok_opname.input'],
            'admin_gu.stok_opname.create' => ['stok_opname.create'],
            'admin_gu.stok_opname.update' => ['stok_opname.update'],
            'admin_gu.permintaan_barang.read' => ['permintaan_barang.read'],
            'admin_gu.permintaan_barang.create' => ['permintaan_barang.create'],
            'admin_gu.pemindahan.read' => ['pemindahan.read'],
            'admin_gu.rekonsiliasi_penerimaan.read' => ['penerimaan.read'],
            'admin_gu.rekonsiliasi_penerimaan.update' => ['penerimaan.update'],
            'admin_gu.rekonsiliasi_pengeluaran.read' => ['pengeluaran.read'],
            'admin_gu.rekonsiliasi_pengeluaran.update' => ['pengeluaran.update'],
            'admin_gu.stok.read' => ['stokunitbisnis.read', 'barang.read'],
            'admin_gu.stok.import' => ['stokunitbisnis.create', 'stok_awal.import'],
            'admin_gu.stok.export' => ['laporan.export'],
            'admin_gu.stok.update' => ['stokunitbisnis.update'],
            'admin_gu.stok.delete' => ['stokunitbisnis.delete'],
        ];
        $recordingGudangUmumAliases = [
            'recording_gu.dashboard' => ['unit.recording.dashboard'],
            'recording_gu.penerimaan.read' => ['penerimaan.read', 'penerimaan.input'],
            'recording_gu.penerimaan.create' => ['penerimaan.create', 'penerimaan.input'],
            'recording_gu.pengeluaran.read' => ['pengeluaran.read', 'pengeluaran.input'],
            'recording_gu.pengeluaran.create' => ['pengeluaran.create', 'pengeluaran.input'],
            'recording_gu.pemindahan.receive' => ['pemindahan.terima'],
            'recording_gu.retur.read' => ['retur.read', 'retur.input'],
            'recording_gu.retur.create' => ['retur.create', 'retur.input'],
            'recording_gu.stok.read' => ['stokunitbisnis.read', 'barang.read'],
        ];

        return [
            ...($user->hasAnyRole(['Admin Gudang Store', 'admin_gudang_store']) ? ($storeAliases[$permission] ?? []) : []),
            ...($user->hasAnyRole(['Admin Gudang Umum', 'admin_gudang_umum']) ? ($adminGudangUmumAliases[$permission] ?? []) : []),
            ...($user->hasAnyRole(['Recording Gudang Umum', 'recording_gudang_umum']) ? ($recordingGudangUmumAliases[$permission] ?? []) : []),
        ];
    }

    /**
     * @return list<string>
     */
    public static function permissionAliases(string $permission): array
    {
        return match ($permission) {
            'store_stok.read' => ['store.read'],
            'store_penerimaan.read' => ['store.read', 'store.penerimaan'],
            'store_penerimaan.create' => ['store.create', 'store.penerimaan'],
            'store_pengeluaran.read' => ['store.distribusi'],
            'store_pengeluaran.create', 'store_pengeluaran.update' => ['store.distribusi'],
            'store_laporan.read' => ['store_laporan.export'],
            'stokunitbisnis.create' => ['stok_awal.import'],
            'stok_opname.read' => ['stok_opname.input'],
            'penerimaan.read' => ['penerimaan.input'],
            'penerimaan.create' => ['penerimaan.input'],
            'pengeluaran.read' => ['pengeluaran.input'],
            'pengeluaran.create' => ['pengeluaran.input'],
            'retur.read' => ['retur.input'],
            'retur.create' => ['retur.input'],
            default => [],
        };
    }
}
