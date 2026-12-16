<?php

declare(strict_types=1);

namespace Tests\Feature\SuperAdmin;

use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        Role::findOrCreate('Operational Menu User', 'web');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), [
                'name' => 'Operator Baru',
                'username' => 'operator_baru',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                'is_aktif' => true,
                'roles' => ['Operational Menu User'],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'operator_baru')->firstOrFail();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Operator Baru',
            'is_aktif' => true,
        ]);
        $this->assertSame(true, $user->hasRole('Operational Menu User'));
    }

    public function test_read_request_shows_users_in_the_admin_list(): void
    {
        $target = User::factory()->create(['name' => 'Operator Terdaftar', 'username' => 'operator_terdaftar']);
        $actor = $this->createUserWithPermissions(['admin.users.read']);

        $this->actingAs($actor)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($target->username);
    }

    public function test_update_request_changes_a_user_account(): void
    {
        $actor = $this->createUserWithPermissions(['admin.users.update']);
        $role = Role::findOrCreate('Operational Menu User', 'web');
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
                'roles' => ['Operational Menu User'],
            ])
            ->assertRedirectToRoute('admin.users.index');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'name' => 'Operator Diperbarui',
        ]);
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
        $this->actingAs($actor)
            ->post(route('admin.unit-bisnis.store'), [
                'kode' => 'AUDIT-UNIT',
                'nama' => 'Unit untuk Audit',
                'is_aktif' => true,
            ])
            ->assertRedirectToRoute('admin.unit-bisnis.index');

        $this->get(route('admin.activity-log.index'))
            ->assertOk()
            ->assertSee('CREATE_UNIT_BISNIS');
    }

    public function test_database_recovery_rejects_an_unsupported_file_before_running_a_restore(): void
    {
        $user = $this->createUserWithPermissions(['admin.system-recovery.restore']);

        $this->actingAs($user)
            ->from(route('admin.system-recovery.index'))
            ->post(route('admin.system-recovery.restore'), [
                'backup_file' => UploadedFile::fake()->create('backup.txt', 1),
                'confirmation' => 'PULIHKAN DATABASE',
            ])
            ->assertSessionHasErrors(['backup_file']);

        $this->assertDatabaseMissing('audit_logs', ['action' => 'DATABASE_RESTORE_STARTED']);
    }

    public function test_user_without_admin_permission_cannot_create_business_unit(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.unit-bisnis.store'), [])
            ->assertForbidden();
    }
}
