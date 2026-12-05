<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MasterBarang;
use App\Models\Satuan;
use Illuminate\Database\Seeder;

class BarangSeeder extends Seeder
{
    /**
     * Run the database seeds for Barang (Master Items).
     */
    public function run(): void
    {
        $satuanKg = Satuan::where('kode', 'KG')->first();
        $satuanPcs = Satuan::where('kode', 'PCS')->first();
        $satuanEkor = Satuan::where('kode', 'EKOR')->first();
        $satuanRoll = Satuan::where('kode', 'ROLL')->first();
        $satuanTabung = Satuan::where('kode', 'TABUNG')->first();
        $satuanBalok = Satuan::where('kode', 'BALOK')->first();
        $satuanPack = Satuan::where('kode', 'PACK')->first();

        $katOlahan = KategoriBarang::where('nama', 'Bumbu & Bahan Olahan')->first();
        $katKemasan = KategoriBarang::where('nama', 'Bahan Pelengkap & Kemasan')->first();
        $katAyamSukahati = KategoriBarang::where('nama', 'Karkas Ayam & Parting Sukahati')->first();
        $katStoreRitel = KategoriBarang::where('nama', 'Produk Olahan Frozen Ritel')->first();
        $katTamansariAyam = KategoriBarang::where('nama', 'Ayam Pejantan & Ceker Tamansari')->first();

        $itemsData = [
            // Global Master Items (Holding / Shared)
            ['kode' => 'BM-001', 'nama' => 'Bumbu Marinasi Ayam Frozen', 'scope' => null, 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanKg?->id, 'minimum_stok' => 30],
            ['kode' => 'PL-012', 'nama' => 'Plastik Vacuum Roll 20x30 cm', 'scope' => null, 'kategori_id' => $katKemasan?->id, 'satuan_id' => $satuanRoll?->id, 'minimum_stok' => 20],
            ['kode' => 'BB-004', 'nama' => 'Gas Elpiji 12 kg Industri', 'scope' => null, 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanTabung?->id, 'minimum_stok' => 5],
            ['kode' => 'ES-001', 'nama' => 'Es Batu Kristal Balok', 'scope' => null, 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanBalok?->id, 'minimum_stok' => 25],

            // Gudang Store Armada Items (Stocked in Store)
            ['kode' => 'STR-001', 'nama' => 'Paket Ayam Marinasi Ritel 500g', 'scope' => 'store', 'kategori_id' => $katStoreRitel?->id, 'satuan_id' => $satuanPack?->id, 'minimum_stok' => 20],
            ['kode' => 'STR-002', 'nama' => 'Nugget Ayam Taman Hati 250g', 'scope' => 'store', 'kategori_id' => $katStoreRitel?->id, 'satuan_id' => $satuanPack?->id, 'minimum_stok' => 15],
            ['kode' => 'STR-003', 'nama' => 'Sosis Ayam Crispy Premium 500g', 'scope' => 'store', 'kategori_id' => $katStoreRitel?->id, 'satuan_id' => $satuanPack?->id, 'minimum_stok' => 25],
            ['kode' => 'STR-004', 'nama' => 'Beras Super Premium 5Kg', 'scope' => 'store', 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanPack?->id, 'minimum_stok' => 30],
            ['kode' => 'STR-005', 'nama' => 'Minyak Goreng Sawit 1L', 'scope' => 'store', 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanPcs?->id, 'minimum_stok' => 40],
            ['kode' => 'STR-006', 'nama' => 'Bumbu Marinasi Ayam Special 1Kg', 'scope' => 'store', 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanKg?->id, 'minimum_stok' => 50],
            ['kode' => 'STR-007', 'nama' => 'Deterjen Bubuk Sanitasi 800g', 'scope' => 'store', 'kategori_id' => $katKemasan?->id, 'satuan_id' => $satuanPack?->id, 'minimum_stok' => 10],
            ['kode' => 'STR-008', 'nama' => 'Air Mineral Botol 600ml', 'scope' => 'store', 'kategori_id' => $katOlahan?->id, 'satuan_id' => $satuanPcs?->id, 'minimum_stok' => 50],
            ['kode' => 'STR-009', 'nama' => 'Kertas Etiket Label Produk Roll', 'scope' => 'store', 'kategori_id' => $katKemasan?->id, 'satuan_id' => $satuanRoll?->id, 'minimum_stok' => 15],

            // Unit Bisnis Items
            ['kode' => 'SKH-001', 'nama' => 'Ayam Broiler Karkas Frozen', 'scope' => 'unit_bisnis', 'kategori_id' => $katAyamSukahati?->id, 'satuan_id' => $satuanEkor?->id, 'minimum_stok' => 100],
            ['kode' => 'SKH-002', 'nama' => 'Daging Fillet Dada Ayam', 'scope' => 'unit_bisnis', 'kategori_id' => $katAyamSukahati?->id, 'satuan_id' => $satuanKg?->id, 'minimum_stok' => 50],
            ['kode' => 'SKH-003', 'nama' => 'Sayap Ayam Segar Parting', 'scope' => 'unit_bisnis', 'kategori_id' => $katAyamSukahati?->id, 'satuan_id' => $satuanKg?->id, 'minimum_stok' => 40],
            ['kode' => 'SKH-004', 'nama' => 'Hati & Ampela Ayam Pack', 'scope' => 'unit_bisnis', 'kategori_id' => $katAyamSukahati?->id, 'satuan_id' => $satuanPack?->id, 'minimum_stok' => 30],
            ['kode' => 'TMS-001', 'nama' => 'Ayam Pejantan Segar Tamansari', 'scope' => 'unit_bisnis', 'kategori_id' => $katTamansariAyam?->id, 'satuan_id' => $satuanEkor?->id, 'minimum_stok' => 60],
            ['kode' => 'TMS-002', 'nama' => 'Ceker Ayam Olahan Bersih', 'scope' => 'unit_bisnis', 'kategori_id' => $katTamansariAyam?->id, 'satuan_id' => $satuanKg?->id, 'minimum_stok' => 35],
        ];

        foreach ($itemsData as $item) {
            if ($item['kategori_id'] && $item['satuan_id']) {
                $masterBarang = MasterBarang::updateOrCreate(
                    ['kode' => $item['kode']],
                    [
                        'nama' => $item['nama'],
                        'kategori_id' => $item['kategori_id'],
                        'satuan_id' => $item['satuan_id'],
                        'is_aktif' => true,
                    ],
                );

                if ($item['scope'] !== null) {
                    Barang::updateOrCreate(
                        ['scope' => $item['scope'], 'kode' => $item['kode']],
                        [
                            'master_barang_id' => $masterBarang->id,
                            'nama' => $item['nama'],
                            'kategori_id' => $item['kategori_id'],
                            'satuan_id' => $item['satuan_id'],
                            'minimum_stok' => $item['minimum_stok'],
                            'is_aktif' => true,
                        ],
                    );
                }
            }
        }
    }
}
