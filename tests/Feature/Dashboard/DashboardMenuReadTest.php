<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DashboardMenuReadTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_super_admin_dashboard_reads_summary_metrics(): void
    {
        $user = $this->createUserWithPermissions(['admin.dashboard']);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('super-admin.dashboard')
            ->assertViewHas('summary', static function (array $summary): bool {
                return array_key_exists('active_users', $summary)
                    && array_key_exists('active_units', $summary)
                    && array_key_exists('activity_7_days', $summary)
                    && ! array_key_exists('transactions_7_days', $summary);
            })
            ->assertViewHas('charts', static function (array $charts): bool {
                return array_keys($charts) === ['activity', 'actions', 'roles', 'top_users'];
            });
    }

    public function test_store_dashboard_reads_stock_and_transfer_summaries(): void
    {
        $unit = $this->createUnitBisnis('TEST-STORE', 'Gudang Store Test', 'store');
        $user = $this->createUserWithPermissions(['store.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('store.dashboard'))
            ->assertOk()
            ->assertViewIs('store.dashboard')
            ->assertViewHas('jumlahStokKritis', 0)
            ->assertViewHas('jumlahPermintaanBelumDiproses', 0)
            ->assertViewHas('jumlahPemindahanBerjalan', 0);
    }

    public function test_admin_gu_dashboard_reads_a_custom_chart_date_range(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);
        $startDate = today()->subDays(2)->toDateString();
        $endDate = today()->toDateString();

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]))
            ->assertOk()
            ->assertJsonPath('chartRange.period', 'custom')
            ->assertJsonPath('chartRange.start_date', $startDate)
            ->assertJsonPath('chartRange.end_date', $endDate)
            ->assertJsonStructure(['movements']);
    }

    public function test_admin_gu_dashboard_rejects_an_invalid_json_date_range(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->getJson(route('unit-bisnis.admin-gu.dashboard', [
                'period' => 'custom',
                'start_date' => today()->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_date']);
    }

    public function test_recording_gu_dashboard_reads_only_the_assigned_unit_summary(): void
    {
        $unit = $this->createUnitBisnis('TEST-RECORDING', 'Gudang Umum Recording');
        $user = $this->createUserWithPermissions(['recording_gu.dashboard'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('unit-bisnis.recording-gu.dashboard'))
            ->assertOk()
            ->assertViewIs('unit-bisnis.recording-gudang-umum.dashboard')
            ->assertViewHas('unit', static fn ($dashboardUnit): bool => $dashboardUnit->is($unit))
            ->assertViewHas('totalItems', 0)
            ->assertViewHas('lowStockCount', 0);
    }

    public function test_guest_cannot_read_dashboard_menus(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('store.dashboard'))->assertRedirect(route('login'));
        $this->get(route('unit-bisnis.admin-gu.dashboard'))->assertRedirect(route('login'));
        $this->get(route('unit-bisnis.recording-gu.dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_without_dashboard_permission_cannot_read_dashboard(): void
    {
        $user = $this->createUserWithPermissions(['admin.users.read']);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertRedirectToRoute('admin.users.index');
    }
}
