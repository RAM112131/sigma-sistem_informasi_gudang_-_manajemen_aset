<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\SuperAdmin\PermissionService;
use App\Support\Navigation\MenuRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class RoleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_index_displays_live_web_guard_metrics(): void
    {
        $superAdminRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $customRole = Role::create(['name' => 'Auditor Custom', 'guard_name' => 'web']);
        Permission::create(['name' => 'users.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'roles.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'api.manage', 'guard_name' => 'api']);

        $admin = $this->createUser('super-admin', true);
        $admin->assignRole($superAdminRole);
        $this->createUser('active-auditor', true)->assignRole($customRole);
        $this->createUser('inactive-auditor', false)->assignRole($customRole);
        $permissionCacheStore = config('permission.cache.store');
        if (! is_string($permissionCacheStore) || $permissionCacheStore === 'default') {
            $permissionCacheStore = (string) config('cache.default');
        }

        $response = $this->actingAs($admin)->get(route('admin.roles.index'));

        $response->assertViewHas('stats', fn (array $stats): bool => $stats['total_roles'] === 2
            && $stats['default_roles'] === 1
            && $stats['custom_roles'] === 1
            && $stats['total_permissions'] === 2
            && $stats['assigned_users'] === 2
            && $stats['permission_cache_store'] === $permissionCacheStore);
        $response->assertViewHas('roles', fn ($roles): bool => $roles->firstWhere('name', 'Auditor Custom')['active_users_count'] === 1);
        $response->assertSee('Role &amp; Permission', false);
        $response->assertSee('Auditor Custom');
        $response->assertSee('Sinkronisasi Cache Spatie');
        $response->assertSee('href="'.route('admin.roles.create').'"', false);
        $response->assertDontSee('x-show="addRoleModal"', false);
    }

    public function test_role_create_page_displays_live_permissions_and_role_templates(): void
    {
        $webPermission = Permission::create(['name' => 'users.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'user.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'role.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'gudang.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'api.manage', 'guard_name' => 'api']);
        $templateRole = Role::create(['name' => 'Auditor Template', 'guard_name' => 'web']);
        $templateRole->givePermissionTo($webPermission);
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin)->get(route('admin.roles.create'));

        $response->assertOk()
            ->assertViewIs('super-admin.roles.create')
            ->assertViewHas('permissionGroups', function (array $permissionGroups): bool {
                $permissions = collect($permissionGroups)
                    ->flatten(1)
                    ->keyBy('key');

                return $permissions->has('users.manage')
                    && $permissions->get('users.manage')['actions'] === ['update', 'delete']
                    && $permissions->get('user.manage')['actions'] === ['create', 'update', 'delete']
                    && $permissions->get('role.manage')['actions'] === ['create', 'update', 'delete']
                    && $permissions->get('gudang.manage')['actions'] === ['create', 'update', 'delete']
                    && ! $permissions->has('api.manage');
            })
            ->assertViewHas('roleTemplates', fn ($templates): bool => $templates->contains(
                fn (array $template): bool => $template['name'] === 'Auditor Template'
                    && $template['permissions'] === ['users.manage']
            ));
        $response->assertSee('Matriks Hak Akses');
        $response->assertSee('Salin dari role yang ada');
        $response->assertSee('LIHAT');
        $response->assertSee('BUAT');
        $response->assertSee('UBAH');
        $response->assertSee('HAPUS');
        $response->assertSee('role-permission-table');
        $response->assertSee('Pilih Semua Permission');
        $response->assertSee('Batalkan Semua');
        $response->assertSee('id="role-icon-users"', false);
        $response->assertSee('id="role-icon-warehouse"', false);
        $response->assertSee('id="role-icon-opname"', false);
        $response->assertSee('<use :href="\'#role-icon-\' + groupIcon(group)"></use>', false);
    }

    public function test_role_create_page_is_forbidden_to_users_without_super_admin_role(): void
    {
        $operatorRole = Role::create(['name' => 'Operator', 'guard_name' => 'web']);
        $operator = $this->createUser('operator', true);
        $operator->assignRole($operatorRole);

        $this->actingAs($operator)
            ->get(route('admin.roles.create'))
            ->assertForbidden();
    }

    public function test_role_permissions_allow_custom_managers_to_manage_custom_roles(): void
    {
        $createPermission = Permission::findOrCreate('role.create', 'web');
        $updatePermission = Permission::findOrCreate('role.update', 'web');
        $managerRole = Role::findOrCreate('Role Manager', 'web');
        $managerRole->givePermissionTo($createPermission, $updatePermission);
        $manager = $this->createUser('role-manager', true);
        $manager->assignRole($managerRole);
        $permission = Permission::findOrCreate('warehouse.audit', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($manager)
            ->post(route('admin.roles.store'), [
                'name' => 'Warehouse Auditor',
                'permissions' => ['warehouse.audit'],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::findByName('Warehouse Auditor', 'web');
        $this->assertTrue($role->hasPermissionTo($permission));

        $this->actingAs($manager)
            ->put(route('admin.roles.update', $role), [
                'name' => 'Warehouse Auditor',
                'description' => 'Audit warehouse changes',
                'permissions' => [],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertFalse($role->fresh()->hasPermissionTo($permission));
    }

    public function test_role_edit_page_displays_saved_identity_and_permissions(): void
    {
        $permission = Permission::create(['name' => 'users.manage', 'guard_name' => 'web']);
        $role = Role::create([
            'name' => 'Auditor Custom',
            'guard_name' => 'web',
            'description' => 'Akses untuk audit internal',
        ]);
        $role->givePermissionTo($permission);
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin)->get(route('admin.roles.edit', $role));

        $response->assertViewIs('super-admin.roles.create')
            ->assertViewHas('role', fn (Role $viewRole): bool => $viewRole->is($role)
                && $viewRole->permissions->contains('name', 'users.manage'))
            ->assertViewHas('isProtectedRole', false);
        $response->assertSee('Edit Role: Auditor Custom');
        $response->assertSee('value="Auditor Custom"', false);
        $response->assertSee('Akses untuk audit internal');
        $response->assertSee('users.manage');
        $response->assertSee('name="_method" value="PUT"', false);
        $response->assertDontSee('Salin dari role yang ada');
    }

    public function test_role_update_saves_identity_and_replaces_permissions(): void
    {
        $readPermission = Permission::create(['name' => 'users.manage', 'guard_name' => 'web']);
        $managePermission = Permission::create(['name' => 'user.manage', 'guard_name' => 'web']);
        $role = Role::create([
            'name' => 'Auditor Lama',
            'guard_name' => 'web',
            'description' => 'Deskripsi lama',
        ]);
        $role->givePermissionTo($readPermission, $managePermission);
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin)->put(route('admin.roles.update', $role), [
            'name' => 'Auditor Baru',
            'description' => 'Akses audit diperbarui',
            'permissions' => ['user.manage'],
        ]);

        $response->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success', "Role 'Auditor Baru' berhasil diperbarui!");
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'Auditor Baru',
            'description' => 'Akses audit diperbarui',
        ]);
        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('user.manage'));
        $this->assertFalse($role->hasPermissionTo('users.manage'));
    }

    public function test_role_update_rejects_permissions_from_another_guard(): void
    {
        Permission::create(['name' => 'api.manage', 'guard_name' => 'api']);
        $role = Role::create(['name' => 'Auditor Custom', 'guard_name' => 'web']);
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin)
            ->from(route('admin.roles.edit', $role))
            ->put(route('admin.roles.update', $role), [
                'name' => 'Auditor Custom',
                'permissions' => ['api.manage'],
            ]);

        $response->assertRedirect(route('admin.roles.edit', $role))
            ->assertSessionHasErrors('permissions.0');
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'Auditor Custom',
        ]);
        $this->assertFalse($role->fresh()->permissions()->exists());
    }

    public function test_super_admin_role_edit_page_is_read_only(): void
    {
        $superAdminRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = $this->createUser('super-admin', true);
        $admin->assignRole($superAdminRole);

        $response = $this->actingAs($admin)->get(route('admin.roles.edit', $superAdminRole));

        $response->assertViewHas('isProtectedRole', true);
        $response->assertSee('Role Super Admin dilindungi.');
        $response->assertSee('disabled', false);
        $response->assertDontSee('Simpan Role &amp; Hak Akses', false);
    }

    public function test_role_edit_page_is_forbidden_to_users_without_super_admin_role(): void
    {
        $operatorRole = Role::create(['name' => 'Operator', 'guard_name' => 'web']);
        $operator = $this->createUser('operator', true);
        $operator->assignRole($operatorRole);
        $role = Role::create(['name' => 'Auditor Custom', 'guard_name' => 'web']);

        $this->actingAs($operator)
            ->get(route('admin.roles.edit', $role))
            ->assertForbidden();
    }

    public function test_role_store_saves_selected_web_permissions(): void
    {
        Permission::create(['name' => 'users.manage', 'guard_name' => 'web']);
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name' => 'Auditor Baru',
                'description' => 'Akses audit operasional',
                'permissions' => ['users.manage'],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success', "Role 'Auditor Baru' berhasil dibuat!");

        $role = Role::query()->where('name', 'Auditor Baru')->firstOrFail();

        $this->assertTrue($role->hasPermissionTo('users.manage'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE_ROLE',
            'subject_type' => Role::class,
            'subject_id' => $role->id,
        ]);
    }

    public function test_permission_seeder_uses_route_discovery_and_preserves_role_templates(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdminRole = Role::findByName('Super Admin', 'web');
        $storeRole = Role::findByName('Admin Gudang Store', 'web');
        $adminGURole = Role::findByName('Admin Gudang Umum', 'web');
        $recordingRole = Role::findByName('Recording Gudang Umum', 'web');

        $this->assertTrue(Permission::query()->where('name', 'role.manage')->where('guard_name', 'web')->exists());
        $this->assertTrue($superAdminRole->hasPermissionTo('admin.dashboard'));
        $this->assertTrue($storeRole->hasPermissionTo('store_pengeluaran.create'));
        $this->assertTrue($storeRole->hasPermissionTo('barang.read'));
        $this->assertTrue($storeRole->hasPermissionTo('kategori.read'));
        $this->assertTrue($storeRole->hasPermissionTo('satuan.read'));
        $this->assertFalse($storeRole->hasPermissionTo('admin.dashboard'));

        $storeUser = User::factory()->create();
        $storeUser->assignRole($storeRole);
        $visibleMenuKeys = array_column(app(MenuRegistry::class)->visibleFor($storeUser), 'key');

        $this->assertContains('master.barang', $visibleMenuKeys);
        $this->assertContains('master.kategori', $visibleMenuKeys);
        $this->assertContains('master.satuan', $visibleMenuKeys);

        $adminGU = User::factory()->create();
        $adminGU->assignRole($adminGURole);
        $adminGUMenuKeys = array_column(app(MenuRegistry::class)->visibleFor($adminGU), 'key');

        $this->assertContains('unit.admin.dashboard', $adminGUMenuKeys);
        $this->assertContains('unit.opname', $adminGUMenuKeys);
        $this->assertContains('unit.laporan', $adminGUMenuKeys);
        $this->assertContains('unit.reconcile.receipt', $adminGUMenuKeys);
        $this->assertNotContains('unit.recording.dashboard', $adminGUMenuKeys);
        $this->assertNotContains('unit.penerimaan', $adminGUMenuKeys);
        $this->assertNotContains('unit.pengeluaran', $adminGUMenuKeys);

        $recordingUser = User::factory()->create();
        $recordingUser->assignRole($recordingRole);
        $recordingMenuKeys = array_column(app(MenuRegistry::class)->visibleFor($recordingUser), 'key');

        $this->assertContains('unit.recording.dashboard', $recordingMenuKeys);
        $this->assertContains('unit.penerimaan', $recordingMenuKeys);
        $this->assertContains('unit.pengeluaran', $recordingMenuKeys);
        $this->assertNotContains('unit.admin.dashboard', $recordingMenuKeys);
        $this->assertNotContains('unit.opname', $recordingMenuKeys);
        $this->assertNotContains('unit.laporan', $recordingMenuKeys);
        $this->assertNotContains('unit.reconcile.receipt', $recordingMenuKeys);
        $this->assertNotContains('unit.reconcile.issue', $recordingMenuKeys);

        $this->actingAs($storeUser)
            ->get(route('master.kategori.index'))
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));
        $this->actingAs($storeUser)
            ->get(route('master.satuan.index'))
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));
    }

    public function test_permission_seeder_does_not_overwrite_existing_operational_role_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $storeRole = Role::findByName('Admin Gudang Store', 'web');
        $customPermission = Permission::findOrCreate('custom.catalog.read', 'web');
        $storeRole->syncPermissions([$customPermission]);

        $this->seed(RolePermissionSeeder::class);

        $storeRole->refresh();
        $this->assertTrue($storeRole->hasPermissionTo('custom.catalog.read'));
        $this->assertFalse($storeRole->hasPermissionTo('barang.read'));
    }

    public function test_existing_unit_business_roles_are_separated_by_the_permission_migration(): void
    {
        $adminGURole = Role::findOrCreate('Admin Gudang Umum', 'web');
        $recordingRole = Role::findOrCreate('Recording Gudang Umum', 'web');
        $permissions = [
            'unit.admin.dashboard',
            'unit.recording.dashboard',
            'penerimaan.read',
            'penerimaan.create',
            'penerimaan.update',
            'pengeluaran.read',
            'pengeluaran.create',
            'pengeluaran.update',
            'stok_opname.read',
            'laporan.read',
            'pemindahan.read',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $adminGURole->syncPermissions([
            'unit.admin.dashboard',
            'penerimaan.read',
            'penerimaan.create',
            'penerimaan.update',
            'pengeluaran.read',
            'pengeluaran.create',
            'pengeluaran.update',
            'stok_opname.read',
            'laporan.read',
            'pemindahan.read',
        ]);
        $recordingRole->syncPermissions([
            'unit.recording.dashboard',
            'penerimaan.read',
            'penerimaan.create',
            'penerimaan.update',
            'pengeluaran.read',
            'pengeluaran.create',
            'pengeluaran.update',
            'stok_opname.read',
            'laporan.read',
            'pemindahan.read',
        ]);

        $migration = require database_path('migrations/2026_11_30_000001_align_unit_business_role_permissions.php');
        $migration->up();

        $adminGU = User::factory()->create();
        $adminGU->assignRole($adminGURole);
        $adminGUMenuKeys = array_column(app(MenuRegistry::class)->visibleFor($adminGU), 'key');

        $recordingUser = User::factory()->create();
        $recordingUser->assignRole($recordingRole);
        $recordingMenuKeys = array_column(app(MenuRegistry::class)->visibleFor($recordingUser), 'key');

        $this->assertContains('unit.opname', $adminGUMenuKeys);
        $this->assertContains('unit.laporan', $adminGUMenuKeys);
        $this->assertNotContains('unit.penerimaan', $adminGUMenuKeys);
        $this->assertNotContains('unit.pengeluaran', $adminGUMenuKeys);
        $this->assertContains('unit.penerimaan', $recordingMenuKeys);
        $this->assertContains('unit.pengeluaran', $recordingMenuKeys);
        $this->assertNotContains('unit.opname', $recordingMenuKeys);
        $this->assertNotContains('unit.laporan', $recordingMenuKeys);
        $this->assertNotContains('unit.reconcile.receipt', $recordingMenuKeys);
        $this->assertNotContains('unit.reconcile.issue', $recordingMenuKeys);

        $migration->down();

        $this->assertTrue($adminGURole->fresh()->hasPermissionTo('penerimaan.create'));
        $this->assertTrue($recordingRole->fresh()->hasPermissionTo('stok_opname.read'));
    }

    public function test_role_deletion_audits_changes_and_refuses_roles_in_use(): void
    {
        $admin = $this->createSuperAdmin();
        $permission = Permission::findOrCreate('reports.export', 'web');
        $role = Role::findOrCreate('Auditor Sementara', 'web');
        $role->givePermissionTo($permission);

        $this->actingAs($admin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $log = AuditLog::query()->where('action', 'DELETE_ROLE')->firstOrFail();
        $this->assertSame(
            ['reports.export'],
            $log->changes['sebelum']['permissions'],
        );

        $assignedRole = Role::findOrCreate('Auditor Aktif', 'web');
        $this->createUser('auditor', true)->assignRole($assignedRole);

        $this->actingAs($admin)
            ->delete(route('admin.roles.destroy', $assignedRole))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['id' => $assignedRole->id]);
    }

    public function test_role_store_rejects_permissions_from_another_guard(): void
    {
        Permission::create(['name' => 'api.manage', 'guard_name' => 'api']);
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->from(route('admin.roles.create'))
            ->post(route('admin.roles.store'), [
                'name' => 'Invalid Guard Role',
                'permissions' => ['api.manage'],
            ])
            ->assertRedirect(route('admin.roles.create'))
            ->assertSessionHasErrors('permissions.0');

        $this->assertDatabaseMissing('roles', ['name' => 'Invalid Guard Role']);
    }

    public function test_cache_sync_clears_spatie_permission_cache_for_super_admin(): void
    {
        $admin = $this->createSuperAdmin();
        $cacheKey = config('permission.cache.key');
        $permissionCacheStore = config('permission.cache.store');
        if (! is_string($permissionCacheStore) || $permissionCacheStore === 'default') {
            $permissionCacheStore = (string) config('cache.default');
        }
        $permissionCache = Cache::store($permissionCacheStore);
        $permissionCache->put($cacheKey, ['cached' => true]);

        $this->actingAs($admin)
            ->post(route('admin.roles.cache-sync'))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success', 'Cache permission berhasil disinkronisasi.');

        $this->assertFalse($permissionCache->has($cacheKey));
    }

    public function test_cache_sync_is_forbidden_to_users_without_super_admin_role(): void
    {
        $userRole = Role::create(['name' => 'Operator', 'guard_name' => 'web']);
        $user = $this->createUser('operator', true);
        $user->assignRole($userRole);

        $this->actingAs($user)
            ->post(route('admin.roles.cache-sync'))
            ->assertForbidden();
    }

    public function test_permission_sync_discovers_route_abilities_and_audits_new_permissions(): void
    {
        Route::middleware('permission:dynamic_module.approve')
            ->get('/test/permission-generator', static fn () => response()->noContent());
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->post(route('admin.roles.permissions.sync'))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success');

        $permission = Permission::query()
            ->where('name', 'dynamic_module.approve')
            ->where('guard_name', 'web')
            ->firstOrFail();
        $this->assertTrue(Role::findByName('Super Admin', 'web')->hasPermissionTo($permission));

        $log = AuditLog::query()->where('action', 'SYNC_PERMISSIONS')->firstOrFail();
        $this->assertContains('dynamic_module.approve', $log->changes['sesudah']['permissions']);
        $dynamicPermission = collect(app(PermissionService::class)->groupedPermissions())
            ->flatten(1)
            ->firstWhere('key', 'dynamic_module.approve');
        $this->assertSame([], $dynamicPermission['actions']);

        $this->actingAs($admin)
            ->post(route('admin.roles.permissions.sync'))
            ->assertRedirect(route('admin.roles.index'));
        $this->assertSame(1, Permission::query()->where('name', 'dynamic_module.approve')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'SYNC_PERMISSIONS')->count());
    }

    public function test_permission_sync_is_forbidden_to_users_without_role_management_access(): void
    {
        $operator = $this->createUser('operator', true);
        $operator->assignRole(Role::findOrCreate('Operator', 'web'));

        $this->actingAs($operator)
            ->post(route('admin.roles.permissions.sync'))
            ->assertForbidden();
    }

    public function test_super_admin_role_cannot_be_created_under_another_name(): void
    {
        $admin = $this->createSuperAdmin();

        $this->from(route('admin.roles.create'))
            ->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name' => 'super_admin',
                'permissions' => [],
            ])
            ->assertRedirect(route('admin.roles.create'))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseMissing('roles', ['name' => 'super_admin']);
    }

    public function test_super_admin_gate_allows_permissions_added_after_deployment(): void
    {
        $admin = $this->createSuperAdmin();

        $this->assertTrue($admin->can('new_module.verify'));
    }

    private function createSuperAdmin(): User
    {
        $role = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user = $this->createUser('super-admin', true);
        $user->assignRole($role);

        return $user;
    }

    private function createUser(string $username, bool $isActive): User
    {
        return User::withoutEvents(fn (): User => User::factory()->create([
            'username' => $username,
            'is_aktif' => $isActive,
        ]));
    }
}
