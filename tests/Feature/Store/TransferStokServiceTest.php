<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Barang;
use App\Models\DetailPembelian;
use App\Models\KategoriBarang;
use App\Models\Pembelian;
use App\Models\Satuan;
use App\Models\Stok;
use App\Services\Store\TransferStokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Concerns\CreatesMenuUsers;
use Tests\TestCase;

final class TransferStokServiceTest extends TestCase
{
    use CreatesMenuUsers;
    use RefreshDatabase;

    public function test_transfer_from_po_uses_only_own_store_hpp_and_scopes_pos_by_target_store(): void
    {
        $store = $this->createUnitBisnis('TEST-STORE', 'Tamanhati Store', 'store');
        $otherStore = $this->createUnitBisnis('TEST-STORE-OTHER', 'Mitra Store Lain', 'store');
        $gu = $this->createUnitBisnis('TEST-GU', 'Gudang Umum', 'gudang_umum');
        $category = KategoriBarang::query()->create(['nama' => 'Perkakas']);
        $unitOfMeasure = Satuan::query()->create(['nama' => 'Pcs', 'nama_panjang' => 'Pcs']);

        $barangTanpaHpp = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'TRF-STORE-HPP-001',
            'nama' => 'Tang',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);
        $barangDenganHpp = Barang::query()->create([
            'kategori_id' => $category->getKey(),
            'satuan_id' => $unitOfMeasure->getKey(),
            'kode' => 'TRF-STORE-HPP-002',
            'nama' => 'Palu',
            'harga_satuan' => 1000,
            'is_aktif' => true,
        ]);

        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barangTanpaHpp->id,
            'qty' => 10,
            'nilai_persediaan' => 0,
            'hpp_terakhir' => 0,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $store->id,
            'barang_id' => $barangDenganHpp->id,
            'qty' => 10,
            'nilai_persediaan' => 25000,
            'hpp_terakhir' => 2500,
            'is_aktif' => true,
        ]);
        Stok::query()->create([
            'unit_bisnis_id' => $otherStore->id,
            'barang_id' => $barangTanpaHpp->id,
            'qty' => 10,
            'nilai_persediaan' => 90000,
            'hpp_terakhir' => 9000,
            'is_aktif' => true,
        ]);

        $po = Pembelian::query()->create([
            'nomor_po' => 'PO-TRF-STORE-001',
            'unit_bisnis_id' => $gu->id,
            'tujuan_type' => 'internal_store',
            'tujuan_unit_bisnis_id' => $store->id,
            'tanggal' => '2026-12-16',
            'status' => 'DISETUJUI',
        ]);
        DetailPembelian::query()->create([
            'pembelian_id' => $po->id,
            'barang_id' => $barangTanpaHpp->id,
            'satuan_id' => $unitOfMeasure->getKey(),
            'qty_diminta' => 2,
            'estimasi_harga' => 5000,
        ]);
        DetailPembelian::query()->create([
            'pembelian_id' => $po->id,
            'barang_id' => $barangDenganHpp->id,
            'satuan_id' => $unitOfMeasure->getKey(),
            'qty_diminta' => 3,
            'estimasi_harga' => 7000,
        ]);

        $actor = $this->createUserWithPermissions(['store_transfer.create'], unitBisnis: $store);
        $service = app(TransferStokService::class);

        $this->assertCount(1, $service->listApprovedInternalStorePos($store));
        $this->assertCount(0, $service->listApprovedInternalStorePos($otherStore));

        $transfer = $service->createFromPo($store, $actor, $po);

        $this->assertDatabaseHas('detail_transfer_stoks', [
            'transfer_stok_id' => $transfer->id,
            'barang_id' => $barangTanpaHpp->id,
            'qty_dikirim' => 2,
            'hpp_asal_snapshot' => 0,
        ]);
        $this->assertDatabaseHas('detail_transfer_stoks', [
            'transfer_stok_id' => $transfer->id,
            'barang_id' => $barangDenganHpp->id,
            'qty_dikirim' => 3,
            'hpp_asal_snapshot' => 2500,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $service->createFromPo($otherStore, $actor, $po);
    }
}
