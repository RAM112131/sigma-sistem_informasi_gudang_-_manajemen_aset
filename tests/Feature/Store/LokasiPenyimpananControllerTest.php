<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\LokasiPenyimpanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class LokasiPenyimpananControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_create_request_adds_a_storage_location_to_the_assigned_store(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-LOCATION', 'Tamanhati Store Lokasi', 'store');
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->post(route('store.lokasi.store'), [
                'kode' => 'rak-a1',
                'nama' => 'Rak A1',
                'keterangan' => 'Area bahan kering',
            ])
            ->assertRedirect(route('store.stok.index', ['tab' => 'lokasi_penyimpanan']));

        $this->assertDatabaseHas('lokasi_penyimpanan', [
            'unit_bisnis_id' => $store->id,
            'kode' => 'RAK-A1',
            'nama' => 'Rak A1',
        ]);
    }

    public function test_read_request_shows_storage_locations_in_the_stock_menu(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-READ', 'Tamanhati Store Baca', 'store');
        $location = LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $store->id,
            'kode' => 'RAK-BACA',
            'nama' => 'Lokasi Baca',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.read'], unitBisnis: $store);

        $this->actingAs($user)
            ->get(route('store.stok.index', ['tab' => 'lokasi_penyimpanan']))
            ->assertOk()
            ->assertSee($location->nama);
    }

    public function test_update_request_changes_a_storage_location(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-UPDATE', 'Tamanhati Store Update', 'store');
        $location = LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $store->id,
            'kode' => 'RAK-UPDATE',
            'nama' => 'Rak Lama',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->put(route('store.lokasi.update', $location), [
                'kode' => 'rak-update',
                'nama' => 'Rak Baru',
                'keterangan' => 'Penyimpanan dingin',
            ])
            ->assertRedirect(route('store.stok.index', ['tab' => 'lokasi_penyimpanan']));

        $this->assertDatabaseHas('lokasi_penyimpanan', [
            'id' => $location->id,
            'kode' => 'RAK-UPDATE',
            'nama' => 'Rak Baru',
            'keterangan' => 'Penyimpanan dingin',
        ]);
    }

    public function test_toggle_request_deactivates_a_storage_location(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-TOGGLE', 'Tamanhati Store Toggle', 'store');
        $location = LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $store->id,
            'kode' => 'RAK-TOGGLE',
            'nama' => 'Rak Status',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->patch(route('store.lokasi.toggle', $location))
            ->assertRedirect(route('store.stok.index', ['tab' => 'lokasi_penyimpanan']));

        $this->assertDatabaseHas('lokasi_penyimpanan', [
            'id' => $location->id,
            'is_aktif' => false,
        ]);
    }

    public function test_delete_request_soft_deletes_an_unused_storage_location(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE-DELETE', 'Tamanhati Store Hapus', 'store');
        $location = LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $store->id,
            'kode' => 'RAK-HAPUS',
            'nama' => 'Rak Hapus',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $store);

        $this->actingAs($user)
            ->delete(route('store.lokasi.destroy', $location))
            ->assertRedirect(route('store.stok.index', ['tab' => 'lokasi_penyimpanan']));

        $this->assertSoftDeleted($location);
    }

    public function test_user_cannot_update_a_storage_location_from_another_store(): void
    {
        $assignedStore = $this->createUnitBisnis('TEST-STORE-ASSIGNED', 'Tamanhati Store Assigned', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Tamanhati Store Other', 'store');
        $location = LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'kode' => 'RAK-OTHER',
            'nama' => 'Rak Unit Lain',
            'is_aktif' => true,
        ]);
        $user = $this->createUserWithPermissions(['store_stok.create'], unitBisnis: $assignedStore);

        $this->actingAs($user)
            ->put(route('store.lokasi.update', $location), [
                'kode' => 'RAK-OTHER',
                'nama' => 'Rak Diubah',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('lokasi_penyimpanan', [
            'id' => $location->id,
            'nama' => 'Rak Unit Lain',
        ]);
    }
}
