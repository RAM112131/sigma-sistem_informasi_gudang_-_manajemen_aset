<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Satuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class SatuanControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_adds_a_unit_of_measure_to_master_data(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);

        $this->actingAs($user)
            ->post(route('master.satuan.store'), ['kode' => 'Karton', 'nama' => 'Karton'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $unit = Satuan::query()->where('kode', 'karton')->firstOrFail();
        $this->assertDatabaseHas('satuans', ['id' => $unit->id, 'nama' => 'Karton']);
    }

    public function test_read_request_shows_a_unit_of_measure_in_its_master_data_tab(): void
    {
        $unit = Satuan::query()->create(['kode' => 'read-unit', 'nama' => 'Satuan Baca']);
        $user = $this->createUserWithPermissions(['satuan.read']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'satuan']))
            ->assertOk()
            ->assertSee($unit->nama);
    }

    public function test_update_request_changes_a_unit_of_measure_name(): void
    {
        $unit = Satuan::query()->create(['kode' => 'karton', 'nama' => 'Karton']);
        $user = $this->createUserWithPermissions(['satuan.update']);

        $this->actingAs($user)
            ->put(route('master.satuan.update', $unit), [
                'kode' => 'karton',
                'nama' => 'Karton Besar',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertDatabaseHas('satuans', ['id' => $unit->id, 'nama' => 'Karton Besar']);
    }

    public function test_toggle_request_deactivates_a_unit_of_measure(): void
    {
        $unit = Satuan::query()->create(['kode' => 'toggle-unit', 'nama' => 'Satuan Status', 'is_aktif' => true]);
        $user = $this->createUserWithPermissions(['satuan.update']);

        $this->actingAs($user)
            ->patch(route('master.satuan.toggle', $unit))
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertDatabaseHas('satuans', ['id' => $unit->id, 'is_aktif' => false]);
    }

    public function test_delete_request_soft_deletes_a_unit_of_measure(): void
    {
        $unit = Satuan::query()->create(['kode' => 'karton', 'nama' => 'Karton']);
        $user = $this->createUserWithPermissions(['satuan.delete']);

        $this->actingAs($user)
            ->delete(route('master.satuan.destroy', $unit))
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertSoftDeleted($unit);
    }

    public function test_unit_of_measure_creation_requires_a_code_and_name(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.satuan.store'), [])
            ->assertSessionHasErrors(['kode', 'nama']);

        $this->assertDatabaseCount('satuans', 0);
    }

    public function test_user_without_unit_of_measure_permission_cannot_create_unit(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('master.satuan.store'), ['kode' => 'pack', 'nama' => 'Pack'])
            ->assertForbidden();
    }
}
