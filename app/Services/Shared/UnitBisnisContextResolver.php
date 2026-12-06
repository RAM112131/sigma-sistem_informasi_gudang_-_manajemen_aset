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
            $user->loadMissing(['unitBisnis' => static fn ($query) => $query
                ->where('is_aktif', true)
                ->orderBy('unit_bisnis.id')]);

            $assigned = $user->unitBisnis;

            if ($requestedUnitId !== null && $assigned->contains('id', $requestedUnitId)) {
                return $assigned->firstWhere('id', $requestedUnitId);
            }

            $matchedAssigned = $assigned->first(
                static fn (UnitBisnis $unit): bool => $isStore
                    ? str_contains(mb_strtolower($unit->nama), 'store')
                    : ! str_contains(mb_strtolower($unit->nama), 'store')
            );

            if ($matchedAssigned instanceof UnitBisnis) {
                return $matchedAssigned;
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
}
