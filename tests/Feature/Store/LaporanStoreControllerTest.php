<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class LaporanStoreControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_store_report_menu_renders_for_a_user_with_read_permission(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.read']);

        $this->actingAs($user)
            ->get(route('store.laporan.index'))
            ->assertOk();
    }

    public function test_store_report_export_returns_a_spreadsheet_for_a_valid_period(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.export']);

        $response = $this->actingAs($user)
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'stok',
                'periode' => '2026-12',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'laporan-stok-2026-12.xlsx',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_store_report_export_rejects_a_future_period(): void
    {
        $user = $this->createUserWithPermissions(['store_laporan.export']);

        $this->travelTo('2026-12-16 10:00:00');
        $this->actingAs($user)
            ->from(route('store.laporan.index'))
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'stok',
                'periode' => '2027-01',
            ]))
            ->assertSessionHasErrors(['periode']);
    }

    public function test_user_without_export_permission_cannot_download_store_report(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('store.laporan.export.generate', [
                'jenis' => 'stok',
                'periode' => '2026-12',
            ]))
            ->assertRedirectToRoute('pending-access');
    }
}
