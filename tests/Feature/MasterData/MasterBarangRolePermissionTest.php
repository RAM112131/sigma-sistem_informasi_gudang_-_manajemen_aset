<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class MasterBarangRolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_admin_store_role_can_manage_master_items(): void
    {
        $this->seed(UserSeeder::class);

        $role = Role::findByName('Admin Gudang Store', 'web');

        foreach ([
            'barang.read',
            'barang.create',
            'barang.update',
            'barang.delete',
            'barang.import',
        ] as $permission) {
            $this->assertTrue(
                $role->hasPermissionTo($permission),
                "Admin Gudang Store role is missing permission [{$permission}].",
            );
        }
    }
}
