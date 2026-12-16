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

        $query = $this->semanticSearch->apply(
            User::query()
                ->select(['id', 'name', 'username', 'is_aktif', 'recording_scopes', 'created_at'])
                ->with([
                    'roles' => static fn ($query) => $query
                        ->select(['roles.id', 'roles.name', 'roles.guard_name'])
                        ->withPivot('unit_bisnis_id'),
                    'unitBisnis:id,kode,nama',
                ]),
            'users',
            $search,
        );

        return $query
            ->when($filters['role'] ?? null, static fn (Builder $query, string $role): Builder => $query
                ->whereHas('roles', static fn (Builder $roles): Builder => $roles->where('roles.name', $role)))
            ->when(($filters['status'] ?? '') !== '', static fn (Builder $query): Builder => $query
                ->where('is_aktif', $filters['status'] === 'active'))
            ->orderBy('name')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();
    }

    public function formData(?User $user = null): array
    {
        if ($user !== null) {
            $this->loadAccessRelations($user);
        }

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
            ]);
            $this->syncRoleAssignments(
                $user,
                $attributes['roles'],
                $attributes['unit_bisnis_by_role'] ?? [],
            );
            $this->loadAccessRelations($user);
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
            $this->loadAccessRelations($user);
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
            $user->recording_scopes = $this->normalizeRecordingScopes($attributes);

            if (($attributes['password'] ?? '') !== '') {
                $user->password = $attributes['password'];
            }

            $user->save();
            $this->syncRoleAssignments(
                $user,
                $attributes['roles'],
                $attributes['unit_bisnis_by_role'] ?? [],
            );
            $this->loadAccessRelations($user);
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
            $this->loadAccessRelations($user);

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
        $unitsById = $user->unitBisnis->keyBy('id');

        return [
            'name' => $user->name,
            'username' => $user->username,
            'is_aktif' => $user->is_aktif,
            'roles' => $user->roles->pluck('name')->all(),
            'unit_bisnis' => $user->unitBisnis->pluck('nama')->unique()->values()->all(),
            'role_units' => $user->roles->map(static function (Role $role) use ($unitsById): array {
                $unitId = $role->pivot->unit_bisnis_id;

                return [
                    'role' => $role->name,
                    'unit_bisnis' => $unitId === null
                        ? 'Global'
                        : ($unitsById->get($unitId)?->nama ?? 'Unit tidak ditemukan'),
                ];
            })->all(),
        ];
    }

    private function syncRoleAssignments(User $user, array $roleNames, array $unitAssignments): void
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->get(['id', 'name', 'guard_name']);

        $user->syncRoles($roles);

        foreach ($roles as $role) {
            $unitBisnisId = $unitAssignments[$role->id] ?? null;
            $isGlobalRole = in_array($role->name, self::SUPER_ADMIN_ROLE_NAMES, true);

            if ($isGlobalRole && $unitBisnisId !== null && $unitBisnisId !== '') {
                throw ValidationException::withMessages([
                    "unit_bisnis_by_role.{$role->id}" => 'Role Super Admin memiliki cakupan global dan tidak ditempatkan pada unit tertentu.',
                ]);
            }

            if (! $isGlobalRole && ($unitBisnisId === null || $unitBisnisId === '')) {
                throw ValidationException::withMessages([
                    "unit_bisnis_by_role.{$role->id}" => 'Pilih unit bisnis untuk role ini.',
                ]);
            }

            DB::table('model_has_roles')
                ->where('model_type', $user->getMorphClass())
                ->where('model_id', $user->getKey())
                ->where('role_id', $role->getKey())
                ->update([
                    'unit_bisnis_id' => $isGlobalRole ? null : (int) $unitBisnisId,
                ]);
        }
    }

    private function loadAccessRelations(User $user): void
    {
        $user->load([
            'roles' => static fn ($query) => $query->withPivot('unit_bisnis_id'),
            'unitBisnis:id,kode,nama',
        ]);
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
