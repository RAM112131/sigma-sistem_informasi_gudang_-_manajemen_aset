<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

trait CreatesMenuUsers
{
    protected function createUserWithPermissions(
        array $permissions,
        string $roleName = 'Menu Feature Tester',
        ?UnitBisnis $unitBisnis = null,
    ): User {
        $role = Role::findOrCreate($roleName, 'web');
        $role->syncPermissions(array_map(
            static fn (string $name): Permission => Permission::findOrCreate($name, 'web'),
            $permissions,
        ));

        $user = User::factory()->create();
        $user->assignRole($role);

        if ($unitBisnis !== null) {
            $user->update(['unit_bisnis_ids' => [$unitBisnis->getKey()]]);

            DB::table('model_has_roles')
                ->where('model_type', $user->getMorphClass())
                ->where('model_id', $user->getKey())
                ->where('role_id', $role->getKey())
                ->update(['unit_bisnis_id' => $unitBisnis->getKey()]);
        }

        return $user;
    }

    protected function createUnitBisnis(
        string $kode = 'TEST-GU',
        string $nama = 'Gudang Umum Test',
        string $jenis = 'gudang_umum',
    ): UnitBisnis {
        return UnitBisnis::query()->create([
            'kode' => $kode,
            'nama' => $nama,
            'jenis' => $jenis,
            'is_aktif' => true,
        ]);
    }
}
