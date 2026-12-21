<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\KategoriBarang;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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
        $this->assertDatabaseHas('kategori_barangs', ['id_kategori' => $category->getKey(), 'deskripsi' => 'Kategori awal']);
    }

    public function test_read_request_shows_a_category_in_its_master_data_tab(): void
    {
        $category = KategoriBarang::query()->create(['nama' => 'Kategori Baca']);
        $user = $this->createUserWithPermissions(['kategori.read', 'kategori.delete']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'kategori']))
            ->assertOk()
            ->assertSee($category->nama)
            ->assertSee('sa-confirm-modal-backdrop', false)
            ->assertSee('deleteModal = true', false)
            ->assertDontSee('onsubmit="return confirm', false);
    }

    public function test_category_schema_uses_id_kategori_without_kode_column(): void
    {
        $this->assertTrue(Schema::hasColumn('kategori_barangs', 'id_kategori'));
        $this->assertTrue(Schema::hasColumn('kategori_barangs', 'nama'));
        $this->assertFalse(Schema::hasColumn('kategori_barangs', 'id'));
        $this->assertFalse(Schema::hasColumn('kategori_barangs', 'kode'));
        $this->assertSame('id_kategori', (new KategoriBarang)->getKeyName());
    }

    public function test_category_create_form_matches_nama_schema_column(): void
    {
        $user = $this->createUserWithPermissions(['kategori.create']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'kategori']))
            ->assertOk()
            ->assertSee('name="nama"', false)
            ->assertSee('maxlength="100"', false)
            ->assertDontSee('kode_kategori');
    }

    public function test_category_create_rejects_duplicate_names_case_insensitively(): void
    {
        $user = $this->createUserWithPermissions(['kategori.create']);
        KategoriBarang::query()->create(['nama' => 'Peralatan']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.kategori.store'), ['nama' => '  peralatan  '])
            ->assertSessionHasErrors(['nama']);

        $this->assertSame(1, KategoriBarang::withTrashed()->count());
    }

    public function test_category_update_rejects_duplicate_name_but_allows_own_name(): void
    {
        $user = $this->createUserWithPermissions(['kategori.update']);
        $first = KategoriBarang::query()->create(['nama' => 'Alat']);
        $second = KategoriBarang::query()->create(['nama' => 'Peralatan']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->put(route('master.kategori.update', $second), ['nama' => 'alat'])
            ->assertSessionHasErrors(['nama']);

        $this->actingAs($user)
            ->put(route('master.kategori.update', $first), ['nama' => 'ALAT'])
            ->assertRedirect(route('master.barang.index', ['tab' => 'kategori']));

        $this->assertDatabaseHas('kategori_barangs', [
            'id_kategori' => $first->getKey(),
            'nama' => 'ALAT',
        ]);
    }

    public function test_category_name_unique_index_is_case_insensitive(): void
    {
        KategoriBarang::query()->create(['nama' => 'Kemasan']);

        $this->expectException(QueryException::class);

        KategoriBarang::query()->create(['nama' => 'KEMASAN']);
    }

    public function test_quick_add_category_endpoint_returns_id_kategori_and_reuses_existing_name(): void
    {
        $user = $this->createUserWithPermissions(['kategori.create']);

        $first = $this->actingAs($user)
            ->postJson('/api/quick-add/kategori', ['nama' => 'Perlengkapan'])
            ->assertOk()
            ->assertJsonPath('kategori.nama', 'Perlengkapan')
            ->assertJsonStructure(['kategori' => ['id_kategori', 'nama']]);

        $second = $this->actingAs($user)
            ->postJson('/api/quick-add/kategori', ['nama' => '  perlengkapan '])
            ->assertOk()
            ->assertJsonPath('kategori.id_kategori', $first->json('kategori.id_kategori'));

        $this->assertSame(1, KategoriBarang::withTrashed()->count());
        $this->assertDatabaseHas('kategori_barangs', [
            'id_kategori' => $second->json('kategori.id_kategori'),
            'nama' => 'Perlengkapan',
        ]);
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
            'id_kategori' => $category->getKey(),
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

        $this->assertDatabaseHas('kategori_barangs', ['id_kategori' => $category->getKey(), 'is_aktif' => false]);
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
