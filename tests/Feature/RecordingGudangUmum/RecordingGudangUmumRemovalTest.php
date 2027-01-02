<?php

declare(strict_types=1);

namespace Tests\Feature\RecordingGudangUmum;

use App\Services\Shared\MenuService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class RecordingGudangUmumRemovalTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_recording_menu_definitions_and_routes_are_removed(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions([
            'recording_gu.dashboard',
            'recording_gu.stok.read',
            'recording_gu.operasional.read',
            'recording_gu.operasional.report',
            'recording_gu.penerimaan.read',
            'recording_gu.pengeluaran.read',
            'recording_gu.pengembalian.read',
            'area.read',
            'supplier.read',
        ], roleName: 'Recording Gudang Umum', unitBisnis: $unit);

        $menus = collect(app(MenuService::class)->visibleFor($user));

        $this->assertFalse(
            $menus->contains(static fn (array $menu): bool => str_starts_with($menu['key'], 'unit.recording.')),
        );
        foreach ([
            'unit-bisnis.recording-gu.dashboard',
            'unit-bisnis.recording-gu.penerimaan.index',
            'unit-bisnis.recording-gu.pengeluaran.index',
            'unit-bisnis.recording-gu.monitoring.index',
            'unit-bisnis.recording-gu.pengembalian.index',
            'transaksi.penerimaan.index',
            'transaksi.pengeluaran.index',
            'unit-bisnis.operasional-gu.index',
            'unit-bisnis.operasional-gu.bukti.store',
            'unit-bisnis.operasional-gu.bukti.status',
        ] as $routeName) {
            $this->assertFalse(Route::has($routeName), "Route [{$routeName}] should not exist.");
        }
    }

    public function test_old_recording_urls_are_not_available_and_legacy_stock_permission_is_denied(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['recording_gu.stok.read'],
            roleName: 'Recording Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get('/unit-bisnis/recording-gu/dashboard')
            ->assertNotFound();
        $this->actingAs($user)
            ->post('/unit-bisnis/operasional-gu/bukti')
            ->assertNotFound();
        $this->actingAs($user)
            ->get('/transaksi/penerimaan')
            ->assertNotFound();
        $this->actingAs($user)
            ->get('/unit-bisnis/stok')
            ->assertRedirectToRoute('pending-access');
    }

    public function test_seeded_recording_role_has_no_application_menu_permissions(): void
    {
        $this->seed(UserSeeder::class);

        $role = Role::findByName('Recording Gudang Umum', 'web');

        $this->assertCount(0, $role->permissions);
    }

    public function test_permission_seeder_revokes_legacy_recording_grants_without_affecting_admin_permissions(): void
    {
        $recordingRole = Role::findOrCreate('Recording Gudang Umum', 'web');
        $adminRole = Role::findOrCreate('Admin Gudang Umum', 'web');
        $dashboard = Permission::findOrCreate('recording_gu.dashboard', 'web');
        $expenseCreate = Permission::findOrCreate('recording_gu.pengeluaran.create', 'web');
        $returnCreate = Permission::findOrCreate('recording_gu.pengembalian.create', 'web');
        $areaRead = Permission::findOrCreate('area.read', 'web');
        $recordingRole->syncPermissions([$dashboard, $expenseCreate, $returnCreate, $areaRead]);
        $adminRole->syncPermissions([$areaRead]);

        $this->seed(RolePermissionSeeder::class);

        $this->assertCount(0, $recordingRole->fresh()->permissions);
        $this->assertTrue($adminRole->fresh()->permissions()->whereKey($areaRead->id)->exists());
    }
}
