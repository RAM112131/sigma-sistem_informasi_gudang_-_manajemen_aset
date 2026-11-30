<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class RoleService
{
    private const DEFAULT_ROLES = [
        'Super Admin',
        'super_admin',
        'Admin Gudang Umum',
        'admin_gudang_umum',
        'Recording Gudang Umum',
        'recording_gudang_umum',
        'Admin Gudang Store',
        'admin_gudang_store',
    ];

    private const SUPER_ADMIN_ROLES = ['Super Admin', 'super_admin'];

    public function __construct(
        private readonly PermissionService $permissionService,
        private readonly ActivityLogService $activityLogService,
    ) {}

    /**
     * @return array{
     *     roles: Collection<int, array<string, mixed>>,
     *     permissionGroups: array<string, array<int, array<string, mixed>>>,
     *     stats: array<string, int|string>
     * }
     */
    public function getListingData(): array
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->withCount([
                'users',
                'users as active_users_count' => static fn ($query) => $query->where('is_aktif', true),
                'permissions',
            ])
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'guard_name' => $role->guard_name,
                'description' => $this->resolveRoleDescription($role),
                'users_count' => $role->users_count,
                'active_users_count' => $role->active_users_count,
                'permissions_count' => $role->permissions_count,
                'permissions' => $role->permissions->pluck('name')->all(),
                'is_default' => in_array($role->name, self::DEFAULT_ROLES, true),
                'is_super_admin' => in_array($role->name, self::SUPER_ADMIN_ROLES, true),
            ]);

        $defaultRoleCount = $roles->where('is_default', true)->count();
        $permissionCacheStore = config('permission.cache.store');
        if (! is_string($permissionCacheStore) || $permissionCacheStore === 'default') {
            $permissionCacheStore = (string) config('cache.default');
        }

        return [
            'roles' => $roles,
            'permissionGroups' => $this->permissionGroups(),
            'stats' => [
                'total_roles' => $roles->count(),
                'default_roles' => $defaultRoleCount,
                'custom_roles' => $roles->count() - $defaultRoleCount,
                'total_permissions' => Permission::query()
                    ->where('guard_name', 'web')
                    ->count(),
                'assigned_users' => User::query()
                    ->where('is_aktif', true)
                    ->whereHas('roles', static fn ($query) => $query->where('roles.guard_name', 'web'))
                    ->count(),
                'permission_cache_store' => $permissionCacheStore,
            ],
        ];
    }

    /**
     * @return array{
     *     permissionGroups: array<string, array<int, array<string, mixed>>>,
     *     roleTemplates: Collection<int, array{id: string, name: string, permissions: array<int, string>}>
     * }
     */
    public function getFormData(?Role $role = null): array
    {
        $role?->loadMissing('permissions');

        $templates = Role::query()
            ->where('guard_name', 'web')
            ->whereNotIn('name', self::SUPER_ADMIN_ROLES)
            ->when($role !== null, static fn ($query) => $query->where('id', '!=', $role->getKey()))
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(static fn (Role $template): array => [
                'id' => (string) $template->id,
                'name' => $template->name,
                'permissions' => $template->permissions->pluck('name')->all(),
            ])
            ->values();

        return [
            'permissionGroups' => $this->permissionGroups(),
            'roleTemplates' => $templates,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): Role {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): Role {
            $roleAttributes = [
                'name' => trim($attributes['name']),
                'guard_name' => 'web',
            ];

            if (Schema::hasColumn('roles', 'description')) {
                $description = trim((string) ($attributes['description'] ?? ''));
                $roleAttributes['description'] = $description !== '' ? $description : null;
            }

            $role = Role::create($roleAttributes);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $role->syncPermissions($attributes['permissions'] ?? []);
            $role->load('permissions');

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_ROLE',
                $role,
                [],
                [
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions' => $role->permissions->pluck('name')->all(),
                ],
                $ipAddress,
                $userAgent,
                "Membuat role {$role->name}.",
            );

            return $role;
        });
    }

    /**
     * Returns false when a protected Super Admin role is restored to full permissions.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Role $role,
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): bool {
        return DB::transaction(function () use ($role, $attributes, $actor, $ipAddress, $userAgent): bool {
            $role->loadMissing('permissions');

            if (in_array($role->name, self::SUPER_ADMIN_ROLES, true)) {
                $role->syncPermissions(Permission::query()->where('guard_name', 'web')->get());

                return false;
            }

            $before = [
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $role->permissions->pluck('name')->all(),
            ];

            if (! empty($attributes['name'])) {
                $role->name = trim($attributes['name']);
            }

            if (array_key_exists('description', $attributes) && Schema::hasColumn('roles', 'description')) {
                $description = trim((string) ($attributes['description'] ?? ''));
                $role->description = $description !== '' ? $description : null;
            }

            $role->save();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $role->syncPermissions($attributes['permissions'] ?? []);
            $role->load('permissions');

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_ROLE_MATRIX',
                $role,
                $before,
                [
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions' => $role->permissions->pluck('name')->all(),
                ],
                $ipAddress,
                $userAgent,
                "Memperbarui role dan permission {$role->name}.",
            );

            return true;
        });
    }

    /**
     * @return array{deleted: bool, name: string, reason: ?string}
     */
    public function delete(
        Role $role,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): array {
        return DB::transaction(function () use ($role, $actor, $ipAddress, $userAgent): array {
            $name = $role->name;

            if (in_array($name, self::DEFAULT_ROLES, true)) {
                return [
                    'deleted' => false,
                    'name' => $name,
                    'reason' => "Role bawaan sistem '{$name}' tidak dapat dihapus!",
                ];
            }

            $assignedUsers = $role->users()->count();
            if ($assignedUsers > 0) {
                return [
                    'deleted' => false,
                    'name' => $name,
                    'reason' => "Role '{$name}' tidak dapat dihapus karena masih digunakan oleh {$assignedUsers} pengguna!",
                ];
            }

            $role->loadMissing('permissions');
            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_ROLE',
                $role,
                [
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions' => $role->permissions->pluck('name')->all(),
                ],
                [],
                $ipAddress,
                $userAgent,
                "Menghapus role {$name}.",
            );

            $role->delete();

            return ['deleted' => true, 'name' => $name, 'reason' => null];
        });
    }

    public function clearPermissionCache(PermissionRegistrar $permissionRegistrar): void
    {
        $permissionRegistrar->forgetCachedPermissions();
    }

    /**
     * @return array{created: list<string>, total: int}
     */
    public function synchronizePermissions(User $actor, ?string $ipAddress, ?string $userAgent): array
    {
        return $this->permissionService->synchronize($actor, $ipAddress, $userAgent);
    }

    private function resolveRoleDescription(Role $role): string
    {
        $storedDescription = $role->hasAttribute('description')
            ? trim((string) ($role->description ?? ''))
            : '';

        if ($storedDescription !== '') {
            return $storedDescription;
        }

        return match ($role->name) {
            'Super Admin', 'super_admin' => 'Akses penuh ke seluruh konfigurasi sistem, akun pengguna, matriks role, dan master lokasi gudang.',
            'Admin Gudang Umum', 'admin_gudang_umum' => 'Verifikasi dan finalisasi stok opname, rekapitulasi harian, buat Berita Acara Kehilangan, dan reminder stok/expired.',
            'Recording Gudang Umum', 'recording_gudang_umum' => 'Input opname fisik harian, penerimaan barang, pengeluaran (tanda tangan digital), cetak label, dan retur.',
            'Admin Gudang Store', 'admin_gudang_store' => 'Kelola katalog barang Gudang Store, stok independen, dan alur penerimaan khusus Gudang Store.',
            default => 'Role kustom dengan kombinasi hak akses dinamis.',
        };
    }

    /**
     * @return array<string, array<int, array{key: string, name: string, label: string, actions: list<string>}>>
     */
    private function permissionGroups(): array
    {
        return $this->permissionService->groupedPermissions();
    }
}
