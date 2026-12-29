<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Services\Shared\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class RecordingGudangUmumMenuTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public static function physicalCreatePermissions(): array
    {
        return [
            'pengeluaran fisik' => ['recording_gu.pengeluaran.create', 'pengeluaran'],
            'pengembalian fisik' => ['recording_gu.pengembalian.create', 'pengembalian'],
        ];
    }

    public function test_return_read_permission_exposes_the_read_only_return_menu(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['recording_gu.pengembalian.read'],
            roleName: 'Recording Return Reader',
            unitBisnis: $unit,
        );
        $menus = collect(app(MenuService::class)->visibleFor($user))->keyBy('key');

        $this->assertArrayHasKey('unit.recording.bukti', $menus);
        $this->assertArrayHasKey('unit.recording.pengembalian', $menus);

        $this->actingAs($user)
            ->get(route(
                $menus['unit.recording.pengembalian']['route'],
                $menus['unit.recording.pengembalian']['parameters'],
            ))
            ->assertOk()
            ->assertSee('Mode monitoring')
            ->assertSee('Pengembalian Fisik');
    }

    #[DataProvider('physicalCreatePermissions')]
    public function test_create_only_permission_opens_the_matching_physical_report_form(
        string $permission,
        string $jenis,
    ): void {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            [$permission],
            roleName: "Recording Physical Creator {$jenis}",
            unitBisnis: $unit,
        );
        $menu = collect(app(MenuService::class)->visibleFor($user))
            ->firstWhere('key', 'unit.recording.bukti');

        $this->assertNotNull($menu);

        $this->actingAs($user)
            ->get(route($menu['route'], $menu['parameters']))
            ->assertOk()
            ->assertSee('Kirim Bukti ke Admin GU')
            ->assertSee('name="jenis" value="'.$jenis.'"', false);
    }

    public function test_opname_menu_opens_its_filtered_read_only_history(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['recording_gu.operasional.read'],
            roleName: 'Recording Opname Reader',
            unitBisnis: $unit,
        );
        $user->refresh();
        $menu = collect(app(MenuService::class)->visibleFor($user))
            ->firstWhere('key', 'unit.recording.opname');

        $this->assertNotNull($menu);

        $this->actingAs($user)
            ->get(route($menu['route'], $menu['parameters']))
            ->assertOk()
            ->assertSee('Mode monitoring')
            ->assertSee('value="opname" selected', false);
    }

    public function test_dashboard_only_user_does_not_see_links_to_unpermitted_recording_pages(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['recording_gu.dashboard'],
            roleName: 'Recording Dashboard Only',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.recording-gu.dashboard'))
            ->assertOk()
            ->assertDontSee('Cek Stok Unit')
            ->assertDontSee('Laporkan Pengeluaran Fisik')
            ->assertDontSee('Laporan Fisik Belum Selesai')
            ->assertDontSee('Pengeluaran dari Store');
    }

    public function test_dashboard_only_user_cannot_open_the_physical_activity_page(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['recording_gu.dashboard'],
            roleName: 'Recording Physical Page Denied',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.operasional-gu.index'))
            ->assertRedirectToRoute('unit-bisnis.recording-gu.dashboard')
            ->assertSessionHas('error');
    }
}
