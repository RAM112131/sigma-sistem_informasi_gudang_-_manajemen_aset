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
        $permissions = array_values(array_unique(array_merge(
            $permissions,
            ...array_map(
                static fn (string $permission): array => self::permissionAliases($permission),
                $permissions,
            ),
        )));

        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return $permissions !== []
                && collect($permissions)->every(
                    static fn (string $permission): bool => str_starts_with($permission, 'admin.'),
                )
                && $user->hasAnyPermission(...$permissions);
        }

        return $user->canAny($permissions);
    }

    /**
     * @return list<string>
     */
    public static function permissionAliases(string $permission): array
    {
        return match ($permission) {
            'barang.read' => [
                'barang.view',
                'barang.manage',
                'barang.import',
                'kategori.read',
                'satuan.read',
                'area.read',
            ],
            'kategori.read' => ['kategori.manage', 'kategori.create'],
            'satuan.read' => ['satuan.manage', 'satuan.create'],
            'store_stok.read' => ['store.view', 'store.read'],
            'store_penerimaan.read' => ['store.view', 'store.read', 'store.penerimaan'],
            'store_penerimaan.create' => ['store.create', 'store.penerimaan'],
            'store_pengeluaran.read' => ['store.distribusi'],
            'store_pengeluaran.create', 'store_pengeluaran.update' => ['store.distribusi'],
            'store_laporan.read' => ['store_laporan.export', 'laporan.read', 'laporan.view', 'laporan.export'],
            'area.create', 'area.manage' => ['divisi.manage'],
            'divisi.manage' => ['area.create', 'area.manage'],
            'stokunitbisnis.read' => ['stokunitbisnis.view', 'barang.read', 'barang.view'],
            'stokunitbisnis.create' => ['stok_awal.import'],
            'stok_opname.read' => ['stok_opname.input'],
            'penerimaan.read' => ['penerimaan.input'],
            'penerimaan.create' => ['penerimaan.input'],
            'pengeluaran.read' => ['pengeluaran.input'],
            'pengeluaran.create' => ['pengeluaran.input'],
            'retur.read' => ['retur.input'],
            'retur.create' => ['retur.input'],
            'laporan.read' => ['laporan.view'],
            default => [],
        };
    }
}
