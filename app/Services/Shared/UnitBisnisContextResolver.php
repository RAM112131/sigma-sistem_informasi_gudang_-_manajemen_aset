<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class UnitBisnisContextResolver
{
    public function resolve(?User $user, string $scope = 'store', ?int $requestedUnitId = null): ?UnitBisnis
    {
        $isStore = $scope === 'store';

        if ($user instanceof User) {
            $roleUnitIds = Schema::hasColumn('model_has_roles', 'unit_bisnis_id')
                ? DB::table('model_has_roles')
                    ->where('model_type', $user->getMorphClass())
                    ->where('model_id', $user->getKey())
                    ->whereNotNull('unit_bisnis_id')
                    ->pluck('unit_bisnis_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                : collect();

            $user->loadMissing(['unitBisnis' => static fn ($query) => $query
                ->where('is_aktif', true)
                ->orderBy('unit_bisnis.id')]);

            $assigned = $user->unitBisnis;

            if ($roleUnitIds->isNotEmpty()) {
                $roleUnits = UnitBisnis::query()
                    ->whereIn('id', $roleUnitIds->all())
                    ->where('is_aktif', true)
                    ->orderBy('id')
                    ->get();
                $assigned = $roleUnits->merge($assigned)->unique('id')->values();
            }

            if ($requestedUnitId !== null && $assigned->contains('id', $requestedUnitId)) {
                return $assigned->firstWhere('id', $requestedUnitId);
            }

            $matchedAssigned = $assigned->first(
                fn (UnitBisnis $unit): bool => $this->matchesScope($unit, $scope)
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

    public function matchesScope(UnitBisnis $unit, string $scope): bool
    {
        $isStoreUnit = str_contains(mb_strtolower($unit->nama), 'store');

        return $scope === 'store' ? $isStoreUnit : ! $isStoreUnit;
    }

    
    public function assignedUnitIds(User $user): array
    {
        $ids = [];

        if (Schema::hasColumn('model_has_roles', 'unit_bisnis_id')) {
            $ids = DB::table('model_has_roles')
                ->where('model_type', $user->getMorphClass())
                ->where('model_id', $user->getKey())
                ->whereNotNull('unit_bisnis_id')
                ->pluck('unit_bisnis_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        if ($ids === []) {
            $user->loadMissing('unitBisnis:id');
            $ids = $user->unitBisnis
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return $ids;
    }

    public function userCanAccessUnit(User $user, int $unitBisnisId, bool $allowGlobalSuperAdmin = true): bool
    {
        if ($allowGlobalSuperAdmin && $user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        return in_array($unitBisnisId, $this->assignedUnitIds($user), true);
    }
}
