<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Satuan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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
            ->post(route('master.satuan.store'), ['nama' => 'Karton', 'nama_panjang' => 'Karton'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $unit = Satuan::query()->where('nama', 'Karton')->firstOrFail();
        $this->assertDatabaseHas('satuans', [
            'id_satuan' => $unit->getKey(),
            'nama' => 'Karton',
            'nama_panjang' => 'Karton',
        ]);
    }

    public function test_create_request_normalizes_unit_aliases_to_long_names(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);

        $this->actingAs($user)
            ->post(route('master.satuan.store'), ['satuan_input' => 'bh'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->actingAs($user)
            ->post(route('master.satuan.store'), ['satuan_input' => 'ltr'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertDatabaseHas('satuans', ['nama' => 'Buah', 'nama_panjang' => 'Buah']);
        $this->assertDatabaseHas('satuans', ['nama' => 'Liter', 'nama_panjang' => 'Liter']);
        $this->assertDatabaseMissing('satuans', ['nama' => 'Bh']);
        $this->assertDatabaseMissing('satuans', ['nama' => 'Ltr']);
    }

    public function test_create_request_rejects_duplicate_unit_names_case_insensitively(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);
        Satuan::query()->create(['nama' => 'Buah', 'nama_panjang' => 'Buah', 'is_aktif' => true]);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.satuan.store'), ['satuan_input' => '  bh  '])
            ->assertSessionHasErrors(['nama']);

        $this->assertSame(1, Satuan::withTrashed()->count());
    }

    public function test_create_request_enforces_name_length_limits(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.satuan.store'), [
                'nama' => str_repeat('A', 31),
                'nama_panjang' => str_repeat('A', 31),
            ])
            ->assertSessionHasErrors(['nama']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.satuan.store'), [
                'satuan_input' => 'Satuan Uji',
                'nama' => 'Satuan Uji',
                'nama_panjang' => str_repeat('B', 51),
            ])
            ->assertSessionHasErrors(['nama_panjang']);

        $this->assertDatabaseCount('satuans', 0);
    }

    public function test_read_request_shows_a_unit_of_measure_in_its_master_data_tab(): void
    {
        $unit = Satuan::query()->create([
            'nama' => 'Satuan Baca',
            'nama_panjang' => 'Satuan Baca',
        ]);
        $user = $this->createUserWithPermissions(['satuan.read', 'satuan.delete']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'satuan']))
            ->assertOk()
            ->assertSee($unit->nama)
            ->assertSee('sa-confirm-modal-backdrop', false)
            ->assertSee('deleteModal = true', false)
            ->assertDontSee('onsubmit="return confirm', false);
    }

    public function test_satuan_schema_uses_id_satuan_without_kode_column(): void
    {
        $this->assertTrue(Schema::hasColumn('satuans', 'id_satuan'));
        $this->assertTrue(Schema::hasColumn('satuans', 'nama'));
        $this->assertTrue(Schema::hasColumn('satuans', 'nama_panjang'));
        $this->assertFalse(Schema::hasColumn('satuans', 'id'));
        $this->assertFalse(Schema::hasColumn('satuans', 'kode'));
        $this->assertSame('id_satuan', (new Satuan)->getKeyName());
    }

    public function test_quick_add_satuan_endpoint_normalizes_aliases_and_returns_id_satuan(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);

        $buah = $this->actingAs($user)
            ->postJson('/api/quick-add/satuan', ['nama' => 'bh'])
            ->assertOk()
            ->assertJsonPath('satuan.nama', 'Buah')
            ->assertJsonPath('satuan.nama_panjang', 'Buah')
            ->assertJsonStructure(['satuan' => ['id_satuan', 'nama', 'nama_panjang']]);

        $this->actingAs($user)
            ->postJson('/api/quick-add/satuan', ['nama' => 'ltr'])
            ->assertOk()
            ->assertJsonPath('satuan.nama', 'Liter')
            ->assertJsonPath('satuan.nama_panjang', 'Liter');

        $this->actingAs($user)
            ->postJson('/api/quick-add/satuan', ['nama' => 'BUAH'])
            ->assertOk()
            ->assertJsonPath('satuan.id_satuan', $buah->json('satuan.id_satuan'));

        $this->assertDatabaseHas('satuans', ['nama' => 'Buah', 'nama_panjang' => 'Buah']);
        $this->assertDatabaseHas('satuans', ['nama' => 'Liter', 'nama_panjang' => 'Liter']);
        $this->assertDatabaseMissing('satuans', ['nama' => 'Bh']);
        $this->assertDatabaseMissing('satuans', ['nama' => 'Ltr']);
        $this->assertSame(2, Satuan::withTrashed()->count());
    }

    public function test_satuan_name_unique_indexes_are_case_insensitive(): void
    {
        Satuan::query()->create(['nama' => 'Pack', 'nama_panjang' => 'Pack']);

        $this->expectException(QueryException::class);

        Satuan::query()->create(['nama' => 'pack', 'nama_panjang' => 'PACK']);
    }

    public function test_update_allows_keeping_own_name(): void
    {
        $unit = Satuan::query()->create(['nama' => 'Pack', 'nama_panjang' => 'Pack']);
        $user = $this->createUserWithPermissions(['satuan.update']);

        $this->actingAs($user)
            ->put(route('master.satuan.update', $unit), [
                'nama' => 'Pack',
                'nama_panjang' => 'Pack',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertSame(1, Satuan::withTrashed()->count());
    }

    public function test_update_request_changes_a_unit_of_measure_name(): void
    {
        $unit = Satuan::query()->create([
            'nama' => 'Karton',
            'nama_panjang' => 'Karton',
        ]);
        $user = $this->createUserWithPermissions(['satuan.update']);

        $this->actingAs($user)
            ->put(route('master.satuan.update', $unit), [
                'nama' => 'Karton Besar',
                'nama_panjang' => 'Karton Besar',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertDatabaseHas('satuans', [
            'id_satuan' => $unit->getKey(),
            'nama' => 'Karton Besar',
            'nama_panjang' => 'Karton Besar',
        ]);
    }

    public function test_toggle_request_deactivates_a_unit_of_measure(): void
    {
        $unit = Satuan::query()->create([
            'nama' => 'Satuan Status',
            'nama_panjang' => 'Satuan Status',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['satuan.update']);

        $this->actingAs($user)
            ->patch(route('master.satuan.toggle', $unit))
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertDatabaseHas('satuans', ['id_satuan' => $unit->getKey(), 'is_aktif' => false]);
    }

    public function test_delete_request_soft_deletes_a_unit_of_measure(): void
    {
        $unit = Satuan::query()->create([
            'nama' => 'Karton',
            'nama_panjang' => 'Karton',
        ]);
        $user = $this->createUserWithPermissions(['satuan.delete']);

        $this->actingAs($user)
            ->delete(route('master.satuan.destroy', $unit))
            ->assertRedirect(route('master.barang.index', ['tab' => 'satuan']));

        $this->assertSoftDeleted($unit);
    }

    public function test_unit_of_measure_creation_requires_name_and_long_name(): void
    {
        $user = $this->createUserWithPermissions(['satuan.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.satuan.store'), [])
            ->assertSessionHasErrors(['nama', 'nama_panjang']);

        $this->assertDatabaseCount('satuans', 0);
    }

    public function test_user_without_unit_of_measure_permission_cannot_create_unit(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('master.satuan.store'), ['nama' => 'Pack', 'nama_panjang' => 'Pack'])
            ->assertForbidden();
    }
}
