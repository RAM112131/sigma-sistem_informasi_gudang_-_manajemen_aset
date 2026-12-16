<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class SupplierControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_adds_a_supplier_to_master_data(): void
    {
        $user = $this->createUserWithPermissions(['supplier.create']);

        $this->actingAs($user)
            ->post(route('master.supplier.store'), [
                'kode' => 'supp-1',
                'nama' => 'Supplier Satu',
                'email' => 'sales@example.test',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $supplier = Supplier::query()->where('kode', 'SUPP-1')->firstOrFail();
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'email' => 'sales@example.test']);
    }

    public function test_read_request_shows_a_supplier_in_its_master_data_tab(): void
    {
        $supplier = Supplier::query()->create([
            'kode' => 'SUPP-READ',
            'nama' => 'Supplier Baca',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.read']);

        $this->actingAs($user)
            ->get(route('master.barang.index', ['tab' => 'supplier']))
            ->assertOk()
            ->assertSee($supplier->nama);
    }

    public function test_update_request_changes_supplier_contact_details(): void
    {
        $supplier = Supplier::query()->create([
            'kode' => 'SUPP-1',
            'nama' => 'Supplier Satu',
            'email' => 'sales@example.test',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.update']);

        $this->actingAs($user)
            ->put(route('master.supplier.update', $supplier), [
                'kode' => 'supp-1',
                'nama' => 'Supplier Baru',
                'email' => 'contact@example.test',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'nama' => 'Supplier Baru',
            'email' => 'contact@example.test',
        ]);
    }

    public function test_toggle_request_deactivates_a_supplier(): void
    {
        $supplier = Supplier::query()->create([
            'kode' => 'SUPP-TOGGLE',
            'nama' => 'Supplier Status',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['supplier.update']);

        $this->actingAs($user)
            ->patch(route('master.supplier.toggle', $supplier))
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_aktif' => false]);
    }

    public function test_delete_request_soft_deletes_a_supplier(): void
    {
        $supplier = Supplier::query()->create([
            'kode' => 'SUPP-DELETE',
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

    public function test_user_without_supplier_permission_cannot_create_supplier(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('master.supplier.store'), ['nama' => 'Tidak Diizinkan'])
            ->assertForbidden();
    }
}
