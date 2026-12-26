<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Models\Barang;
use App\Models\HppHistory;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class DailyHppControllerTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_hpp_harian_lists_only_the_selected_unit_and_date(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-1', 'Gudang Umum Satu');
        $otherUnit = $this->createUnitBisnis('TEST-HPP-GU-2', 'Gudang Umum Dua');
        $category = KategoriBarang::query()->create(['nama' => 'Bahan']);
        $satuan = Satuan::query()->create(['nama' => 'Kg', 'nama_panjang' => 'Kilogram']);
        $barang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-GU-001',
            'nama' => 'Beras',
            'is_aktif' => true,
        ]);
        $otherBarang = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $satuan->getKey(),
            'kode' => 'HPP-GU-002',
            'nama' => 'Gula',
            'is_aktif' => true,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'tanggal_efektif' => '2026-12-10',
            'qty_awal' => 2,
            'nilai_awal' => 200,
            'qty_beli' => 3,
            'nilai_beli' => 315,
            'qty_tersedia' => 5,
            'nilai_tersedia' => 515,
            'hpp_harian' => 103,
            'qty_keluar' => 1,
            'nilai_keluar' => 103,
            'qty_akhir' => 4,
            'nilai_akhir' => 412,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $otherUnit->id,
            'barang_id' => $otherBarang->id,
            'tanggal_efektif' => '2026-12-10',
            'hpp_harian' => 500,
        ]);
        HppHistory::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $otherBarang->id,
            'tanggal_efektif' => '2026-12-09',
            'hpp_harian' => 600,
        ]);
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '2026-12-10']))
            ->assertOk()
            ->assertSee('HPP Harian')
            ->assertSee('Beras')
            ->assertSee('Rp 103,0000')
            ->assertDontSee('Gula');
    }

    public function test_hpp_harian_requires_stock_read_or_update_permission(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-AUTH', 'Gudang Umum HPP');
        $user = $this->createUserWithPermissions(
            ['admin_gu.dashboard'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian'))
            ->assertRedirectToRoute('unit-bisnis.admin-gu.dashboard')
            ->assertSessionHas('error');
    }

    public function test_hpp_harian_validates_the_selected_date(): void
    {
        $unit = $this->createUnitBisnis('TEST-HPP-GU-DATE', 'Gudang Umum HPP Tanggal');
        $user = $this->createUserWithPermissions(
            ['admin_gu.stok.read'],
            roleName: 'Admin Gudang Umum',
            unitBisnis: $unit,
        );

        $this->actingAs($user)
            ->get(route('unit-bisnis.stok.hpp-harian', ['tanggal' => '10-12-2026']))
            ->assertSessionHasErrors('tanggal');
    }
}
