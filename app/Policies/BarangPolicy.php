<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Barang;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class BarangPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function update(User $user, Barang $barang): bool
    {
        return $this->canManageRegisteredBarang($user, $barang, 'barang.update');
    }

    public function toggle(User $user, Barang $barang): bool
    {
        return $this->canManageRegisteredBarang($user, $barang, 'barang.update');
    }

    public function delete(User $user, Barang $barang): bool
    {
        if (! PermissionAccess::allows($user, 'barang.delete')) {
            return false;
        }

        if ($this->isSuperAdmin($user)) {
            return true;
        }

        $unitIds = $this->assignedActiveUnitIds($user);

        if ($unitIds === []) {
            return false;
        }

        $registeredUnitIds = $barang->stoks()
            ->pluck('unit_bisnis_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->all();

        if ($registeredUnitIds === [] || array_diff($registeredUnitIds, $unitIds) !== []) {
            return false;
        }

        return $barang->stoks()
            ->whereIn('unit_bisnis_id', $unitIds)
            ->where('is_aktif', true)
            ->exists();
    }

    private function canManageRegisteredBarang(User $user, Barang $barang, string $permission): bool
    {
        if (! PermissionAccess::allows($user, $permission)) {
            return false;
        }

        if ($this->isSuperAdmin($user)) {
            return true;
        }

        $unitIds = $this->assignedActiveUnitIds($user);

        if ($unitIds === []) {
            return false;
        }

        return $barang->stoks()
            ->whereIn('unit_bisnis_id', $unitIds)
            ->where('is_aktif', true)
            ->exists();
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'super_admin']);
    }

    /**
     * @return list<int>
     */
    private function assignedActiveUnitIds(User $user): array
    {
        return UnitBisnis::query()
            ->whereIn('id', $this->unitResolver->assignedUnitIds($user))
            ->where('is_aktif', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }
}
