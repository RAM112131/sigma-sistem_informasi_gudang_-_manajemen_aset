<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;

final class PermissionAccess
{
    /**
     * Check a capability while retaining compatibility for role-only legacy
     * accounts. Once an account has any explicit permission, that matrix is
     * authoritative and the legacy role fallback is disabled.
     *
     * @param  string|list<string>  $permissions
     */
    public static function allows(?User $user, string|array $permissions): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        $permissions = is_array($permissions) ? $permissions : [$permissions];

        if ($user->canAny($permissions)) {
            return true;
        }

        if ($user->getAllPermissions()->isNotEmpty()) {
            return false;
        }

        return match (true) {
            self::containsPrefix($permissions, ['store_', 'store.']) => $user->hasAnyRole(['Admin Gudang Store', 'admin_gudang_store']),
            self::containsPrefix($permissions, [
                'penerimaan.',
                'pengeluaran.',
                'retur.',
                'pemindahan.',
                'stokunitbisnis.',
                'stok_awal.',
                'permintaan_barang.',
                'stok_opname.',
                'laporan.',
            ]) => $user->hasAnyRole([
                'Admin Gudang Umum',
                'admin_gudang_umum',
                'Recording Gudang Umum',
                'recording_gudang_umum',
            ]),
            self::containsPrefix($permissions, ['barang.', 'kategori.', 'satuan.', 'area.', 'divisi.']) => $user->hasAnyRole([
                'Admin Gudang Store',
                'admin_gudang_store',
                'Admin Gudang Umum',
                'admin_gudang_umum',
                'Recording Gudang Umum',
                'recording_gudang_umum',
            ]),
            default => false,
        };
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $prefixes
     */
    private static function containsPrefix(array $permissions, array $prefixes): bool
    {
        foreach ($permissions as $permission) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($permission, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }
}
