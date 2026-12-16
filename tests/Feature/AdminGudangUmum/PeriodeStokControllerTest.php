<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\PeriodeStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class PeriodeStokControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_opens_a_stock_period_for_the_assigned_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['admin_gu.periode.close'], roleName: 'Admin Gudang Umum', unitBisnis: $unit);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.store'), [
                'kode_periode' => '2026-12',
                'tanggal_mulai' => '2026-12-01',
                'tanggal_selesai' => '2026-12-31',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.periode.index'));

        $period = PeriodeStok::query()->where('unit_bisnis_id', $unit->id)->firstOrFail();
        $this->assertSame('terbuka', $period->status);
        $this->assertSame($user->id, $period->dibuka_oleh);
    }

    public function test_close_request_closes_an_open_stock_period(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.periode.close'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $period = $this->createPeriod($unit->id, $user->id, 'terbuka');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.close', $period))
            ->assertRedirect(route('unit-bisnis.admin-gu.periode.index'));

        $this->assertSame('ditutup', $period->fresh()->status);
        $this->assertSame($user->id, $period->fresh()->ditutup_oleh);
    }

    public function test_reopen_request_records_a_reason_for_a_closed_period(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.periode.close', 'periode.reopen'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );
        $period = $this->createPeriod($unit->id, $user->id, 'ditutup');

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.reopen', $period), [
                'alasan_buka_kembali' => 'Koreksi transaksi tanggal 16',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.periode.index'));

        $this->assertSame('terbuka', $period->fresh()->status);
        $this->assertSame('Koreksi transaksi tanggal 16', $period->fresh()->alasan_buka_kembali);
    }

    private function createPeriod(int $unitBisnisId, int $userId, string $status): PeriodeStok
    {
        return PeriodeStok::query()->create([
            'unit_bisnis_id' => $unitBisnisId,
            'kode_periode' => '2026-12',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => $status,
            'dibuka_oleh' => $userId,
            'ditutup_oleh' => $status === 'ditutup' ? $userId : null,
        ]);
    }
}
