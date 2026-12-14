<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserSeeder extends Seeder
{
    private const SEEDED_ROLE_NAMES = [
        'Super Admin',
        'SVP',
        'Admin Gudang Store',
        'Admin Gudang Umum',
        'Recording Gudang Umum',
    ];

    public function run(): void
    {
        $superAdminConfiguration = $this->superAdminConfiguration();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::SEEDED_ROLE_NAMES as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        if (app()->environment(['local', 'testing'])) {
            $this->seedOperationalUsers();
        }

        $this->seedSuperAdmin($superAdminConfiguration);
    }

    private function seedOperationalUsers(): void
    {
        // 1. Admin Gudang Store (Tamanhati Store)
        $storeUnit = UnitBisnis::query()->where('nama', 'Tamanhati Store')->first();
        $sukahatiUnit = UnitBisnis::query()->where('nama', 'Sukahati')->first();

        $adminStore = User::withTrashed()->updateOrCreate(
            ['username' => 'adminstore'],
            ['name' => 'Admin Store', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $adminStore->syncRoles([Role::findByName('Admin Gudang Store', 'web')]);
        if ($storeUnit instanceof UnitBisnis) {
            DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('model_id', $adminStore->id)
                ->update(['unit_bisnis_id' => $storeUnit->id]);
        }

        // 2. Admin Gudang Umum (RPA Sukahati)
        $adminGU = User::withTrashed()->updateOrCreate(
            ['username' => 'admingu'],
            ['name' => 'Admin GU Sukahati', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $adminGU->syncRoles([Role::findByName('Admin Gudang Umum', 'web')]);
        if ($sukahatiUnit instanceof UnitBisnis) {
            DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('model_id', $adminGU->id)
                ->update(['unit_bisnis_id' => $sukahatiUnit->id]);
        }

        // 3. Recording Gudang Umum (RPA Sukahati)
        $recordingGU = User::withTrashed()->updateOrCreate(
            ['username' => 'recordinggu'],
            ['name' => 'Recording GU Sukahati', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $recordingGU->syncRoles([Role::findByName('Recording Gudang Umum', 'web')]);
        if ($sukahatiUnit instanceof UnitBisnis) {
            DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('model_id', $recordingGU->id)
                ->update(['unit_bisnis_id' => $sukahatiUnit->id]);
        }

        // 4. SVP (Lintas Unit Bisnis / PO GU Approval)
        $svp = User::withTrashed()->updateOrCreate(
            ['username' => 'svp'],
            ['name' => 'SVP Operasional', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $svpRole = Role::findByName('SVP', 'web');
        $svpRole->syncPermissions(collect([
            'svp.dashboard',
            'svp.po.read',
            'svp.po.approve',
        ])->map(static fn (string $perm): Permission => Permission::findOrCreate($perm, 'web'))->all());
        $svp->syncRoles([$svpRole]);

        // Ensure local demo operational roles have their PRD v0.7 permissions
        $rolePermissions = [
            'Admin Gudang Store' => [
                'store.dashboard',
                'barang.read',
                'store_stok.read', 'store_stok.create',
                'store_penerimaan.read', 'store_penerimaan.create', 'store_penerimaan.update', 'store_penerimaan.delete',
                'store_pengeluaran.read', 'store_pengeluaran.create', 'store_pengeluaran.update', 'store_pengeluaran.delete',
                'store_transfer.read', 'store_transfer.create',
                'store_laporan.read', 'store_laporan.export',
            ],
            'Admin Gudang Umum' => [
                'admin_gu.dashboard',
                'admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create',
                'admin_gu.po.read', 'admin_gu.po.create',
                'admin_gu.stok.read', 'admin_gu.stok.import', 'admin_gu.stok.export', 'admin_gu.stok.update', 'admin_gu.stok.delete',
                'admin_gu.pemindahan.read',
                'admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update',
                'admin_gu.pengembalian.read', 'admin_gu.pengembalian.create',
                'admin_gu.periode.read', 'admin_gu.periode.close',
                'admin_gu.laporan.read', 'admin_gu.laporan.export',
                'barang.read', 'barang.create', 'barang.update',
                'area.read', 'area.create', 'area.update',
                'kategori.read', 'satuan.read', 'supplier.read',
            ],
            'Recording Gudang Umum' => [
                'recording_gu.dashboard',
                'recording_gu.stok.read',
                'recording_gu.po.read', 'recording_gu.po.create',
                'recording_gu.penerimaan.read',
                'recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create',
                'recording_gu.pengembalian.read', 'recording_gu.pengembalian.create',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::findByName($roleName, 'web');
            $role->syncPermissions(
                collect($perms)->map(static fn (string $perm): Permission => Permission::findOrCreate($perm, 'web'))->all()
            );
        }
    }

    /**
     * @return array{username: string, password: string, name: string}
     */
    private function superAdminConfiguration(): array
    {
        $username = trim((string) config('super_admin.username'));
        $password = (string) config('super_admin.password');

        if ($username === '' || trim($password) === '') {
            if (app()->runningUnitTests()
                || ! isset($this->command)
                || ! defined('STDIN')
                || ! function_exists('stream_isatty')
                || ! stream_isatty(STDIN)) {
                throw new RuntimeException(
                    'Super Admin credentials are required. Run db:seed in an interactive terminal to enter them.',
                );
            }

            if ($username === '') {
                $username = trim((string) $this->command->ask('Super Admin username'));
            }

            if (trim($password) === '') {
                $password = (string) $this->command->secret('Super Admin password', false);
                $confirmation = (string) $this->command->secret('Confirm Super Admin password', false);

                if ($password !== $confirmation) {
                    throw new RuntimeException('Super Admin passwords do not match.');
                }
            }
        }

        if ($username === '' || trim($password) === '') {
            throw new RuntimeException('Super Admin username and password are required.');
        }

        $existing = User::withTrashed()
            ->with('roles')
            ->where('username', $username)
            ->first();

        if ($existing !== null
            && $existing->roles->isNotEmpty()
            && ! $existing->hasAnyRole(['Super Admin', 'super_admin'])) {
            throw new RuntimeException('The Super Admin username is already assigned to a non-Super Admin account.');
        }

        return [
            'username' => $username,
            'password' => $password,
            'name' => (string) config('super_admin.name', 'Super Admin'),
        ];
    }

    /**
     * @param  array{username: string, password: string, name: string}  $configuration
     */
    private function seedSuperAdmin(array $configuration): void
    {
        $username = $configuration['username'];
        $superAdmin = User::withTrashed()->firstOrNew(['username' => $username]);

        $superAdmin->name = $configuration['name'];
        $superAdmin->password = $configuration['password'];
        $superAdmin->is_aktif = true;
        $superAdmin->deleted_at = null;
        $superAdmin->save();
        $superAdmin->syncRoles([Role::findByName('Super Admin', 'web')]);
    }
}
