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

    public function test_supplier_can_be_created_updated_and_deleted_from_master_data_menu(): void
    {
        $user = $this->createUserWithPermissions(['supplier.create', 'supplier.update', 'supplier.delete']);

        $this->actingAs($user)
            ->post(route('master.supplier.store'), [
                'kode' => 'supp-1',
                'nama' => 'Supplier Satu',
                'email' => 'sales@example.test',
            ])
            ->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $supplier = Supplier::query()->where('kode', 'SUPP-1')->firstOrFail();
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'email' => 'sales@example.test']);

        $this->put(route('master.supplier.update', $supplier), [
            'kode' => 'supp-1',
            'nama' => 'Supplier Baru',
            'email' => 'contact@example.test',
        ])->assertRedirect(route('master.barang.index', ['tab' => 'supplier']));

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'nama' => 'Supplier Baru',
            'email' => 'contact@example.test',
        ]);

        $this->delete(route('master.supplier.destroy', $supplier))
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
