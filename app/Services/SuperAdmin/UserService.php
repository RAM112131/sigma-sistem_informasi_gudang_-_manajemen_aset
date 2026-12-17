<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final readonly class UserService
{
    private const SUPER_ADMIN_ROLE_NAMES = ['Super Admin', 'super_admin'];

    public function __construct(
        private ActivityLogService $activityLogService,
        private PermissionRegistrar $permissionRegistrar,
        private SemanticSearchService $semanticSearch,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $userColumns = ['id', 'name', 'username', 'is_aktif', 'created_at'];

        if (Schema::hasColumn('users', 'unit_bisnis_ids')) {
            $userColumns[] = 'unit_bisnis_ids';
        }

        if (Schema::hasColumn('users', 'recording_scopes')) {
            $userColumns[] = 'recording_scopes';
        }

        $query = $this->semanticSearch->apply(
            User::query()
                ->select($userColumns)
                ->with(['roles:id,name,guard_name', 'unitBisnis:id,kode,nama']),
            'users',
            $search,
        );

        $paginator = $query
            ->when($filters['role'] ?? null, static fn (Builder $query, string $role): Builder => $query
                ->whereHas('roles', static fn (Builder $roles): Builder => $roles->where('roles.name', $role)))
            ->when(($filters['status'] ?? '') !== '', static fn (Builder $query): Builder => $query
                ->where('is_aktif', $filters['status'] === 'active'))
            ->orderBy('name')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();

        $allUnitIds = $paginator->getCollection()
            ->flatMap(static function (User $user): array {
                $jsonIds = is_array($user->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];
                $pivotIds = $user->unitBisnis
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                return array_merge($jsonIds, $pivotIds);
            })
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        $unitsById = $allUnitIds->isEmpty()
            ? collect()
            : UnitBisnis::query()
                ->whereIn('id', $allUnitIds->all())
                ->where('is_aktif', true)
                ->get(['id', 'kode', 'nama'])
                ->keyBy('id');

        $paginator->getCollection()->transform(static function (User $user) use ($unitsById): User {
            $isGlobal = $user->hasAnyRole(self::SUPER_ADMIN_ROLE_NAMES);
            $unitIds = is_array($user->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];
            $pivotUnitIds = $user->unitBisnis
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
            $unitIds = array_values(array_unique(array_merge(
                array_map(static fn (mixed $id): int => (int) $id, $unitIds),
                $pivotUnitIds,
            )));
            $unitNames = $isGlobal
                ? ['Global']
                : array_values(array_unique(array_map(
                    static function (mixed $id) use ($unitsById): string {
                        $unit = $unitsById->get((int) $id);

                        return $unit instanceof UnitBisnis
                            ? $unit->kode.' — '.$unit->nama
                            : '';
                    },
                    $unitIds,
                )));
            $user->setAttribute(
                'allowed_unit_names',
                array_values(array_filter($unitNames)),
            );

            return $user;
        });

        return $paginator;
    }

    public function formData(?User $user = null): array
    {
        $user?->loadMissing(['roles:id,name,guard_name', 'unitBisnis:id,kode,nama']);

        return [
            'user' => $user,
            'roles' => $this->roleOptions(),
            'unitBisnisList' => UnitBisnis::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama']),
        ];
    }

    public function roleOptions(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get(['id', 'name', 'guard_name']);
    }

    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): User {
            $this->ensureCanManageSuperAdminAssignments($attributes['roles'], $actor);
            $this->lockSuperAdminRole();
            $user = User::query()->create([
                'name' => trim($attributes['name']),
                'username' => trim($attributes['username']),
                'password' => $attributes['password'],
                'is_aktif' => $attributes['is_aktif'],
                'unit_bisnis_ids' => $this->normalizeUnitIdsForRoles(
                    $attributes['roles'],
                    $attributes['unit_bisnis_ids'] ?? [],
                ),
            ]);
            $this->syncRoleAssignments(
                $user,
                $attributes['roles'],
            );
            $user->load(['roles:id,name,guard_name', 'unitBisnis:id,kode,nama']);
            $this->permissionRegistrar->forgetCachedPermissions();

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_USER',
                $user,
                [],
                $this->accessSnapshot($user),
                $ipAddress,
                $userAgent,
                "Membuat akun pengguna {$user->username}.",
            );

            return $user;
        });
    }

    public function update(
        User $user,
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($user, $attributes, $actor, $ipAddress, $userAgent): User {
            $this->lockSuperAdminRole();
            $user->loadMissing(['roles:id,name,guard_name', 'unitBisnis:id,kode,nama']);
            $this->ensureCanManageSuperAdminAssignments($attributes['roles'], $actor, $user);
            $before = $this->accessSnapshot($user);
            $wasActiveSuperAdmin = $user->is_aktif && $this->isSuperAdmin($user);
            $willBeActiveSuperAdmin = $attributes['is_aktif']
                && array_intersect($attributes['roles'], ['Super Admin', 'super_admin']) !== [];

            if ($user->is($actor) && $this->isSuperAdmin($user) && ! $willBeActiveSuperAdmin) {
                throw ValidationException::withMessages([
                    'roles' => 'Anda tidak dapat menonaktifkan atau menurunkan role Super Admin akun sendiri.',
                ]);
            }

            if ($wasActiveSuperAdmin && ! $willBeActiveSuperAdmin && $this->activeSuperAdminCount() <= 1) {
                throw ValidationException::withMessages([
                    'roles' => 'Sistem harus memiliki minimal satu Super Admin aktif.',
                ]);
            }

            $user->name = trim($attributes['name']);
            $user->username = trim($attributes['username']);
            $user->is_aktif = $attributes['is_aktif'];
            $user->unit_bisnis_ids = $this->normalizeUnitIdsForRoles(
                $attributes['roles'],
                $attributes['unit_bisnis_ids'] ?? [],
            );

            if (Schema::hasColumn('users', 'recording_scopes')) {
                $user->recording_scopes = $this->normalizeRecordingScopes($attributes);
            }

            if (($attributes['password'] ?? '') !== '') {
                $user->password = $attributes['password'];
            }

            $user->save();
            $this->syncRoleAssignments(
                $user,
                $attributes['roles'],
            );
            $user->load(['roles:id,name,guard_name', 'unitBisnis:id,kode,nama']);
            $this->permissionRegistrar->forgetCachedPermissions();

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_USER_ACCESS',
                $user,
                $before,
                $this->accessSnapshot($user),
                $ipAddress,
                $userAgent,
                "Memperbarui akun, role, status, atau penugasan pengguna {$user->username}.",
            );

            return $user;
        });
    }

    public function delete(
        User $user,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        if ($user->is($actor)) {
            throw ValidationException::withMessages([
                'user' => 'Anda tidak dapat menghapus akun Anda sendiri.',
            ]);
        }

        DB::transaction(function () use ($user, $actor, $ipAddress, $userAgent): void {
            $this->lockSuperAdminRole();
            $user->loadMissing(['roles:id,name,guard_name', 'unitBisnis:id,kode,nama']);

            if (! $this->isSuperAdmin($actor) && $this->isSuperAdmin($user)) {
                throw ValidationException::withMessages([
                    'user' => 'Hanya Super Admin yang dapat menghapus akun Super Admin.',
                ]);
            }

            if ($user->is_aktif && $this->isSuperAdmin($user) && $this->activeSuperAdminCount() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'Sistem harus memiliki minimal satu Super Admin aktif.',
                ]);
            }

            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_USER',
                $user,
                $this->accessSnapshot($user),
                [],
                $ipAddress,
                $userAgent,
                "Menghapus akun pengguna {$user->username}.",
            );
            $user->delete();
            $this->permissionRegistrar->forgetCachedPermissions();
        });
    }

    private function accessSnapshot(User $user): array
    {
        $unitIds = is_array($user->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];
        $unitNames = $this->isSuperAdmin($user)
            ? ['Global']
            : UnitBisnis::query()
                ->whereIn('id', $unitIds)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->pluck('nama')
                ->values()
                ->all();

        return [
            'name' => $user->name,
            'username' => $user->username,
            'is_aktif' => $user->is_aktif,
            'roles' => $user->roles->pluck('name')->unique()->values()->all(),
            'unit_bisnis' => $unitNames,
        ];
    }

    private function syncRoleAssignments(User $user, array $roleNames): void
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->get(['id']);

        if ($roleNames === [] || $roles->count() !== count(array_unique($roleNames))) {
            throw ValidationException::withMessages([
                'roles' => 'Satu atau beberapa role yang dipilih tidak valid.',
            ]);
        }

        DB::table('model_has_roles')
            ->where('model_type', $user->getMorphClass())
            ->where('model_id', $user->getKey())
            ->delete();

        $rows = [];
        foreach ($roles as $role) {
            $rows[] = [
                'role_id' => $role->id,
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->getKey(),
                'unit_bisnis_id' => null,
            ];
        }

        DB::table('model_has_roles')->insert($rows);
    }

    private function normalizeUnitIdsForRoles(array $roleNames, array $unitIds): array
    {
        $isGlobal = array_intersect($roleNames, self::SUPER_ADMIN_ROLE_NAMES) !== [];
        if ($isGlobal) {
            return [];
        }

        $normalized = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $unitIds,
        )));

        $normalized = array_values(array_filter(
            $normalized,
            static fn (int $id): bool => $id > 0,
        ));

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'unit_bisnis_ids' => 'Pilih minimal satu unit bisnis untuk pengguna.',
            ]);
        }

        $activeIds = UnitBisnis::query()
            ->where('is_aktif', true)
            ->whereIn('id', $normalized)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if (count($activeIds) !== count($normalized)) {
            throw ValidationException::withMessages([
                'unit_bisnis_ids' => 'Satu atau beberapa unit bisnis tidak aktif atau tidak ditemukan.',
            ]);
        }

        return $normalized;
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasAnyRole(self::SUPER_ADMIN_ROLE_NAMES);
    }

    private function ensureCanManageSuperAdminAssignments(array $roles, User $actor, ?User $target = null): void
    {
        if ($this->isSuperAdmin($actor)) {
            return;
        }

        if (($target !== null && $this->isSuperAdmin($target))
            || array_intersect($roles, self::SUPER_ADMIN_ROLE_NAMES) !== []) {
            throw ValidationException::withMessages([
                'roles' => 'Hanya Super Admin yang dapat menetapkan atau mengubah role Super Admin.',
            ]);
        }
    }

    private function activeSuperAdminCount(): int
    {
        return User::query()
            ->where('is_aktif', true)
            ->whereHas('roles', static fn (Builder $roles): Builder => $roles
                ->where('guard_name', 'web')
                ->whereIn('name', self::SUPER_ADMIN_ROLE_NAMES))
            ->count();
    }

    private function lockSuperAdminRole(): void
    {
        Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', self::SUPER_ADMIN_ROLE_NAMES)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    private function normalizeRecordingScopes(array $attributes): ?array
    {
        $roles = $attributes['roles'] ?? [];
        if (! in_array('Recording Gudang Umum', $roles, true)) {
            return null;
        }

        $kategoris = array_values(array_unique(array_filter(
            array_map('strval', (array) ($attributes['recording_kategori_penggunaan'] ?? []))
        )));
        $divisiIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($attributes['recording_divisi_peminta_ids'] ?? []))
        )));

        if ($kategoris === [] && $divisiIds === []) {
            return null;
        }

        return [
            'kategori_penggunaan' => $kategoris,
            'divisi_peminta_ids' => $divisiIds,
        ];
    }
}
