<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Gudang;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserSeeder extends Seeder
{
    private const SEEDED_ROLE_NAMES = [
        'Super Admin',
        'Admin Gudang Store',
        'Admin Gudang Umum',
        'Recording Gudang Umum',
    ];

    public function run(): void
    {
        $superAdminConfiguration = $this->superAdminConfiguration();
        $gudangStore = $this->requiredWarehouse('STORE', ['holding', 'global_master', 'gudang_store']);
        $gudangSukahati = $this->requiredWarehouse('SUKAHATI', ['unit_bisnis', 'gudang_sukahati', 'gudang_umum']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::SEEDED_ROLE_NAMES as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        if (app()->environment(['local', 'testing'])) {
            $this->seedOperationalUsers($gudangStore, $gudangSukahati);
        }

        $this->seedSuperAdmin($superAdminConfiguration);
    }

    private function seedOperationalUsers(Gudang $gudangStore, Gudang $gudangSukahati): void
    {
        // 1. Admin Gudang Store (Armada)
        $adminStore = User::withTrashed()->updateOrCreate(
            ['username' => 'adminstore'],
            ['name' => 'Admin Store', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $adminStore->syncRoles([Role::findByName('Admin Gudang Store', 'web')]);
        $adminStore->gudang()->sync([$gudangStore->id]);

        // 2. Admin Gudang Umum (RPA Sukahati)
        $adminGU = User::withTrashed()->updateOrCreate(
            ['username' => 'admingu'],
            ['name' => 'Admin GU Sukahati', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $adminGU->syncRoles([Role::findByName('Admin Gudang Umum', 'web')]);
        $adminGU->gudang()->sync([$gudangSukahati->id]);

        // 3. Recording Gudang Umum (RPA Sukahati)
        $recordingGU = User::withTrashed()->updateOrCreate(
            ['username' => 'recordinggu'],
            ['name' => 'Recording GU Sukahati', 'password' => 'password', 'is_aktif' => true, 'deleted_at' => null]
        );
        $recordingGU->syncRoles([Role::findByName('Recording Gudang Umum', 'web')]);
        $recordingGU->gudang()->sync([$gudangSukahati->id]);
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
     * @param  list<string>  $expectedTypes
     */
    private function requiredWarehouse(string $code, array $expectedTypes): Gudang
    {
        $gudang = Gudang::query()->where('kode', $code)->first();

        if ($gudang === null
            || ! $gudang->is_aktif
            || ! in_array($gudang->jenis, $expectedTypes, true)) {
            throw new RuntimeException(
                "Gudang [{$code}] aktif dengan jenis yang sesuai harus tersedia dari GudangSeeder sebelum UserSeeder.",
            );
        }

        return $gudang;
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
        $superAdmin->gudang()->sync([]);
    }
}
