<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\Gudang;
use App\Models\User;
use App\Services\SemanticVectorSearch;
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

    private const WAREHOUSE_TYPES_BY_ROLE = [
        'Admin Gudang Store' => ['holding', 'global_master', 'gudang_store'],
        'Admin Gudang Umum' => ['unit_bisnis', 'gudang_sukahati', 'gudang_umum'],
        'Recording Gudang Umum' => ['unit_bisnis', 'gudang_sukahati', 'gudang_umum'],
    ];

    public function __construct(
        private ActivityLogService $activityLogService,
        private PermissionRegistrar $permissionRegistrar,
        private SemanticVectorSearch $semanticSearch,
    ) {}

    /**
     * @param  array{search?: string|null, role?: string|null, status?: string|null, per_page?: int|string|null}  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));

        $query = $this->semanticSearch->apply(
            User::query()
                ->select(['id', 'name', 'username', 'is_aktif', 'created_at'])
                ->with(['roles:id,name,guard_name', 'gudang:id,nama,jenis']),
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

    /**
     * @return array{user: ?User, roles: Collection<int, Role>, gudangs: Collection<int, Gudang>}
     */
    public function formData(?User $user = null): array
    {
        $user?->loadMissing(['roles:id,name,guard_name', 'gudang:id,kode,nama,jenis,is_aktif']);

        return [
            'user' => $user,
            'roles' => $this->roleOptions(),
            'gudangs' => Gudang::query()
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'jenis', 'is_aktif']),
        ];
    }

    /**
     * @return Collection<int, Role>
     */
    public function roleOptions(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get(['id', 'name', 'guard_name']);
    }

    /**
     * @param  array{name: string, username: string, password: string, is_aktif: bool, roles: list<string>, gudang_ids?: list<int>}  $attributes
     */
    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): User {
            $this->ensureCanManageSuperAdminAssignments($attributes['roles'], $actor);
            $this->validateWarehouseAssignments($attributes['roles'], $attributes['gudang_ids'] ?? []);
            $this->lockSuperAdminRole();
            $user = User::query()->create([
                'name' => trim($attributes['name']),
                'username' => trim($attributes['username']),
                'password' => $attributes['password'],
                'is_aktif' => $attributes['is_aktif'],
            ]);
            $user->syncRoles($attributes['roles']);
            $user->gudang()->sync($attributes['gudang_ids'] ?? []);
            $user->load(['roles:id,name,guard_name', 'gudang:id,nama']);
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

    /**
     * @param  array{name: string, username: string, password?: ?string, is_aktif: bool, roles: list<string>, gudang_ids?: list<int>}  $attributes
     */
    public function update(
        User $user,
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($user, $attributes, $actor, $ipAddress, $userAgent): User {
            $this->lockSuperAdminRole();
            $user->loadMissing(['roles:id,name,guard_name', 'gudang:id,nama']);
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

            $this->validateWarehouseAssignments($attributes['roles'], $attributes['gudang_ids'] ?? []);

            $user->name = trim($attributes['name']);
            $user->username = trim($attributes['username']);
            $user->is_aktif = $attributes['is_aktif'];

            if (($attributes['password'] ?? '') !== '') {
                $user->password = $attributes['password'];
            }

            $user->save();
            $user->syncRoles($attributes['roles']);
            $user->gudang()->sync($attributes['gudang_ids'] ?? []);
            $user->load(['roles:id,name,guard_name', 'gudang:id,nama']);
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
            $user->loadMissing(['roles:id,name,guard_name', 'gudang:id,nama']);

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

    /**
     * @return array{name: string, username: string, is_aktif: bool, roles: list<string>, gudangs: list<string>}
     */
    private function accessSnapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'username' => $user->username,
            'is_aktif' => $user->is_aktif,
            'roles' => $user->roles->pluck('name')->all(),
            'gudangs' => $user->gudang->pluck('nama')->all(),
        ];
    }

    /**
     * @param  list<string>  $roles
     * @param  list<int|string>  $gudangIds
     */
    private function validateWarehouseAssignments(array $roles, array $gudangIds): void
    {
        $gudangIds = array_values(array_unique(array_map('intval', $gudangIds)));
        $hasSuperAdminRole = array_intersect($roles, self::SUPER_ADMIN_ROLE_NAMES) !== [];
        $operationalRoles = array_intersect($roles, array_keys(self::WAREHOUSE_TYPES_BY_ROLE));

        if ($hasSuperAdminRole && $operationalRoles !== []) {
            throw ValidationException::withMessages([
                'roles' => 'Role Super Admin tidak dapat digabungkan dengan role operasional.',
            ]);
        }

        if ($hasSuperAdminRole && $gudangIds !== []) {
            throw ValidationException::withMessages([
                'gudang_ids' => 'Akun Super Admin tidak dapat ditugaskan ke gudang.',
            ]);
        }

        $requiredTypesByRole = [];
        foreach ($roles as $role) {
            if (isset(self::WAREHOUSE_TYPES_BY_ROLE[$role])) {
                $requiredTypesByRole[$role] = self::WAREHOUSE_TYPES_BY_ROLE[$role];
            }
        }

        if ($gudangIds === []) {
            if ($requiredTypesByRole !== []) {
                $role = array_key_first($requiredTypesByRole);
                throw ValidationException::withMessages([
                    'gudang_ids' => "Role {$role} membutuhkan minimal satu gudang yang sesuai dan aktif.",
                ]);
            }

            return;
        }

        $gudangs = Gudang::query()
            ->whereKey($gudangIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'jenis', 'is_aktif']);

        if ($gudangs->count() !== count($gudangIds)) {
            throw ValidationException::withMessages([
                'gudang_ids' => 'Satu atau lebih gudang yang dipilih tidak ditemukan.',
            ]);
        }

        $activeGudangs = $gudangs->where('is_aktif', true);
        if ($activeGudangs->isEmpty()) {
            throw ValidationException::withMessages([
                'gudang_ids' => 'Pilih setidaknya satu gudang aktif agar akun dapat mengakses operasional.',
            ]);
        }

        if ($requiredTypesByRole === []) {
            return;
        }

        $allowedTypes = array_values(array_unique(array_merge(...array_values($requiredTypesByRole))));
        if ($gudangs->contains(
            static fn (Gudang $gudang): bool => ! in_array($gudang->jenis, $allowedTypes, true),
        )) {
            throw ValidationException::withMessages([
                'gudang_ids' => 'Jenis gudang yang dipilih tidak sesuai dengan role operasional pengguna.',
            ]);
        }

        foreach ($requiredTypesByRole as $role => $types) {
            if (! $activeGudangs->contains(
                static fn (Gudang $gudang): bool => in_array($gudang->jenis, $types, true),
            )) {
                throw ValidationException::withMessages([
                    'gudang_ids' => "Role {$role} membutuhkan minimal satu gudang yang sesuai dan aktif.",
                ]);
            }
        }
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasAnyRole(self::SUPER_ADMIN_ROLE_NAMES);
    }

    /**
     * @param  list<string>  $roles
     */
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
}
