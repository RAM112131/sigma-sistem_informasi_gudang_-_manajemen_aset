<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class SupplierControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_suppliers_table_uses_id_supplier_and_has_no_kode_column(): void
    {
        $this->assertTrue(Schema::hasColumn('suppliers', 'id_supplier'));
        $this->assertFalse(Schema::hasColumn('suppliers', 'id'));
        $this->assertFalse(Schema::hasColumn('suppliers', 'kode'));
        $this->assertTrue(Schema::hasColumns('suppliers', [
            'nama',
            'kontak',
            'telepon',
            'email',
            'alamat',
            'is_aktif',
            'deleted_at',
        ]));
    }

    public function test_create_request_adds_a_supplier_to_master_data(): void
    {
        $user = $this->createUserWithPermissions(['supplier.create']);

        $this->actingAs($user)
            ->post(route('master.supplier.store'), [
                'nama' => 'Supplier Satu',
                'kontak' => 'Budi',
                'telepon' => '08123456789',
                'email' => 'sales@example.test',
                'alamat' => 'Jl. Contoh No. 1',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $supplier = Supplier::query()->where('nama', 'Supplier Satu')->firstOrFail();
        $this->assertDatabaseHas('suppliers', [
            'id_supplier' => $supplier->id_supplier,
            'kontak' => 'Budi',
            'telepon' => '08123456789',
            'email' => 'sales@example.test',
            'alamat' => 'Jl. Contoh No. 1',
        ]);
    }

    public function test_read_request_shows_a_supplier_in_its_master_data_tab(): void
    {
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Baca',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.read']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'supplier']))
            ->assertOk()
            ->assertSee($supplier->nama)
            ->assertSee((string) $supplier->id_supplier)
            ->assertDontSee('Kode Supplier');
    }

    public function test_update_request_changes_supplier_contact_details(): void
    {
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Satu',
            'email' => 'sales@example.test',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.update']);

        $this->actingAs($user)
            ->put(route('master.supplier.update', $supplier), [
                'nama' => 'Supplier Baru',
                'kontak' => 'Siti',
                'telepon' => '021777888',
                'email' => 'contact@example.test',
                'alamat' => 'Jl. Baru No. 2',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $this->assertDatabaseHas('suppliers', [
            'id_supplier' => $supplier->id_supplier,
            'nama' => 'Supplier Baru',
            'kontak' => 'Siti',
            'telepon' => '021777888',
            'email' => 'contact@example.test',
            'alamat' => 'Jl. Baru No. 2',
        ]);
    }

    public function test_toggle_request_deactivates_a_supplier(): void
    {
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Status',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.update']);

        $this->actingAs($user)
            ->patch(route('master.supplier.toggle', $supplier))
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $this->assertDatabaseHas('suppliers', ['id_supplier' => $supplier->id_supplier, 'is_aktif' => false]);
    }

    public function test_delete_request_soft_deletes_a_supplier(): void
    {
        $supplier = Supplier::query()->create([
            'nama' => 'Supplier Hapus',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.delete']);

        $this->actingAs($user)
            ->delete(route('master.supplier.destroy', $supplier))
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $this->assertSoftDeleted($supplier);
    }

    public function test_supplier_creation_rejects_an_invalid_email_address(): void
    {
        $user = $this->createUserWithPermissions(['supplier.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.supplier.store'), [
                'nama' => 'Supplier Tidak Valid',
                'email' => 'bukan-email',
            ])
            ->assertSessionHasErrors(['email']);

        $this->assertDatabaseMissing('suppliers', ['nama' => 'Supplier Tidak Valid']);
    }

    public function test_supplier_creation_enforces_database_field_lengths(): void
    {
        $user = $this->createUserWithPermissions(['supplier.create']);

        $this->actingAs($user)
            ->from(route('master.barang.index'))
            ->post(route('master.supplier.store'), [
                'nama' => str_repeat('a', 181),
                'kontak' => str_repeat('b', 121),
                'telepon' => str_repeat('1', 41),
                'email' => str_repeat('c', 143).'@example.test',
                'alamat' => str_repeat('d', 1001),
            ])
            ->assertSessionHasErrors(['nama', 'kontak', 'telepon', 'email', 'alamat']);

        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_user_without_supplier_permission_cannot_create_supplier(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('master.supplier.store'), ['nama' => 'Tidak Diizinkan'])
            ->assertForbidden();
    }
}
