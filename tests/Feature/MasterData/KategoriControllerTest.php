<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\KategoriBarang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class KategoriControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_adds_a_category_to_master_data(): void
    {
        $user = $this->createUserWithPermissions(['kategori.create']);

        $this->actingAs($user)
            ->post(route('master.kategori.store'), ['nama' => 'Alat', 'deskripsi' => 'Kategori awal'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $category = KategoriBarang::query()->where('nama', 'Alat')->firstOrFail();
        $this->assertDatabaseHas('kategori_barangs', ['id' => $category->id, 'deskripsi' => 'Kategori awal']);
    }

    public function test_read_request_shows_a_category_in_its_master_data_tab(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Kategori Baca']);
        $user = $this->createUserWithPermissions(['kategori.read']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'kategori']))
            ->assertOk()
            ->assertSee($category->nama);
    }

    public function test_update_request_changes_category_details(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Alat']);
        $user = $this->createUserWithPermissions(['kategori.update']);

        $this->actingAs($user)
            ->put(route('master.kategori.update', $category), [
                'nama' => 'Peralatan',
                'deskripsi' => 'Kategori diperbarui',
                'is_aktif' => true,
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $this->assertDatabaseHas('kategori_barangs', [
            'id' => $category->id,
            'nama' => 'Peralatan',
            'deskripsi' => 'Kategori diperbarui',
        ]);
    }

    public function test_toggle_request_deactivates_a_category(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Kategori Status', 'is_aktif' => true]);
        $user = $this->createUserWithPermissions(['kategori.update']);

        $this->actingAs($user)
            ->patch(route('master.kategori.toggle', $category))
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $this->assertDatabaseHas('kategori_barangs', ['id' => $category->id, 'is_aktif' => false]);
    }

    public function test_delete_request_soft_deletes_a_category(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Kategori Hapus']);
        $user = $this->createUserWithPermissions(['kategori.delete']);

        $this->actingAs($user)
            ->delete(route('master.kategori.destroy', $category))
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $this->assertSoftDeleted($category);
    }

    public function test_category_creation_requires_a_name(): void
    {
        $user = $this->createUserWithPermissions(['kategori.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.kategori.store'), [])
            ->assertSessionHasErrors(['nama']);

        $this->assertDatabaseCount('kategori_barangs', 0);
    }

    public function test_user_without_category_permission_cannot_create_category(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('master.kategori.store'), ['nama' => 'Tidak Diizinkan'])
            ->assertForbidden();
    }
}
