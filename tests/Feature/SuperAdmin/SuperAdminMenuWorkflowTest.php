<?php

declare(strict_types=1);

namespace Tests\Feature\SuperAdmin;

use App\Models\AuditLog;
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

    public function test_business_unit_can_be_created_updated_and_deleted_from_admin_menu(): void
    {
        $user = $this->createUserWithPermissions([
            'admin.unit-bisnis.read',
            'admin.unit-bisnis.create',
            'admin.unit-bisnis.update',
            'admin.unit-bisnis.delete',
        ]);
        $this->actingAs($user);

        $this->post(route('admin.unit-bisnis.store'), [
            'kode' => 'gudang-baru',
            'nama' => 'Gudang Baru',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ])->assertRedirectToRoute('admin.unit-bisnis.index');

        $unit = UnitBisnis::query()->where('kode', 'GUDANG-BARU')->firstOrFail();
        $this->assertDatabaseHas('unit_bisnis', [
            'id' => $unit->id,
            'nama' => 'Gudang Baru',
            'jenis' => 'gudang_umum',
        ]);

        $this->put(route('admin.unit-bisnis.update', $unit), [
            'kode' => 'GUDANG-BARU',
            'nama' => 'Gudang Baru Diperbarui',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ])->assertRedirectToRoute('admin.unit-bisnis.index');

        $this->assertDatabaseHas('unit_bisnis', [
            'id' => $unit->id,
            'nama' => 'Gudang Baru Diperbarui',
        ]);

        $this->delete(route('admin.unit-bisnis.destroy', $unit))
            ->assertRedirectToRoute('admin.unit-bisnis.index');

        $this->assertSoftDeleted($unit);
        $this->assertSame(
            3,
            AuditLog::query()
                ->whereIn('action', ['CREATE_UNIT_BISNIS', 'UPDATE_UNIT_BISNIS', 'DELETE_UNIT_BISNIS'])
                ->count(),
        );
    }

    public function test_user_account_can_be_created_updated_and_deleted_from_admin_menu(): void
    {
        $actor = $this->createUserWithPermissions([
            'admin.users.read',
            'admin.users.create',
            'admin.users.update',
            'admin.users.delete',
        ]);
        Role::findOrCreate('Operational Menu User', 'web');
        $this->actingAs($actor);

        $this->post(route('admin.users.store'), [
            'name' => 'Operator Baru',
            'username' => 'operator_baru',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'is_aktif' => true,
            'roles' => ['Operational Menu User'],
        ])->assertRedirectToRoute('admin.users.index');

        $user = User::query()->where('username', 'operator_baru')->firstOrFail();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Operator Baru',
            'is_aktif' => true,
        ]);
        $this->assertSame(true, $user->hasRole('Operational Menu User'));

        $this->put(route('admin.users.update', $user), [
            'name' => 'Operator Diperbarui',
            'username' => 'operator_baru',
            'is_aktif' => true,
            'roles' => ['Operational Menu User'],
        ])->assertRedirectToRoute('admin.users.index');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Operator Diperbarui',
        ]);

        $this->delete(route('admin.users.destroy', $user))
            ->assertRedirectToRoute('admin.users.index');

        $this->assertSoftDeleted($user);
    }

    public function test_role_and_permission_can_be_created_updated_and_deleted_from_admin_menu(): void
    {
        $actor = $this->createUserWithPermissions([
            'admin.roles.read',
            'admin.roles.create',
            'admin.roles.update',
            'admin.roles.delete',
        ]);
        $permission = Permission::findOrCreate('store.dashboard', 'web');
        $this->actingAs($actor);

        $this->post(route('admin.roles.store'), [
            'name' => 'Operator Gudang',
            'description' => 'Role awal',
            'permissions' => [$permission->name],
        ])->assertRedirectToRoute('admin.roles.index');

        $role = Role::query()->where('name', 'Operator Gudang')->firstOrFail();
        $this->assertSame(true, $role->hasPermissionTo($permission));
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'description' => 'Role awal',
        ]);

        $this->put(route('admin.roles.update', $role), [
            'name' => 'Operator Store',
            'description' => 'Role diperbarui',
            'permissions' => [$permission->name],
        ])->assertRedirectToRoute('admin.roles.index');

        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'Operator Store',
            'description' => 'Role diperbarui',
        ]);

        $this->delete(route('admin.roles.destroy', $role))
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
                'jenis' => 'store',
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
