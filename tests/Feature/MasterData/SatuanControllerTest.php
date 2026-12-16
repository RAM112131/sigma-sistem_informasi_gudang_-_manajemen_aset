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

    public function test_unit_of_measure_can_be_created_updated_and_deleted_from_master_data_menu(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create', 'satuan.update', 'satuan.delete']);

        $this->actingAs($user)
            ->post(route('master.satuan.store'), ['kode' => 'Karton', 'nama' => 'Karton'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $unit = Satuan::query()->where('kode', 'karton')->firstOrFail();
        $this->assertDatabaseHas('satuans', ['id' => $unit->id, 'nama' => 'Karton']);

        $this->put(route('master.satuan.update', $unit), [
            'kode' => 'karton',
            'nama' => 'Karton Besar',
        ])->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertDatabaseHas('satuans', ['id' => $unit->id, 'nama' => 'Karton Besar']);

        $this->delete(route('master.satuan.destroy', $unit))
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
