<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Gudang;
use App\Models\User;
use Illuminate\Support\Collection;

final class GudangStoreService
{
    /**
     * @param  array<int, string>  $warehouseTypes
     * @param  array<int, string>  $permissions
     */
    public function resolveAssignedWarehouse(
        User $user,
        int|string|null $requestedId,
        array $warehouseTypes,
        array $permissions = [],
        int|string|null $fallbackId = null,
    ): Gudang {
        if ($permissions !== []) {
            abort_unless(
                collect($permissions)->contains(fn (string $permission): bool => $user->can($permission)),
                403,
            );
        }

        $assigned = $this->availableWarehouses($user, $warehouseTypes);

        $warehouse = null;
        if ($requestedId) {
            $warehouse = $assigned->firstWhere('id', (int) $requestedId);
            abort_unless($warehouse instanceof Gudang, 403, 'Gudang Store aktif tidak tersedia untuk akun Anda.');
        } elseif ($fallbackId && is_numeric($fallbackId)) {
            $warehouse = $assigned->firstWhere('id', (int) $fallbackId);
        }

        $warehouse ??= $assigned->first();

        abort_unless($warehouse instanceof Gudang, 403, 'Gudang Store aktif tidak tersedia untuk akun Anda.');

        return $warehouse;
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array{warehouse: Gudang, remember: bool}
     */
    public function resolveStockWarehouse(
        User $user,
        int|string|null $requestedId,
        array $permissions,
    ): array {
        abort_unless(
            collect($permissions)->contains(fn (string $permission): bool => $user->can($permission)),
            403,
        );

        $assigned = $this->availableWarehouses($user, ['holding', 'global_master', 'gudang_store']);
        $warehouse = $requestedId
            ? $assigned->firstWhere('id', (int) $requestedId)
            : null;
        $warehouse ??= $assigned->first();

        abort_unless($warehouse instanceof Gudang, 403, 'Gudang Store aktif tidak tersedia untuk akun Anda.');

        return [
            'warehouse' => $warehouse,
            'remember' => true,
        ];
    }

    /**
     * @param  array<int, string>  $warehouseTypes
     */
    private function availableWarehouses(User $user, array $warehouseTypes): Collection
    {
        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return Gudang::query()
                ->where('is_aktif', true)
                ->whereIn('jenis', $warehouseTypes)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'jenis', 'is_aktif']);
        }

        $user->loadMissing([
            'gudang' => static fn ($query) => $query->orderBy('gudangs.nama'),
        ]);

        return $user->gudang
            ->filter(static fn (Gudang $gudang): bool => (bool) $gudang->is_aktif
                && in_array($gudang->jenis, $warehouseTypes, true))
            ->sortBy('nama')
            ->values();
    }
}
