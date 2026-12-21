<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\DivisiPeminta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DivisiPemintaControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_divisi_pemintas_table_uses_id_divisi_peminta_without_removed_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('divisi_pemintas', 'id_divisi_peminta'));
        $this->assertFalse(Schema::hasColumn('divisi_pemintas', 'id'));
        $this->assertFalse(Schema::hasColumn('divisi_pemintas', 'kode'));
        $this->assertFalse(Schema::hasColumn('divisi_pemintas', 'jenis_entitas'));
        $this->assertFalse(Schema::hasColumn('divisi_pemintas', 'dapat_mengajukan'));
        $this->assertFalse(Schema::hasColumn('divisi_pemintas', 'dapat_menerima'));
        $this->assertFalse(Schema::hasColumn('divisi_pemintas', 'nama_penanggung_jawab'));
        $this->assertTrue(Schema::hasColumns('divisi_pemintas', [
            'unit_bisnis_id',
            'nama',
            'keterangan',
            'is_aktif',
        ]));
    }

    public function test_create_request_adds_a_recipient_division_to_the_assigned_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['area.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->post(route('master.area.store'), [
                'nama' => 'Area Potong',
                'keterangan' => 'Bagian pemotongan',
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $division = DivisiPeminta::query()->where('nama', 'Area Potong')->firstOrFail();
        $this->assertDatabaseHas('divisi_pemintas', [
            'id_divisi_peminta' => $division->id_divisi_peminta,
            'unit_bisnis_id' => $unit->id,
            'keterangan' => 'Bagian pemotongan',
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
            ->assertSee($division->nama)
            ->assertSee((string) $division->id_divisi_peminta);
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
                'keterangan' => 'Diperbarui',
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $this->assertDatabaseHas('divisi_pemintas', [
            'id_divisi_peminta' => $division->id_divisi_peminta,
            'nama' => 'Area Potong Bersih',
            'keterangan' => 'Diperbarui',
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

        $this->assertDatabaseHas('divisi_pemintas', ['id_divisi_peminta' => $division->id_divisi_peminta, 'is_aktif' => false]);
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

        $this->assertDatabaseMissing('divisi_pemintas', ['id_divisi_peminta' => $division->id_divisi_peminta]);
    }

    public function test_division_creation_requires_a_name_and_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $user = $this->createUserWithPermissions(['area.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.area.store'), [])
            ->assertSessionHasErrors(['nama', 'unit_bisnis_id']);

        $this->assertDatabaseCount('divisi_pemintas', 0);
    }

    public function test_division_name_is_unique_case_insensitively_per_unit(): void
    {
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('TEST-GU-OTHER', 'Gudang Umum Lain');
        DivisiPeminta::query()->create([
            'unit_bisnis_id' => $unit->id,
            'nama' => 'Area Jeroan',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['area.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.area.store'), [
                'nama' => ' area jeroan ',
                'unit_bisnis_id' => $unit->id,
            ])
            ->assertSessionHasErrors(['nama']);

        $this->assertDatabaseCount('divisi_pemintas', 1);

        $otherUser = $this->createUserWithPermissions(['area.create'], roleName: 'Area Unit Lain', unitBisnis: $otherUnit);
        $this->actingAs($otherUser)
            ->post(route('master.area.store'), [
                'nama' => 'Area Jeroan',
                'unit_bisnis_id' => $otherUnit->id,
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'area']));

        $this->assertDatabaseCount('divisi_pemintas', 2);
    }

    public function test_division_listing_and_creation_are_scoped_to_assigned_units(): void
    {
        $unit = $this->createUnitBisnis();
        $otherUnit = $this->createUnitBisnis('TEST-GU-OTHER', 'Gudang Umum Lain');
        DivisiPeminta::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'nama' => 'Area Unit Lain',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['area.read', 'area.create'], unitBisnis: $unit);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'area']))
            ->assertOk()
            ->assertDontSee('Area Unit Lain');

        $this->actingAs($user)
            ->post(route('master.area.store'), [
                'nama' => 'Area Lintas Unit',
                'unit_bisnis_id' => $otherUnit->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('divisi_pemintas', ['nama' => 'Area Lintas Unit']);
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
