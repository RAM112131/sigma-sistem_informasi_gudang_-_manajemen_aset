<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use Illuminate\Database\Seeder;

class BarangSeeder extends Seeder
{
    public function run(): void
    {
        $satuanKg = Satuan::where('nama', 'Kilogram')->first();
        $satuanPcs = Satuan::where('nama', 'Pieces')->first();
        $satuanEkor = Satuan::where('nama', 'Ekor')->first();
        $satuanRoll = Satuan::where('nama', 'Roll')->first();
        $satuanTabung = Satuan::where('nama', 'Tabung')->first();
        $satuanBalok = Satuan::where('nama', 'Balok')->first();
        $satuanPack = Satuan::where('nama', 'Pack')->first();

        $katOlahan = KategoriBarang::where('nama', 'Bumbu & Bahan Olahan')->first();
        $katKemasan = KategoriBarang::where('nama', 'Bahan Pelengkap & Kemasan')->first();
        $katAyamSukahati = KategoriBarang::where('nama', 'Karkas Ayam & Parting Sukahati')->first();
        $katStoreRitel = KategoriBarang::where('nama', 'Produk Olahan Frozen Ritel')->first();
        $katTamansariAyam = KategoriBarang::where('nama', 'Ayam Pejantan & Ceker Tamansari')->first();

        $itemsData = [
            ['kode' => 'BM-001', 'nama' => 'Bumbu Marinasi Ayam Frozen', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanKg?->getKey(), 'minimum_stok' => 30],
            ['kode' => 'PL-012', 'nama' => 'Plastik Vacuum Roll 20x30 cm', 'kategori_id' => $katKemasan?->getKey(), 'satuan_id' => $satuanRoll?->getKey(), 'minimum_stok' => 20],
            ['kode' => 'BB-004', 'nama' => 'Gas Elpiji 12 kg Industri', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanTabung?->getKey(), 'minimum_stok' => 5],
            ['kode' => 'ES-001', 'nama' => 'Es Batu Kristal Balok', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanBalok?->getKey(), 'minimum_stok' => 25],

            ['kode' => 'STR-001', 'nama' => 'Paket Ayam Marinasi Ritel 500g', 'kategori_id' => $katStoreRitel?->getKey(), 'satuan_id' => $satuanPack?->getKey(), 'minimum_stok' => 20],
            ['kode' => 'STR-002', 'nama' => 'Nugget Ayam Taman Hati 250g', 'kategori_id' => $katStoreRitel?->getKey(), 'satuan_id' => $satuanPack?->getKey(), 'minimum_stok' => 15],
            ['kode' => 'STR-003', 'nama' => 'Sosis Ayam Crispy Premium 500g', 'kategori_id' => $katStoreRitel?->getKey(), 'satuan_id' => $satuanPack?->getKey(), 'minimum_stok' => 25],
            ['kode' => 'STR-004', 'nama' => 'Beras Super Premium 5Kg', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanPack?->getKey(), 'minimum_stok' => 30],
            ['kode' => 'STR-005', 'nama' => 'Minyak Goreng Sawit 1L', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanPcs?->getKey(), 'minimum_stok' => 40],
            ['kode' => 'STR-006', 'nama' => 'Bumbu Marinasi Ayam Special 1Kg', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanKg?->getKey(), 'minimum_stok' => 50],
            ['kode' => 'STR-007', 'nama' => 'Deterjen Bubuk Sanitasi 800g', 'kategori_id' => $katKemasan?->getKey(), 'satuan_id' => $satuanPack?->getKey(), 'minimum_stok' => 10],
            ['kode' => 'STR-008', 'nama' => 'Air Mineral Botol 600ml', 'kategori_id' => $katOlahan?->getKey(), 'satuan_id' => $satuanPcs?->getKey(), 'minimum_stok' => 50],
            ['kode' => 'STR-009', 'nama' => 'Kertas Etiket Label Produk Roll', 'kategori_id' => $katKemasan?->getKey(), 'satuan_id' => $satuanRoll?->getKey(), 'minimum_stok' => 15],

            ['kode' => 'SKH-001', 'nama' => 'Ayam Broiler Karkas Frozen', 'kategori_id' => $katAyamSukahati?->getKey(), 'satuan_id' => $satuanEkor?->getKey(), 'minimum_stok' => 100],
            ['kode' => 'SKH-002', 'nama' => 'Daging Fillet Dada Ayam', 'kategori_id' => $katAyamSukahati?->getKey(), 'satuan_id' => $satuanKg?->getKey(), 'minimum_stok' => 50],
            ['kode' => 'SKH-003', 'nama' => 'Sayap Ayam Segar Parting', 'kategori_id' => $katAyamSukahati?->getKey(), 'satuan_id' => $satuanKg?->getKey(), 'minimum_stok' => 40],
            ['kode' => 'SKH-004', 'nama' => 'Hati & Ampela Ayam Pack', 'kategori_id' => $katAyamSukahati?->getKey(), 'satuan_id' => $satuanPack?->getKey(), 'minimum_stok' => 30],
            ['kode' => 'TMS-001', 'nama' => 'Ayam Pejantan Segar Tamansari', 'kategori_id' => $katTamansariAyam?->getKey(), 'satuan_id' => $satuanEkor?->getKey(), 'minimum_stok' => 60],
            ['kode' => 'TMS-002', 'nama' => 'Ceker Ayam Olahan Bersih', 'kategori_id' => $katTamansariAyam?->getKey(), 'satuan_id' => $satuanKg?->getKey(), 'minimum_stok' => 35],
        ];

        foreach ($itemsData as $item) {
            if ($item['kategori_id'] && $item['satuan_id']) {
                Barang::query()->updateOrCreate(
                    ['kode' => $item['kode']],
                    [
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
