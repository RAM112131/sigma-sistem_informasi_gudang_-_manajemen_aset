<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\DivisiPeminta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DivisiPemintaControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_recipient_division_can_be_created_updated_and_deleted_from_master_data_menu(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(
            ['area.create', 'area.update', 'area.delete'],
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->post(route('master.area.store'), [
                'nama' => 'Area Potong',
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $division = DivisiPeminta::query()->where('nama', 'Area Potong')->firstOrFail();
        $this->assertDatabaseHas('divisi_pemintas', [
            'id' => $division->id,
            'unit_bisnis_id' => $unit->id,
        ]);

        $this->put(route('master.area.update', $division), [
            'nama' => 'Area Potong Bersih',
            'unit_bisnis_id' => $unit->id,
        ])->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $this->assertDatabaseHas('divisi_pemintas', [
            'id' => $division->id,
            'nama' => 'Area Potong Bersih',
        ]);

        $this->delete(route('master.area.destroy', $division))
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $this->assertDatabaseMissing('divisi_pemintas', ['id' => $division->id]);
    }

    public function test_division_creation_requires_a_name(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['area.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.area.store'), ['unit_bisnis_id' => $unit->id])
            ->assertSessionHasErrors(['nama']);

        $this->assertDatabaseCount('divisi_pemintas', 0);
    }

    public function test_user_without_division_permission_cannot_create_recipient_division(): void
    {
        $unit = $this->createUnitBisnis();

        $this->actingAs(User::factory()->create())
            ->post(route('master.area.store'), [
                'nama' => 'Tidak Diizinkan',
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertForbidden();
    }
}
