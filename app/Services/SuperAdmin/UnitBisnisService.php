<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

final readonly class UnitBisnisService
{
    public function __construct(
        private ActivityLogService $activityLogService,
        private ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));

        $query = UnitBisnis::query()
            ->select(['id', 'kode', 'nama', 'jenis', 'alamat', 'keterangan', 'is_aktif', 'updated_at'])
            ->withCount('users')
            ->when($status === 'active', static fn (Builder $query): Builder => $query->where('is_aktif', true))
            ->when($status === 'inactive', static fn (Builder $query): Builder => $query->where('is_aktif', false));

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))->apply($query, 'unit_bisnis', $search);
        }

        return $query
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString();
    }

    public function formData(?UnitBisnis $unitBisnis = null): array
    {
        $assignedUserIds = $unitBisnis !== null
            ? DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('unit_bisnis_id', $unitBisnis->id)
                ->distinct()
                ->pluck('model_id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
            : [];

        $users = User::query()
            ->select(['id', 'name', 'username', 'is_aktif'])
            ->with('roles:id,name,guard_name')
            ->where('is_aktif', true)
            ->orderBy('name')
            ->get();

        return [
            'unitBisnis' => $unitBisnis,
            'users' => $users,
            'assignedUserIds' => $assignedUserIds,
        ];
    }

    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): UnitBisnis {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): UnitBisnis {
            $unitBisnis = UnitBisnis::query()->create([
                'kode' => strtoupper(trim((string) $attributes['kode'])),
                'nama' => trim((string) $attributes['nama']),
                'jenis' => (string) ($attributes['jenis'] ?? 'gudang_umum'),
                'alamat' => isset($attributes['alamat']) ? trim((string) $attributes['alamat']) : null,
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) : null,
                'is_aktif' => (bool) $attributes['is_aktif'],
            ]);

            $userIds = array_values(array_unique(array_map('intval', $attributes['user_ids'] ?? [])));
            $this->syncUnitUsers($unitBisnis, $userIds);

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_UNIT_BISNIS',
                $unitBisnis,
                [],
                [
                    'kode' => $unitBisnis->kode,
                    'nama' => $unitBisnis->nama,
                    'jenis' => $unitBisnis->jenis,
                    'is_aktif' => $unitBisnis->is_aktif,
                    'user_ids' => $userIds,
                ],
                $ipAddress,
                $userAgent,
                "Menambahkan unit bisnis {$unitBisnis->nama}.",
            );

            return $unitBisnis;
        });
    }

    public function update(
        UnitBisnis $unitBisnis,
        array $attributes,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): UnitBisnis {
        return DB::transaction(function () use ($unitBisnis, $attributes, $actor, $ipAddress, $userAgent): UnitBisnis {
            $beforeUserIds = DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('unit_bisnis_id', $unitBisnis->id)
                ->distinct()
                ->pluck('model_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $before = [
                'kode' => $unitBisnis->kode,
                'nama' => $unitBisnis->nama,
                'jenis' => $unitBisnis->jenis,
                'is_aktif' => $unitBisnis->is_aktif,
                'user_ids' => $beforeUserIds,
            ];

            $unitBisnis->update([
                'kode' => strtoupper(trim((string) $attributes['kode'])),
                'nama' => trim((string) $attributes['nama']),
                'jenis' => (string) ($attributes['jenis'] ?? $unitBisnis->jenis ?? 'gudang_umum'),
                'alamat' => isset($attributes['alamat']) ? trim((string) $attributes['alamat']) : null,
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) : null,
                'is_aktif' => (bool) $attributes['is_aktif'],
            ]);

            $userIds = array_values(array_unique(array_map('intval', $attributes['user_ids'] ?? [])));
            $this->syncUnitUsers($unitBisnis, $userIds);

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_UNIT_BISNIS',
                $unitBisnis,
                $before,
                [
                    'kode' => $unitBisnis->kode,
                    'nama' => $unitBisnis->nama,
                    'jenis' => $unitBisnis->jenis,
                    'is_aktif' => $unitBisnis->is_aktif,
                    'user_ids' => $userIds,
                ],
                $ipAddress,
                $userAgent,
                "Memperbarui unit bisnis {$unitBisnis->nama}.",
            );

            return $unitBisnis;
        });
    }

    public function delete(
        UnitBisnis $unitBisnis,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): string {
        return DB::transaction(function () use ($unitBisnis, $actor, $ipAddress, $userAgent): string {
            $hasAssignedUsers = DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('unit_bisnis_id', $unitBisnis->id)
                ->exists();

            if ($hasAssignedUsers) {
                throw ValidationException::withMessages([
                    'unit_bisnis' => 'Unit bisnis masih memiliki pengguna yang ditempatkan. Lepaskan penempatan pengguna terlebih dahulu atau nonaktifkan unit bisnis.',
                ]);
            }

            $name = $unitBisnis->nama;
            $before = [
                'kode' => $unitBisnis->kode,
                'nama' => $unitBisnis->nama,
                'is_aktif' => $unitBisnis->is_aktif,
            ];

            $unitBisnis->delete();

            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_UNIT_BISNIS',
                $unitBisnis,
                $before,
                [],
                $ipAddress,
                $userAgent,
                "Menghapus unit bisnis {$name}.",
            );

            return $name;
        });
    }

    /**
     * Update unit_bisnis_id on existing role assignments in model_has_roles
     * without stripping or duplicating the user's assigned Spatie roles.
     *
     * @param  array<int, int>  $userIds
     */
    private function syncUnitUsers(UnitBisnis $unitBisnis, array $userIds): void
    {
        $unassignQuery = DB::table('model_has_roles')
            ->where('model_type', User::class)
            ->where('unit_bisnis_id', $unitBisnis->id);

        if ($userIds !== []) {
            $unassignQuery->whereNotIn('model_id', $userIds);
        }

        $unassignQuery->update(['unit_bisnis_id' => null]);

        if ($userIds !== []) {
            $usersWithRoles = DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->whereIn('model_id', $userIds)
                ->distinct()
                ->pluck('model_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $usersWithoutRoles = array_values(array_diff($userIds, $usersWithRoles));
            if ($usersWithoutRoles !== []) {
                throw ValidationException::withMessages([
                    'user_ids' => 'Pengguna yang dipilih harus memiliki role terlebih dahulu sebelum ditempatkan ke unit bisnis.',
                ]);
            }

            DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->whereIn('model_id', $userIds)
                ->update(['unit_bisnis_id' => $unitBisnis->id]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
