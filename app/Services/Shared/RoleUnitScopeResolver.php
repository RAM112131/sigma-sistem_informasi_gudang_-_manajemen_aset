<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\UnitBisnis;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

final class RoleUnitScopeResolver
{
    private const GLOBAL_ROLE_NAMES = ['Super Admin', 'super_admin'];

    private const ROLE_SCOPES = [
        'Admin Gudang Store' => 'store',
        'Admin Gudang Umum' => 'gudang_umum',
        'Recording Gudang Umum' => 'gudang_umum',
        'SVP' => 'gudang_umum',
    ];

    public function __construct(
        private readonly UnitBisnisContextResolver $unitBisnisContextResolver,
    ) {}

    public function isGlobalRole(string $roleName): bool
    {
        return in_array($roleName, self::GLOBAL_ROLE_NAMES, true);
    }

    public function allows(string $roleName, UnitBisnis $unit): bool
    {
        if ($this->isGlobalRole($roleName)) {
            return false;
        }

        $scope = self::ROLE_SCOPES[$roleName] ?? null;

        return $scope === null || $this->unitBisnisContextResolver->matchesScope($unit, $scope);
    }

    public function rolesForUnit(Collection $roles, UnitBisnis $unit): Collection
    {
        return $roles
            ->filter(fn (Role $role): bool => $this->allows($role->name, $unit))
            ->values();
    }
}
