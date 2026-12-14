<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LokasiPenyimpanan;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class LokasiPenyimpananPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function update(User $user, LokasiPenyimpanan $lokasi): bool
    {
        return PermissionAccess::allows($user, [
            'store_stok.create',
            'admin_gu.stok.import',
            'admin_gu.stok.update',
        ]) && $this->unitResolver->userCanAccessUnit($user, (int) $lokasi->unit_bisnis_id);
    }

    public function toggle(User $user, LokasiPenyimpanan $lokasi): bool
    {
        return $this->update($user, $lokasi);
    }

    public function delete(User $user, LokasiPenyimpanan $lokasi): bool
    {
        return $this->update($user, $lokasi);
    }
}
