<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\UnitBisnis;
use App\Models\User;

final class UnitBisnisContextResolver
{
    public function resolve(?User $user, string $scope = 'store', ?int $requestedUnitId = null): ?UnitBisnis
    {
        $isStore = $scope === 'store';

        if ($user instanceof User) {
            $assignedIds = $this->assignedUnitIds($user);
            $assigned = $assignedIds === []
                ? collect()
                : UnitBisnis::query()
                    ->whereIn('id', $assignedIds)
                    ->where('is_aktif', true)
                    ->orderBy('id')
                    ->get();

            $isGlobal = $user->hasAnyRole(['Super Admin', 'super_admin']);
            if ($requestedUnitId !== null) {
                if ($assigned->contains('id', $requestedUnitId)) {
                    return $assigned->firstWhere('id', $requestedUnitId);
                }

                if (! $isGlobal) {
                    return null;
                }
            }

            $matchedAssigned = $assigned->first(
                static fn (UnitBisnis $unit): bool => $isStore
                    ? str_contains(mb_strtolower($unit->nama), 'store')
                    : ! str_contains(mb_strtolower($unit->nama), 'store')
            );

            if ($matchedAssigned instanceof UnitBisnis) {
                return $matchedAssigned;
            }

            if (! $isGlobal) {
                return null;
            }
        }

        if ($requestedUnitId !== null) {
            $requested = UnitBisnis::query()
                ->whereKey($requestedUnitId)
                ->where('is_aktif', true)
                ->first();

            if ($requested instanceof UnitBisnis) {
                return $requested;
            }
        }

        $scopedDefault = UnitBisnis::query()
            ->where('is_aktif', true)
            ->when(
                $isStore,
                static fn ($query) => $query->whereRaw("LOWER(nama) LIKE '%store%'"),
                static fn ($query) => $query->whereRaw("LOWER(nama) NOT LIKE '%store%'"),
            )
            ->orderBy('id')
            ->first();

        if ($scopedDefault instanceof UnitBisnis) {
            return $scopedDefault;
        }

        return UnitBisnis::query()
            ->where('is_aktif', true)
            ->orderBy('id')
            ->first();
    }

    public function assignedUnitIds(User $user): array
    {
        $ids = is_array($user->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];

        return array_values(array_filter(
            array_unique(array_map(static fn (mixed $id): int => (int) $id, $ids)),
            static fn (int $id): bool => $id > 0,
        ));
    }

    public function userCanAccessUnit(User $user, int $unitBisnisId, bool $allowGlobalSuperAdmin = true): bool
    {
        if ($allowGlobalSuperAdmin && $user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        return in_array($unitBisnisId, $this->assignedUnitIds($user), true);
    }
}
