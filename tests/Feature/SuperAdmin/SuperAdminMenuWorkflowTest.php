<?php

declare(strict_types=1);

namespace Tests\Feature\SuperAdmin;

use App\Models\AuditLog;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class SuperAdminMenuWorkflowTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_creates_a_business_unit(): void
    {
        $user = $this->createUserWithPermissions([
            'admin.unit-bisnis.create',
        ]);

        $this->actingAs($user)
            ->post(route('admin.unit-bisnis.store'), [
                'kode' => 'gudang-baru',
                'nama' => 'Gudang Baru',
                'is_aktif' => true,
            ])
            ->assertRedirectToRoute('admin.unit-bisnis.index');

        $unit = UnitBisnis::query()->where('kode', 'GUDANG-BARU')->firstOrFail();
        $this->assertDatabaseHas('unit_bisnis', [
            'id' => $unit->id,
            'nama' => 'Gudang Baru',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'CREATE_UNIT_BISNIS']);
    }

    public function test_read_request_shows_business_units_in_the_admin_list(): void
    {
        $unit = $this->createUnitBisnis('TEST-READ-UNIT', 'Unit untuk Dibaca');
        $user = $this->createUserWithPermissions(['admin.unit-bisnis.read']);

        $this->actingAs($user)
            ->get(route('admin.unit-bisnis.index'))
            ->assertOk()
            ->assertSee($unit->nama);
    }

    public function test_update_request_changes_a_business_unit(): void
    {
        $unit = $this->createUnitBisnis('TEST-UPDATE-UNIT', 'Unit Lama');
        $user = $this->createUserWithPermissions(['admin.unit-bisnis.update']);

        $this->actingAs($user)
            ->put(route('admin.unit-bisnis.update', $unit), [
                'kode' => 'TEST-UPDATE-UNIT',
                'nama' => 'Unit Diperbarui',
                'is_aktif' => true,
            ])
            ->assertRedirectToRoute('admin.unit-bisnis.index');

        $this->assertDatabaseHas('unit_bisnis', [
            'id' => $unit->id,
            'nama' => 'Unit Diperbarui',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'UPDATE_UNIT_BISNIS']);
    }

    public function test_delete_request_soft_deletes_a_business_unit(): void
    {
        $unit = $this->createUnitBisnis('TEST-DELETE-UNIT', 'Unit Hapus');
        $user = $this->createUserWithPermissions(['admin.unit-bisnis.delete']);

        $this->actingAs($user)
            ->delete(route('admin.unit-bisnis.destroy', $unit))
            ->assertRedirectToRoute('admin.unit-bisnis.index');

        $this->assertSoftDeleted($unit);
        $this->assertDatabaseHas('audit_logs', ['action' => 'DELETE_UNIT_BISNIS']);
    }

    public function test_create_request_creates_a_user_with_the_selected_role(): void
    {
        $actor = $this->createUserWithPermissions([
            'admin.users.create',
        ]);
        $role = Role::findOrCreate('Operational Menu User', 'web');
        $unit = $this->createUnitBisnis('TEST-USER-CREATE', 'Unit Pengguna Baru');

        $this->actingAs($actor)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), [
                'name' => 'Operator Baru',
                'username' => 'operator_baru',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => [$role->name],
                'unit_bisnis_ids' => [$unit->id],
            ])
            ->assertRedirectToRoute('admin.users.index')
            ->assertSessionHas('success', "Pengguna 'Operator Baru' berhasil dibuat.");

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSeeText("Pengguna 'Operator Baru' berhasil dibuat.");

        $user = User::query()->where('username', 'operator_baru')->firstOrFail();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Operator Baru',
            'is_aktif' => true,
        ]);
        $this->assertSame(true, $user->hasRole('Operational Menu User'));
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $role->id,
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertSame([$unit->id], $user->unit_bisnis_ids);
    }

    public function test_user_form_has_one_multi_unit_dropdown_independent_of_roles(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $firstRole = Role::findOrCreate('Form Role Satu', 'web');
        $secondRole = Role::findOrCreate('Form Role Dua', 'web');
        $this->createUnitBisnis('FORM-UNIT-ONE', 'Unit Form Satu');
        $this->createUnitBisnis('FORM-UNIT-TWO', 'Unit Form Dua');

        $response = $this->actingAs($actor)
            ->get(route('admin.users.create'))
            ->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString('name="unit_bisnis_ids[]"', $content);
        $this->assertStringContainsString('sa-user-unit-multiselect', $content);
        $this->assertStringContainsString('sa-user-unit-trigger', $content);
        $this->assertStringContainsString('sa-user-unit-menu', $content);
    }

    public function test_create_request_assigns_multiple_units_independent_of_role(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $role = Role::findOrCreate('Multi Unit Operator', 'web');
        $firstUnit = $this->createUnitBisnis('MULTI-UNIT-ONE', 'Gudang Multi Unit Satu');
        $secondUnit = $this->createUnitBisnis('MULTI-UNIT-TWO', 'Gudang Multi Unit Dua');

        $this->actingAs($actor)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), [
                'name' => 'Operator Multi Unit',
                'username' => 'operator_multi_unit',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => [$role->name],
                'unit_bisnis_ids' => [$firstUnit->id, $secondUnit->id],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'operator_multi_unit')->firstOrFail();
        $this->assertSame([$firstUnit->id, $secondUnit->id], $user->unit_bisnis_ids);
    }

    public function test_create_request_requires_a_unit_for_each_non_global_role(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $role = Role::findOrCreate('Unit Required Operator', 'web');

        $this->actingAs($actor)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), [
                'name' => 'Operator Tanpa Unit',
                'username' => 'operator_tanpa_unit',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => [$role->name],
            ])
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('unit_bisnis_ids');

        $this->assertDatabaseMissing('users', ['username' => 'operator_tanpa_unit']);
    }

    public function test_create_request_assigns_multiple_units_through_different_roles(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $firstRole = Role::findOrCreate('Multi Unit First Role', 'web');
        $secondRole = Role::findOrCreate('Multi Unit Second Role', 'web');
        $firstUnit = $this->createUnitBisnis('MULTI-ROLE-UNIT-ONE', 'Gudang Multi Role Satu');
        $secondUnit = $this->createUnitBisnis('MULTI-ROLE-UNIT-TWO', 'Gudang Multi Role Dua');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), [
                'name' => 'Operator Dua Unit',
                'username' => 'operator_dua_unit',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => [$firstRole->name, $secondRole->name],
                'unit_bisnis_ids' => [$firstUnit->id, $secondUnit->id],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'operator_dua_unit')->firstOrFail();
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $firstRole->id,
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $secondRole->id,
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertSame([$firstUnit->id, $secondUnit->id], $user->unit_bisnis_ids);
    }

    public function test_two_roles_can_share_one_business_unit_for_a_user(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $firstRole = Role::findOrCreate('Shared Unit First Role', 'web');
        $secondRole = Role::findOrCreate('Shared Unit Second Role', 'web');
        $unit = $this->createUnitBisnis('SHARED-ROLE-UNIT', 'Unit Bersama Role');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), [
                'name' => 'Operator Satu Unit Dua Role',
                'username' => 'operator_satu_unit_dua_role',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => [$firstRole->name, $secondRole->name],
                'unit_bisnis_ids' => [$unit->id],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'operator_satu_unit_dua_role')->firstOrFail();
        $this->assertSame(2, DB::table('model_has_roles')
            ->where('model_type', $user->getMorphClass())
            ->where('model_id', $user->id)
            ->count());
    }

    public function test_global_super_admin_assignment_does_not_require_a_business_unit(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $superAdminRole = Role::findOrCreate('Super Admin', 'web');
        $actor->assignRole($superAdminRole);
        $firstUnit = $this->createUnitBisnis('GLOBAL-UNIT-ONE', 'Unit Global Satu');
        $secondUnit = $this->createUnitBisnis('GLOBAL-UNIT-TWO', 'Unit Global Dua');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), [
                'name' => 'Admin Global',
                'username' => 'admin_global',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => ['Super Admin'],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'admin_global')->firstOrFail();
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $superAdminRole->id,
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);

        $this->actingAs($actor)
            ->get(route('admin.users.edit', $user))
            ->assertOk()
            ->assertSee('id="unit_bisnis_ids"', false)
            ->assertSee('name="unit_bisnis_ids[]"', false)
            ->assertSee('Cakupan global — seluruh unit bisnis');
    }

    public function test_super_admin_can_have_a_scoped_role_assignment(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.create']);
        $superAdminRole = Role::findOrCreate('Super Admin', 'web');
        $scopedRole = Role::findOrCreate('Global Scope Test Operator', 'web');
        $actor->assignRole($superAdminRole);
        $firstUnit = $this->createUnitBisnis('GLOBAL-SCOPE-ONE', 'Global Scope Satu');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), [
                'name' => 'Admin Global Operasional',
                'username' => 'admin_global_operasional',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => [$superAdminRole->name, $scopedRole->name],
                'unit_bisnis_ids' => [$firstUnit->id],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'admin_global_operasional')->firstOrFail();
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $superAdminRole->id,
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $scopedRole->id,
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertSame([], $user->unit_bisnis_ids);
    }

    public function test_read_request_shows_users_in_the_admin_list(): void
    {
        $role = Role::findOrCreate('Operational List User', 'web');
        $unit = $this->createUnitBisnis('TEST-USER-LIST', 'Unit Daftar Pengguna');
        $target = User::factory()->create([
            'name' => 'Operator Terdaftar',
            'username' => 'operator_terdaftar',
            'unit_bisnis_ids' => [$unit->id],
        ]);
        $target->assignRole($role);
        DB::table('model_has_roles')
            ->where('model_type', $target->getMorphClass())
            ->where('model_id', $target->getKey())
            ->where('role_id', $role->getKey())
            ->update(['unit_bisnis_id' => null]);
        $actor = $this->createUserWithPermissions(['admin.users.read']);

        $this->actingAs($actor)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($target->username)
            ->assertSeeText('Operational List User')
            ->assertSeeText('Unit Daftar Pengguna')
            ->assertDontSeeText('TEST-USER-LIST — Unit Daftar Pengguna');
    }

    public function test_update_request_changes_a_user_account(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.update']);
        $role = Role::findOrCreate('Operational Menu User', 'web');
        $secondRole = Role::findOrCreate('Another Operational Menu User', 'web');
        $unit = $this->createUnitBisnis('TEST-USER-UPDATE', 'Unit Pengguna Diperbarui');
        $secondUnit = $this->createUnitBisnis('TEST-USER-UPDATE-2', 'Unit Pengguna Kedua');
        $target = User::factory()->create([
            'name' => 'Operator Lama',
            'username' => 'operator_update',
        ]);
        $target->assignRole($role);

        $this->actingAs($actor)
            ->put(route('admin.users.update', $target), [
                'name' => 'Operator Diperbarui',
                'username' => 'operator_update',
                'is_aktif' => true,
                'roles' => [$role->name, $secondRole->name],
                'unit_bisnis_ids' => [$unit->id, $secondUnit->id],
            ])
            ->assertRedirectToRoute('admin.users.index')
            ->assertSessionHas('success', "Pengguna 'Operator Diperbarui' berhasil diperbarui.");

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSeeText("Pengguna 'Operator Diperbarui' berhasil diperbarui.");

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'name' => 'Operator Diperbarui',
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $role->id,
            'model_id' => $target->id,
            'model_type' => $target->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $secondRole->id,
            'model_id' => $target->id,
            'model_type' => $target->getMorphClass(),
            'unit_bisnis_id' => null,
        ]);
        $this->assertSame([$unit->id, $secondUnit->id], $target->fresh()->unit_bisnis_ids);
    }

    public function test_delete_request_soft_deletes_a_user_account(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.delete']);
        $target = User::factory()->create([
            'name' => 'Operator Hapus',
            'username' => 'operator_hapus',
        ]);

        $this->actingAs($actor)
            ->delete(route('admin.users.destroy', $target))
            ->assertRedirectToRoute('admin.users.index');

        $this->assertSoftDeleted($target);
    }

    public function test_create_request_creates_a_role_with_permissions(): void
    {
        $actor = $this->createUserWithPermissions(['admin.roles.create']);
        $permission = Permission::findOrCreate('store.dashboard', 'web');

        $this->actingAs($actor)
            ->post(route('admin.roles.store'), [
                'name' => 'Operator Gudang',
                'description' => 'Role awal',
                'permissions' => [$permission->name],
            ])
            ->assertRedirectToRoute('admin.roles.index');

        $role = Role::query()->where('name', 'Operator Gudang')->firstOrFail();
        $this->assertSame(true, $role->hasPermissionTo($permission));
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'description' => 'Role awal',
        ]);
    }

    public function test_read_request_shows_roles_in_the_admin_list(): void
    {
        Role::findOrCreate('Role untuk Dibaca', 'web');
        $actor = $this->createUserWithPermissions(['admin.roles.read']);

        $this->actingAs($actor)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Role untuk Dibaca');
    }

    public function test_update_request_changes_a_role_and_its_permissions(): void
    {
        $actor = $this->createUserWithPermissions(['admin.roles.update']);
        $permission = Permission::findOrCreate('store.dashboard', 'web');
        $role = Role::findOrCreate('Operator Gudang', 'web');

        $this->actingAs($actor)
            ->put(route('admin.roles.update', $role), [
                'name' => 'Operator Store',
                'description' => 'Role diperbarui',
                'permissions' => [$permission->name],
            ])
            ->assertRedirectToRoute('admin.roles.index');

        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'Operator Store',
            'description' => 'Role diperbarui',
        ]);
        $this->assertTrue($role->fresh()->hasPermissionTo($permission));
    }

    public function test_delete_request_removes_an_unused_role(): void
    {
        $actor = $this->createUserWithPermissions(['admin.roles.delete']);
        $role = Role::findOrCreate('Role yang Dihapus', 'web');

        $this->actingAs($actor)
            ->delete(route('admin.roles.destroy', $role))
            ->assertRedirectToRoute('admin.roles.index');

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_activity_log_menu_displays_audit_records_from_admin_workflows(): void
    {
        $actor = $this->createUserWithPermissions([
            'admin.unit-bisnis.read',
            'admin.unit-bisnis.create',
            'admin.activity-log.read',
        ]);
        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (Linux; Android 14; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36',
        )
            ->actingAs($actor)
            ->post(route('admin.unit-bisnis.store'), [
                'kode' => 'AUDIT-UNIT',
                'nama' => 'Unit untuk Audit',
                'is_aktif' => true,
            ])
            ->assertRedirectToRoute('admin.unit-bisnis.index');

        $this->get(route('admin.activity-log.index'))
            ->assertOk()
            ->assertSee('CREATE_UNIT_BISNIS')
            ->assertSee('Lihat rincian')
            ->assertSee('3 data ditambahkan')
            ->assertSee('Rincian Perubahan')
            ->assertSee('Status Aktif')
            ->assertSee('Localhost (server lokal)')
            ->assertSee('Samsung SM-S921B')
            ->assertSee('Chrome 126');
    }

    public function test_activity_log_shows_private_network_ip_and_iphone_device_details(): void
    {
        $actor = $this->createUserWithPermissions(['admin.activity-log.read']);

        AuditLog::query()->create([
            'causer_type' => User::class,
            'causer_id' => $actor->id,
            'subject_type' => User::class,
            'subject_id' => $actor->id,
            'action' => 'login',
            'description' => 'Login dari perangkat seluler',
            'ip_address' => '192.168.1.25',
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
        ]);

        $this->actingAs($actor)
            ->get(route('admin.activity-log.index'))
            ->assertOk()
            ->assertSee('192.168.1.25')
            ->assertSee('Jaringan lokal (LAN)')
            ->assertSee('Apple iPhone')
            ->assertSee('iOS 17.5')
            ->assertSee('Safari 17');
    }

    public function test_database_recovery_routes_and_permission_are_not_available(): void
    {
        $this->assertNotContains('admin.system-recovery.restore', app(MenuService::class)->permissionNames());
        $this->get('/admin/system-recovery')->assertNotFound();
        $this->post('/admin/system-recovery/restore')->assertNotFound();
    }

    public function test_user_without_admin_permission_cannot_create_business_unit(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.unit-bisnis.store'), [])
            ->assertForbidden();
    }
}
