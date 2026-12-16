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

    public function test_category_can_be_created_updated_and_deleted_from_master_data_menu(): void
    {
        $user = $this->createUserWithPermissions(['kategori.create', 'kategori.update', 'kategori.delete']);

        $this->actingAs($user)
            ->post(route('master.kategori.store'), ['nama' => 'Alat', 'deskripsi' => 'Kategori awal'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $category = KategoriBarang::query()->where('nama', 'Alat')->firstOrFail();
        $this->assertDatabaseHas('kategori_barangs', ['id' => $category->id, 'deskripsi' => 'Kategori awal']);

        $this->put(route('master.kategori.update', $category), [
            'nama' => 'Peralatan',
            'deskripsi' => 'Kategori diperbarui',
            'is_aktif' => true,
        ])->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $this->assertDatabaseHas('kategori_barangs', [
            'id' => $category->id,
            'nama' => 'Peralatan',
            'deskripsi' => 'Kategori diperbarui',
        ]);

        $this->delete(route('master.kategori.destroy', $category))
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
