<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;

final class PermissionAccess
{
    /**
     * Release-gate / approval permissions in PRD v0.7 that Super Admin never receives via automatic bypass.
     *
     * @var list<string>
     */
    public const array NO_SUPER_ADMIN_BYPASS_PERMISSIONS = [
        'svp.po.approve',
        'opname.adjust.approve',
        'penerimaan.without_po',
        'pengembalian.post',
    ];

    /** @param  string|list<string>  $permissions */
    public static function allows(?User $user, string|array $permissions): bool
    {
        if ($user === null) {
            return false;
        }

        $permissions = array_values(array_unique(is_array($permissions) ? $permissions : [$permissions]));
        if ($permissions === []) {
            return false;
        }

        $bypassablePermissions = array_values(array_diff($permissions, self::NO_SUPER_ADMIN_BYPASS_PERMISSIONS));

        if ($bypassablePermissions !== [] && $user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        return $user->canAny($permissions);
    }
}
