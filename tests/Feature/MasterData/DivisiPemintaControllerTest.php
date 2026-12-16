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

    public function test_create_request_adds_a_recipient_division_to_the_assigned_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['area.create'], unitBisnis: $unit);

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
    }

    public function test_read_request_shows_recipient_divisions_for_the_selected_master_data_tab(): void
    {
        $unit = $this->createUnitBisnis();
        $division = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Baca',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['area.read'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'area']))
            ->assertOk()
            ->assertSee($division->nama);
    }

    public function test_update_request_changes_a_recipient_division_name(): void
    {
        $unit = $this->createUnitBisnis();
        $division = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Potong',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['area.update'], unitBisnis: $unit);

        $this->actingAs($user)
            ->put(route('master.area.update', $division), [
                'nama' => 'Area Potong Bersih',
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $this->assertDatabaseHas('divisi_pemintas', [
            'id' => $division->id,
            'nama' => 'Area Potong Bersih',
        ]);
    }

    public function test_toggle_request_deactivates_a_recipient_division(): void
    {
        $unit = $this->createUnitBisnis();
        $division = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Status',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['area.update'], unitBisnis: $unit);

        $this->actingAs($user)
            ->patch(route('master.area.toggle', $division))
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $this->assertDatabaseHas('divisi_pemintas', ['id' => $division->id, 'is_aktif' => false]);
    }

    public function test_delete_request_removes_a_recipient_division(): void
    {
        $unit = $this->createUnitBisnis();
        $division = DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Hapus',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['area.delete'], unitBisnis: $unit);

        $this->actingAs($user)
            ->delete(route('master.area.destroy', $division))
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
