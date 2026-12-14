<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DivisiPeminta;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class DivisiPemintaPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function update(User $user, DivisiPeminta $divisi): bool
    {
        return PermissionAccess::allows($user, 'area.update')
            && $this->unitResolver->userCanAccessUnit($user, (int) $divisi->unit_bisnis_id);
    }

    public function toggle(User $user, DivisiPeminta $divisi): bool
    {
        return $this->update($user, $divisi);
    }

    public function delete(User $user, DivisiPeminta $divisi): bool
    {
        return PermissionAccess::allows($user, 'area.delete')
            && $this->unitResolver->userCanAccessUnit($user, (int) $divisi->unit_bisnis_id);
    }
}
