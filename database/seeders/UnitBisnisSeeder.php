<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MutasiStok;
use App\Models\PeriodeStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Database\Seeder;

class UnitBisnisSeeder extends Seeder
{
    public function run(): void
    {
        $userAdmin = User::query()->where('username', 'admingu')->first() ?? User::query()->first();

        $satuanKg = Satuan::firstOrCreate(['kode' => 'KG'], ['nama' => 'Kilogram', 'is_aktif' => true]);
        $satuanEkor = Satuan::firstOrCreate(['kode' => 'EKOR'], ['nama' => 'Ekor', 'is_aktif' => true]);
        $satuanPack = Satuan::firstOrCreate(['kode' => 'PACK'], ['nama' => 'Pack', 'is_aktif' => true]);
        $satuanRoll = Satuan::firstOrCreate(['kode' => 'ROLL'], ['nama' => 'Roll', 'is_aktif' => true]);
        $satuanPcs = Satuan::firstOrCreate(['kode' => 'PCS'], ['nama' => 'Pieces', 'is_aktif' => true]);
        $satuanLiter = Satuan::firstOrCreate(['kode' => 'LITER'], ['nama' => 'Liter', 'is_aktif' => true]);
        $satuanBalok = Satuan::firstOrCreate(['kode' => 'BALOK'], ['nama' => 'Balok', 'is_aktif' => true]);

        $katKarkas = KategoriBarang::firstOrCreate(['nama' => 'Karkas Ayam & Parting Sukahati'], ['is_aktif' => true]);
        $katBumbu = KategoriBarang::firstOrCreate(['nama' => 'Bumbu & Bahan Olahan'], ['is_aktif' => true]);
        $katKemasan = KategoriBarang::firstOrCreate(['nama' => 'Bahan Pelengkap & Kemasan'], ['is_aktif' => true]);
        $katBakar = KategoriBarang::firstOrCreate(['nama' => 'Bahan Bakar & Energi'], ['is_aktif' => true]);

        $sukahatiItems = [
            ['kode' => 'SKH-001', 'nama' => 'Ayam Broiler Karkas Frozen', 'kategori_id' => $katKarkas->id, 'satuan_id' => $satuanEkor->id, 'minimum_stok' => 100, 'stok_awal' => 120, 'hpp' => 32000],
            ['kode' => 'SKH-002', 'nama' => 'Daging Fillet Dada Ayam', 'kategori_id' => $katKarkas->id, 'satuan_id' => $satuanKg->id, 'minimum_stok' => 50, 'stok_awal' => 45, 'hpp' => 48000],
            ['kode' => 'SKH-003', 'nama' => 'Sayap Ayam Segar Parting', 'kategori_id' => $katKarkas->id, 'satuan_id' => $satuanKg->id, 'minimum_stok' => 40, 'stok_awal' => 85, 'hpp' => 36000],
            ['kode' => 'SKH-004', 'nama' => 'Hati & Ampela Ayam Pack', 'kategori_id' => $katKarkas->id, 'satuan_id' => $satuanPack->id, 'minimum_stok' => 30, 'stok_awal' => 15, 'hpp' => 18000],
            ['kode' => 'BMB-MRN-001', 'nama' => 'Bumbu Marinasi Original', 'kategori_id' => $katBumbu->id, 'satuan_id' => $satuanKg->id, 'minimum_stok' => 10, 'stok_awal' => 24, 'hpp' => 34000],
            ['kode' => 'KMS-VAC-021', 'nama' => 'Plastik Vacuum Roll 20x30 cm', 'kategori_id' => $katKemasan->id, 'satuan_id' => $satuanRoll->id, 'minimum_stok' => 10, 'stok_awal' => 18, 'hpp' => 45000],
            ['kode' => 'KMS-KRD-005', 'nama' => 'Kardus Packing Sukahati', 'kategori_id' => $katKemasan->id, 'satuan_id' => $satuanPcs->id, 'minimum_stok' => 50, 'stok_awal' => 150, 'hpp' => 6500],
            ['kode' => 'BBM-SLR-012', 'nama' => 'Solar Industri Genset RPA', 'kategori_id' => $katBakar->id, 'satuan_id' => $satuanLiter->id, 'minimum_stok' => 30, 'stok_awal' => 85, 'hpp' => 14500],
            ['kode' => 'ES-BLK-001', 'nama' => 'Es Balok Pendingin Karkas', 'kategori_id' => $katKemasan->id, 'satuan_id' => $satuanBalok->id, 'minimum_stok' => 5, 'stok_awal' => 12, 'hpp' => 15000],
            ['kode' => 'BMB-TPG-010', 'nama' => 'Tepung Bumbu Serbaguna', 'kategori_id' => $katBumbu->id, 'satuan_id' => $satuanKg->id, 'minimum_stok' => 15, 'stok_awal' => 36, 'hpp' => 19000],
        ];

        $sukahatiUnit = UnitBisnis::query()->where('kode', 'SKH')->first()
            ?? UnitBisnis::query()->firstOrCreate(
                ['kode' => 'SKH'],
                ['nama' => 'Sukahati', 'jenis' => 'gudang_umum', 'alamat' => 'Unit Bisnis Sukahati', 'is_aktif' => true]
            );

        PeriodeStok::query()->firstOrCreate(
            ['unit_bisnis_id' => $sukahatiUnit->id, 'kode_periode' => now()->format('Y-m')],
            [
                'tanggal_mulai' => now()->startOfMonth()->toDateString(),
                'tanggal_selesai' => now()->endOfMonth()->toDateString(),
                'status' => 'aktif',
                'dibuka_oleh' => $userAdmin?->id,
            ]
        );

        foreach ($sukahatiItems as $item) {
            $barang = Barang::query()->updateOrCreate(
                ['kode' => $item['kode']],
                [
                    'scope' => 'unit_bisnis',
                    'nama' => $item['nama'],
                    'kategori_id' => $item['kategori_id'],
                    'satuan_id' => $item['satuan_id'],
                    'minimum_stok' => $item['minimum_stok'],
                    'is_aktif' => true,
                ]
            );

            $stok = Stok::query()->updateOrCreate(
                ['unit_bisnis_id' => $sukahatiUnit->id, 'barang_id' => $barang->id],
                [
                    'lokasi_id' => null,
                    'qty' => $item['stok_awal'],
                    'nilai_persediaan' => $item['stok_awal'] * $item['hpp'],
                    'hpp_terakhir' => $item['hpp'],
                    'minimum_stok' => $item['minimum_stok'],
                    'is_aktif' => true,
                ]
            );

            MutasiStok::query()->firstOrCreate(
                [
                    'unit_bisnis_id' => $sukahatiUnit->id,
                    'barang_id' => $barang->id,
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                ],
                [
                    'lokasi_id' => null,
                    'tanggal' => now()->startOfMonth()->toDateString(),
                    'arah' => 'masuk',
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => $item['stok_awal'],
                    'harga_satuan' => $item['hpp'],
                    'nilai_mutasi' => $item['stok_awal'] * $item['hpp'],
                    'saldo_sebelum' => 0,
                    'saldo_sesudah' => $item['stok_awal'],
                    'saldo_nilai_setelah' => $item['stok_awal'] * $item['hpp'],
                    'keterangan' => 'Saldo awal gudang unit Sukahati',
                    'created_by' => $userAdmin?->id,
                    'posted_at' => now(),
                    'status' => 'posted',
                ]
            );
        }
    }
}
