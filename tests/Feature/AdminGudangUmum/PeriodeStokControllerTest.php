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

    public function test_period_can_be_opened_closed_and_reopened_with_a_recorded_reason(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['admin_gu.periode.read', 'admin_gu.periode.close', 'periode.reopen'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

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

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.close', $period))
            ->assertRedirect(route('unit-bisnis.admin-gu.periode.index'));

        $this->assertSame('ditutup', $period->fresh()->status);
        $this->assertSame($user->id, $period->fresh()->ditutup_oleh);

        $this->actingAs($user)
            ->post(route('unit-bisnis.admin-gu.periode.reopen', $period), [
                'alasan_buka_kembali' => 'Koreksi transaksi tanggal 16',
            ])
            ->assertRedirect(route('unit-bisnis.admin-gu.periode.index'));

        $this->assertSame('terbuka', $period->fresh()->status);
        $this->assertSame('Koreksi transaksi tanggal 16', $period->fresh()->alasan_buka_kembali);
    }
}
