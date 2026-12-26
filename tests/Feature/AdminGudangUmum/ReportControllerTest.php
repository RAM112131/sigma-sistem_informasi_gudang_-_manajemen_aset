<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class ReportControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_read_request_renders_the_selected_month_report(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertSee('Rekap Persediaan & HPP')
            ->assertSee('Rekap Pembelian & Penerimaan');
    }

    public function test_export_request_downloads_the_selected_month_to_excel(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read', 'admin_gu.laporan.export'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $response = $this->actingAs($user)
            ->get(route('unit-bisnis.admin-gu.laporan.export-excel', [
                'period' => '2026-12',
                'tab' => 'mutasi',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'laporan-gudang-umum-2026-12-mutasi.xlsx',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_report_rejects_an_invalid_month(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.laporan.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->from(route('unit-bisnis.admin-gu.laporan.index'))
            ->get(route('unit-bisnis.admin-gu.laporan.index', ['period' => '2026-13']))
            ->assertSessionHasErrors(['period']);
    }
}
