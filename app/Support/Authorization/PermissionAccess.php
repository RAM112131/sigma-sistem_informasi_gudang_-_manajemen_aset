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

        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        $permissions = array_values(array_unique(is_array($permissions) ? $permissions : [$permissions]));

        return $permissions !== [] && $user->canAny($permissions);
    }
}
