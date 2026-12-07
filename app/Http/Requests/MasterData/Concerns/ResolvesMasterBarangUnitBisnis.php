<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData\Concerns;

use App\Models\User;

trait ResolvesMasterBarangUnitBisnis
{
    protected function isSuperAdminActor(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasAnyRole(['Super Admin', 'super_admin']);
    }

    /**
     * @return list<int>
     */
    protected function assignedUnitBisnisIds(): array
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return [];
        }

        return $user->unitBisnis()
            ->where('is_aktif', true)
            ->orderBy('unit_bisnis.id')
            ->pluck('unit_bisnis.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    protected function resolvedUnitBisnisIdsInput(): array
    {
        if (! $this->isSuperAdminActor()) {
            return $this->assignedUnitBisnisIds();
        }

        return array_values(array_unique(array_filter(
            array_map('intval', (array) $this->input('unit_bisnis_ids', [])),
            static fn (int $id): bool => $id > 0,
        )));
    }

    protected function unitBisnisRequiredMessage(): string
    {
        return $this->isSuperAdminActor()
            ? 'Super Admin wajib memilih minimal satu Unit Bisnis.'
            : 'Akun Anda belum terhubung ke Unit Bisnis aktif.';
    }
}
