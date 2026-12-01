<?php

declare(strict_types=1);

namespace Tests\Feature\UnitBisnis;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

abstract class UnitBisnisTestCase extends TestCase
{
    protected function assignOperationalRole(User $user, string $roleName): void
    {
        $permissions = match ($roleName) {
            'Admin Gudang Umum' => [
                'admin_gu.dashboard',
                'admin_gu.stok.read',
                'admin_gu.stok.import',
                'admin_gu.stok.export',
                'admin_gu.stok.update',
                'admin_gu.stok.delete',
                'admin_gu.stok_opname.read',
                'admin_gu.stok_opname.create',
                'admin_gu.stok_opname.update',
                'admin_gu.permintaan_barang.read',
                'admin_gu.permintaan_barang.create',
                'admin_gu.pemindahan.read',
                'admin_gu.rekonsiliasi_penerimaan.read',
                'admin_gu.rekonsiliasi_penerimaan.update',
                'admin_gu.rekonsiliasi_pengeluaran.read',
                'admin_gu.rekonsiliasi_pengeluaran.update',
                'admin_gu.laporan.read',
                'admin_gu.laporan.export',
            ],
            'Recording Gudang Umum' => [
                'recording_gu.dashboard',
                'recording_gu.stok.read',
                'recording_gu.penerimaan.read',
                'recording_gu.penerimaan.create',
                'recording_gu.pengeluaran.read',
                'recording_gu.pengeluaran.create',
                'recording_gu.pemindahan.receive',
                'recording_gu.retur.read',
                'recording_gu.retur.create',
            ],
        };

        $role = Role::findOrCreate($roleName, 'web');
        $role->givePermissionTo(array_map(
            static fn (string $permission): Permission => Permission::findOrCreate($permission, 'web'),
            $permissions,
        ));
        $user->assignRole($role);
    }
}
