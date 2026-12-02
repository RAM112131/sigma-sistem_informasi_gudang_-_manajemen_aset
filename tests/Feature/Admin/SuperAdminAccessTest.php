<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\User;
use App\Services\Shared\MenuService;
use App\Services\SuperAdmin\PermissionService;
use App\Support\Authorization\PermissionAccess;
use Database\Seeders\GudangSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class SuperAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_open_admin_pages_and_login_redirects_to_admin_dashboard(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-home');

        $this->post(route('login'), [
            'username' => $superAdmin->username,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Super Admin')
            ->assertDontSee('Akun terdaftar');

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Manajemen Pengguna');

        $this->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Role');

        $this->get(route('admin.permissions.index'))
            ->assertOk()
            ->assertSee('Katalog Permission');

        $this->get(route('admin.users.create'))->assertOk()->assertSee('Tambah Pengguna');
        $this->get(route('admin.roles.create'))
            ->assertOk()
            ->assertSee('Tambah Role')
            ->assertSee('Pilih semua')
            ->assertSee('Kosongkan');
        $this->get(route('admin.gudang.create'))->assertOk()->assertSee('Tambah Gudang');

        $superAdmin->roles()->firstOrFail()->givePermissionTo(Permission::findOrCreate('store.dashboard', 'web'));
        $this->post(route('admin.permissions.sync'))
            ->assertRedirect(route('admin.permissions.index'))
            ->assertSessionHas('success');

        self::assertTrue($superAdmin->roles()->firstOrFail()->fresh()->hasPermissionTo('store.dashboard'));
        self::assertFalse(PermissionAccess::allows($superAdmin->fresh(), 'store.dashboard'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SYNC_PERMISSIONS',
            'causer_id' => $superAdmin->id,
        ]);
    }

    public function test_admin_routes_reject_users_without_the_required_permission(): void
    {
        $user = User::factory()->create();
        $permission = Permission::findOrCreate('legacy.no-admin-role.read', 'web');

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->delete(route('admin.permissions.destroy', $permission))
            ->assertForbidden();
    }

    public function test_operational_role_can_open_only_admin_routes_granted_by_permission(): void
    {
        $this->seed(MenuSeeder::class);

        $role = Role::findOrCreate('Admin Gudang Store', 'web');
        $role->givePermissionTo([
            Permission::findOrCreate('admin.dashboard', 'web'),
            Permission::findOrCreate('admin.users.read', 'web'),
        ]);
        $user = User::factory()->create();
        $user->assignRole($role);

        $menuRoutes = collect(app(MenuService::class)->visibleFor($user))
            ->pluck('route')
            ->all();

        self::assertContains('admin.dashboard', $menuRoutes);
        self::assertContains('admin.users.index', $menuRoutes);
        self::assertNotContains('admin.roles.index', $menuRoutes);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk();
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.roles.index'))->assertForbidden();
    }

    public function test_operational_role_cannot_assign_super_admin_role_to_a_user(): void
    {
        $role = Role::findOrCreate('Admin Gudang Store', 'web');
        $role->givePermissionTo(Permission::findOrCreate('admin.users.create', 'web'));
        Role::findOrCreate('Super Admin', 'web');

        $actor = User::factory()->create();
        $actor->assignRole($role);

        $this->actingAs($actor)
            ->post(route('admin.users.store'), [
                'name' => 'Attempted Super Admin',
                'username' => 'attempted-super-admin',
                'password' => 'StrongPass123',
                'password_confirmation' => 'StrongPass123',
                'is_aktif' => true,
                'roles' => ['Super Admin'],
            ])
            ->assertSessionHasErrors('roles');

        $this->assertDatabaseMissing('users', ['username' => 'attempted-super-admin']);
    }

    public function test_super_admin_dashboard_shows_recent_access_and_warehouse_overview(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-dashboard-overview');
        $storeRole = Role::findOrCreate('Admin Gudang Store', 'web');
        $operator = User::factory()->create([
            'name' => 'Store Dashboard Operator',
            'username' => 'store-dashboard-operator',
        ]);
        $operator->assignRole($storeRole);
        $warehouse = Gudang::query()->create([
            'kode' => 'DASHBOARD-STORE',
            'nama' => 'Gudang Dashboard Store',
            'jenis' => 'gudang_store',
            'is_aktif' => true,
        ]);
        AuditLog::query()->create([
            'causer_type' => User::class,
            'causer_id' => $superAdmin->id,
            'action' => 'CREATE_USER',
            'subject_type' => User::class,
            'subject_id' => $operator->id,
            'description' => 'Membuat akun pemantau dashboard',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Aktivitas 7 Hari Terakhir')
            ->assertSee('Distribusi Role')
            ->assertSee('Aktivitas Terbaru')
            ->assertSee('Gudang Terdaftar')
            ->assertSee('Membuat akun pemantau dashboard')
            ->assertSee('Store Dashboard Operator')
            ->assertSee('Admin Gudang Store')
            ->assertSee($warehouse->nama);
    }

    public function test_super_admin_route_access_requires_an_assigned_permission(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-warehouse-no-permission-sync', false);

        $this->actingAs($superAdmin)
            ->get(route('admin.gudang.index'))
            ->assertForbidden();
    }

    public function test_super_admin_permission_does_not_grant_operational_access_or_navigation(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-only');
        $storeDashboard = Permission::findOrCreate('store.dashboard', 'web');
        $superAdmin->roles()->firstOrFail()->givePermissionTo($storeDashboard);

        self::assertFalse(PermissionAccess::allows($superAdmin, 'store.dashboard'));
        $this->actingAs($superAdmin)
            ->get(route('store.dashboard'))
            ->assertForbidden();

        $menuRoutes = collect(app(MenuService::class)->visibleFor($superAdmin))
            ->pluck('route')
            ->all();
        self::assertContains('admin.dashboard', $menuRoutes);
        self::assertNotContains('store.dashboard', $menuRoutes);

        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_super_admin_permission_count_reflects_assigned_admin_permissions(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-permission-count');
        $role = $superAdmin->roles()->firstOrFail();
        $role->syncPermissions([
            Permission::findOrCreate('admin.dashboard', 'web'),
            Permission::findOrCreate('admin.roles.read', 'web'),
            Permission::findOrCreate('admin.roles.update', 'web'),
            Permission::findOrCreate('admin.users.read', 'web'),
            Permission::findOrCreate('admin.gudang.read', 'web'),
        ]);

        $response = $this->actingAs($superAdmin)->get(route('admin.roles.index'));
        $roles = $response->viewData('roles');
        $displayedSuperAdminRole = $roles->getCollection()->firstWhere('id', $role->id);

        self::assertNotNull($displayedSuperAdminRole);
        self::assertSame(5, $displayedSuperAdminRole->permissions_count);
    }

    public function test_revoked_super_admin_permissions_hide_menu_and_actions_and_deny_routes(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-revoked-permissions');
        $role = $superAdmin->roles()->firstOrFail();
        $target = User::factory()->create([
            'name' => 'Restricted User Record',
            'username' => 'restricted-user-record',
        ]);

        foreach (['admin.users.create', 'admin.users.update', 'admin.users.delete'] as $permissionName) {
            $role->revokePermissionTo($permissionName);
        }
        $superAdmin->givePermissionTo(Permission::findOrCreate('admin.users.create', 'web'));
        self::assertFalse(PermissionAccess::allows($superAdmin, 'admin.users.create'));

        $this->actingAs($superAdmin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($target->username)
            ->assertDontSee('Tambah Pengguna')
            ->assertDontSee(route('admin.users.create'), false)
            ->assertDontSee(route('admin.users.edit', $target), false)
            ->assertDontSee(route('admin.users.destroy', $target), false);

        $this->get(route('admin.users.create'))->assertForbidden();
        $this->get(route('admin.users.edit', $target))->assertForbidden();
        $this->delete(route('admin.users.destroy', $target))->assertForbidden();

        $role->revokePermissionTo('admin.users.read');
        $superAdmin->unsetRelation('roles')->unsetRelation('permissions');
        $adminRoutes = collect(app(MenuService::class)->visibleFor($superAdmin))
            ->pluck('route')
            ->all();

        self::assertNotContains('admin.users.index', $adminRoutes);

        $this->get(route('admin.roles.index'))
            ->assertOk()
            ->assertDontSee(route('admin.users.index'), false);
        $this->get(route('admin.users.index'))->assertForbidden();

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee($target->name)
            ->assertDontSee('Semua akun');
    }

    public function test_super_admin_role_can_change_permissions_but_cannot_be_renamed_or_deleted(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-protected-role');
        $role = Role::findByName('Super Admin', 'web');

        $this->actingAs($superAdmin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee(route('admin.roles.edit', $role), false)
            ->assertDontSee('action="'.route('admin.roles.destroy', $role).'"', false);

        $this->get(route('admin.roles.edit', $role))
            ->assertOk()
            ->assertSee('admin.dashboard')
            ->assertSee('admin.roles.read')
            ->assertDontSee('store.dashboard');

        $this->actingAs($superAdmin)
            ->put(route('admin.roles.update', $role), [
                'name' => 'Renamed Administrator',
                'permissions' => [],
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($superAdmin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertSessionHasErrors('role');

        $this->put(route('admin.roles.update', $role), [
            'name' => 'Super Admin',
            'permissions' => [
                'admin.dashboard',
                'admin.roles.read',
                'admin.roles.update',
                'store.dashboard',
            ],
        ])->assertSessionHasErrors('permissions');

        $this->put(route('admin.roles.update', $role), [
            'name' => 'Super Admin',
            'permissions' => ['admin.users.read'],
        ])->assertSessionHasErrors('permissions');

        $this->put(route('admin.roles.update', $role), [
            'name' => 'Super Admin',
            'permissions' => [
                'admin.dashboard',
                'admin.roles.read',
                'admin.roles.update',
                'admin.users.read',
            ],
        ])->assertRedirect(route('admin.roles.index'));

        self::assertTrue($role->fresh()->hasPermissionTo('admin.users.read'));
        self::assertFalse($role->fresh()->hasPermissionTo('admin.users.delete'));
        self::assertFalse($role->fresh()->hasPermissionTo('store.dashboard'));
        self::assertTrue(PermissionAccess::allows($superAdmin->fresh(), 'admin.users.read'));
        self::assertFalse(PermissionAccess::allows($superAdmin->fresh(), 'admin.users.create'));
        $this->get(route('admin.users.create'))->assertForbidden();

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'Super Admin']);
    }

    public function test_guest_is_redirected_to_login_from_admin_routes(): void
    {
        $permission = Permission::findOrCreate('legacy.guest-check.read', 'web');

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->delete(route('admin.permissions.destroy', $permission))
            ->assertRedirect(route('login'));
    }

    public function test_permission_sync_uses_menu_definitions_without_deleting_old_permissions_or_duplicating_entries(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-sync', false);
        $superAdminRole = $superAdmin->roles()->firstOrFail();
        $legacyPermission = Permission::findOrCreate('legacy.access.read', 'web');
        $superAdminRole->givePermissionTo($legacyPermission);
        $firstSync = app(PermissionService::class)->synchronizeDefinitions(
            $superAdmin,
            '127.0.0.1',
            'SuperAdminAccessTest',
        );
        $this->assertDatabaseHas('permissions', [
            'name' => 'admin.users.create',
            'guard_name' => 'web',
        ]);
        $superAdminRole->revokePermissionTo('admin.users.create');

        $secondSync = app(PermissionService::class)->synchronizeDefinitions(
            $superAdmin,
            '127.0.0.1',
            'SuperAdminAccessTest',
        );

        self::assertContains('admin.users.create', app(PermissionService::class)->discoveredPermissionNames());
        self::assertNotEmpty($firstSync['created']);
        self::assertSame([], $secondSync['created']);
        self::assertFalse($superAdminRole->fresh()->hasPermissionTo('admin.users.create'));
        self::assertTrue($superAdminRole->fresh()->hasPermissionTo($legacyPermission));
        self::assertFalse($superAdminRole->fresh()->hasPermissionTo('store.dashboard'));
        $this->assertDatabaseHas('permissions', ['name' => 'legacy.access.read', 'guard_name' => 'web']);
    }

    public function test_permission_catalog_deletes_only_unused_legacy_permissions_and_audits_the_change(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-delete-permission');
        $unusedPermission = Permission::findOrCreate('legacy.unused.read', 'web');
        app(PermissionService::class)->synchronizeDefinitions($superAdmin);

        $this->actingAs($superAdmin)
            ->get(route('admin.permissions.index'))
            ->assertOk()
            ->assertSee('Hapus usang');

        $this->delete(route('admin.permissions.destroy', $unusedPermission))
            ->assertRedirect(route('admin.permissions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('permissions', ['id' => $unusedPermission->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'DELETE_PERMISSION',
            'subject_type' => Permission::class,
            'subject_id' => $unusedPermission->id,
            'causer_id' => $superAdmin->id,
        ]);

        $assignedPermission = Permission::findOrCreate('legacy.assigned.read', 'web');
        Role::findOrCreate('Permission Consumer', 'web')->givePermissionTo($assignedPermission);

        $this->delete(route('admin.permissions.destroy', $assignedPermission))
            ->assertSessionHasErrors('permission');
        $this->assertDatabaseHas('permissions', ['id' => $assignedPermission->id]);

        $discoveredPermission = Permission::findOrCreate('admin.users.read', 'web');
        $this->delete(route('admin.permissions.destroy', $discoveredPermission))
            ->assertSessionHasErrors('permission');
        $this->assertDatabaseHas('permissions', ['id' => $discoveredPermission->id]);
    }

    public function test_last_active_super_admin_cannot_be_demoted_or_deleted(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-last');
        $operationalRole = Role::findOrCreate('Admin Gudang Store', 'web');

        $this->actingAs($superAdmin)
            ->put(route('admin.users.update', $superAdmin), [
                'name' => $superAdmin->name,
                'username' => $superAdmin->username,
                'is_aktif' => true,
                'roles' => [$operationalRole->name],
            ])
            ->assertSessionHasErrors('roles');

        $this->assertTrue($superAdmin->fresh()->hasRole('Super Admin'));

        $this->actingAs($superAdmin)
            ->delete(route('admin.users.destroy', $superAdmin))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id, 'is_aktif' => true]);
    }

    public function test_access_administration_changes_are_saved_and_audited(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-changes');
        Permission::findOrCreate('store.dashboard', 'web');

        $this->actingAs($superAdmin)
            ->post(route('admin.roles.store'), [
                'name' => 'Store Read Only',
                'permissions' => ['store.dashboard'],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::findByName('Store Read Only', 'web');
        self::assertTrue($role->hasPermissionTo('store.dashboard'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE_ROLE',
            'subject_type' => Role::class,
            'subject_id' => $role->id,
        ]);

        $this->post(route('admin.users.store'), [
            'name' => 'Test Store User',
            'username' => 'test-store-user',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'is_aktif' => true,
            'roles' => [$role->name],
        ])->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('username', 'test-store-user')->firstOrFail();
        self::assertTrue($user->hasRole($role));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE_USER',
            'subject_type' => User::class,
            'subject_id' => $user->id,
        ]);

        $this->post(route('admin.gudang.store'), [
            'kode' => '',
            'nama' => '',
            'jenis' => 'invalid',
            'is_aktif' => true,
        ])->assertSessionHasErrors(['kode', 'nama', 'jenis']);

        $this->post(route('admin.gudang.store'), [
            'kode' => 'TEST-WH',
            'nama' => 'Gudang Uji',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ])->assertRedirect(route('admin.gudang.index'));

        $warehouse = Gudang::query()->where('kode', 'TEST-WH')->firstOrFail();
        $this->put(route('admin.gudang.update', $warehouse), [
            'kode' => 'TEST-WH',
            'nama' => 'Gudang Uji Baru',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ])->assertRedirect(route('admin.gudang.index'));

        $this->assertDatabaseHas('gudangs', ['id' => $warehouse->id, 'nama' => 'Gudang Uji Baru']);
        $this->delete(route('admin.gudang.destroy', $warehouse))
            ->assertRedirect(route('admin.gudang.index'));
        $this->assertDatabaseMissing('gudangs', ['id' => $warehouse->id]);
        $this->actingAs($superAdmin)
            ->get(route('admin.activity-log.index'))
            ->assertOk()
            ->assertSee('Log Aktivitas')
            ->assertSee('CREATE_ROLE')
            ->assertSee('CREATE_USER');
    }

    public function test_user_seeder_creates_configured_super_admin_account_without_hardcoded_credentials(): void
    {
        $existing = User::factory()->create(['username' => 'configured-admin']);
        $existing->delete();

        config([
            'super_admin.name' => 'Configured Administrator',
            'super_admin.username' => 'configured-admin',
            'super_admin.password' => 'private-test-password',
        ]);

        $this->seed(GudangSeeder::class);
        $this->seed(UserSeeder::class);

        $user = User::query()->where('username', 'configured-admin')->firstOrFail();

        self::assertSame('Configured Administrator', $user->name);
        self::assertTrue($user->is_aktif);
        self::assertTrue(Hash::check('private-test-password', $user->password));
        self::assertTrue($user->hasRole('Super Admin'));
        self::assertNull($user->deleted_at);
        self::assertSame([], $user->gudang()->pluck('gudangs.kode')->all());

        self::assertSame(
            ['STORE'],
            User::query()->where('username', 'adminstore')->firstOrFail()->gudang()->pluck('gudangs.kode')->all(),
        );
        self::assertSame(
            ['SUKAHATI'],
            User::query()->where('username', 'admingu')->firstOrFail()->gudang()->pluck('gudangs.kode')->all(),
        );
        self::assertSame(
            ['SUKAHATI'],
            User::query()->where('username', 'recordinggu')->firstOrFail()->gudang()->pluck('gudangs.kode')->all(),
        );
    }

    public function test_user_seeder_requires_super_admin_bootstrap_credentials(): void
    {
        config([
            'super_admin.username' => '',
            'super_admin.password' => '',
        ]);

        try {
            $this->seed(UserSeeder::class);
            self::fail('User seeding must require Super Admin bootstrap credentials.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString(
                'Run db:seed in an interactive terminal',
                $exception->getMessage(),
            );
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_seeder_requires_warehouse_dependencies_before_creating_users(): void
    {
        config([
            'super_admin.username' => 'warehouse-test-admin',
            'super_admin.password' => 'private-test-password',
        ]);

        try {
            $this->seed(UserSeeder::class);
            self::fail('User seeding must require warehouse definitions.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Gudang [STORE]', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_assignment_must_match_operational_role_warehouse_types(): void
    {
        $superAdmin = $this->createSuperAdmin('admin-warehouse-assignment');
        $storeWarehouse = Gudang::query()->create([
            'kode' => 'STORE-ASSIGN',
            'nama' => 'Gudang Store Assignment',
            'jenis' => 'gudang_store',
            'is_aktif' => true,
        ]);
        $unitWarehouse = Gudang::query()->create([
            'kode' => 'UNIT-ASSIGN',
            'nama' => 'Gudang Unit Assignment',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ]);
        Role::findOrCreate('Admin Gudang Store', 'web');

        $attributes = [
            'name' => 'Warehouse Scoped User',
            'username' => 'warehouse-scoped-user',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'is_aktif' => true,
            'roles' => ['Admin Gudang Store'],
        ];

        $this->actingAs($superAdmin)
            ->post(route('admin.users.store'), [...$attributes, 'gudang_ids' => [$unitWarehouse->id]])
            ->assertSessionHasErrors('gudang_ids');

        $this->actingAs($superAdmin)
            ->post(route('admin.users.store'), [...$attributes, 'gudang_ids' => [$storeWarehouse->id]])
            ->assertRedirect(route('admin.users.index'));

        $createdUser = User::query()->where('username', $attributes['username'])->firstOrFail();
        self::assertSame(
            [$storeWarehouse->id],
            $createdUser->gudang()->pluck('gudangs.id')->all(),
        );

        $this->post(route('admin.users.store'), [
            ...$attributes,
            'username' => 'super-admin-with-warehouse',
            'roles' => ['Super Admin'],
            'gudang_ids' => [$storeWarehouse->id],
        ])->assertSessionHasErrors('gudang_ids');
    }

    public function test_role_permission_seeder_builds_menu_driven_permission_catalog(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->assertDatabaseHas('permissions', [
            'name' => 'admin.users.create',
            'guard_name' => 'web',
        ]);
        $this->assertDatabaseHas('permissions', [
            'name' => 'admin.permissions.sync',
            'guard_name' => 'web',
        ]);

        $superAdminRole = Role::findByName('Super Admin', 'web');
        self::assertTrue($superAdminRole->hasPermissionTo('admin.roles.read'));
        self::assertTrue($superAdminRole->hasPermissionTo('admin.roles.update'));
        self::assertFalse($superAdminRole->hasPermissionTo('store.dashboard'));

        $superAdminRole->revokePermissionTo('admin.users.create');
        $this->seed(RolePermissionSeeder::class);

        self::assertFalse($superAdminRole->fresh()->hasPermissionTo('admin.users.create'));
    }

    private function createSuperAdmin(string $username, bool $synchronizePermissions = true): User
    {
        $this->seed($synchronizePermissions ? RolePermissionSeeder::class : MenuSeeder::class);
        $role = Role::findOrCreate('Super Admin', 'web');
        Permission::findOrCreate('admin.dashboard', 'web');

        $user = User::factory()->create([
            'username' => $username,
            'password' => 'password',
        ]);
        $user->assignRole($role);

        return $user->fresh();
    }
}
