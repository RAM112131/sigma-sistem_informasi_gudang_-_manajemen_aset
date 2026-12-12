<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\LokasiPenyimpanan;
use App\Models\MasterBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Database\Seeder;

class UnitBisnisSeeder extends Seeder
{
    /**
     * Seed realistic master items and initial stock for Unit Bisnis (RPA Sukahati & RPA Tamansari).
     */
    public function run(): void
    {
        $userAdmin = User::where('username', 'admingu')->first()
            ?? User::query()->orderBy('id')->first();

        // Bersihkan data sampah test jika ada
        Barang::whereIn('kode', ['ADSFWEE', 'TEST BARANG'])->forceDelete();

        // Satuan
        $satuanKg = Satuan::firstOrCreate(['kode' => 'KG'], ['nama' => 'Kilogram', 'is_aktif' => true]);
        $satuanEkor = Satuan::firstOrCreate(['kode' => 'EKOR'], ['nama' => 'Ekor', 'is_aktif' => true]);
        $satuanPack = Satuan::firstOrCreate(['kode' => 'PACK'], ['nama' => 'Pack', 'is_aktif' => true]);
        $satuanRoll = Satuan::firstOrCreate(['kode' => 'ROLL'], ['nama' => 'Roll', 'is_aktif' => true]);
        $satuanPcs = Satuan::firstOrCreate(['kode' => 'PCS'], ['nama' => 'Pieces', 'is_aktif' => true]);
        $satuanLiter = Satuan::firstOrCreate(['kode' => 'LITER'], ['nama' => 'Liter', 'is_aktif' => true]);
        $satuanBalok = Satuan::firstOrCreate(['kode' => 'BALOK'], ['nama' => 'Balok', 'is_aktif' => true]);

        // Kategori
        $katKarkas = KategoriBarang::firstOrCreate(
            ['nama' => 'Karkas Ayam & Parting Sukahati'],
            ['is_aktif' => true]
        );
        $katBumbu = KategoriBarang::firstOrCreate(
            ['nama' => 'Bumbu & Bahan Olahan'],
            ['is_aktif' => true]
        );
        $katKemasan = KategoriBarang::firstOrCreate(
            ['nama' => 'Bahan Pelengkap & Kemasan'],
            ['is_aktif' => true]
        );
        $katBakar = KategoriBarang::firstOrCreate(
            ['nama' => 'Bahan Bakar & Energi'],
            ['is_aktif' => true]
        );

        $sukahatiItems = [
            [
                'kode' => 'SKH-001',
                'nama' => 'Ayam Broiler Karkas Frozen',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanEkor->id,
                'minimum_stok' => 100,
                'stok_awal' => 120,
            ],
            [
                'kode' => 'SKH-002',
                'nama' => 'Daging Fillet Dada Ayam',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 50,
                'stok_awal' => 45,
            ],
            [
                'kode' => 'SKH-003',
                'nama' => 'Sayap Ayam Segar Parting',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 40,
                'stok_awal' => 85,
            ],
            [
                'kode' => 'SKH-004',
                'nama' => 'Hati & Ampela Ayam Pack',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanPack->id,
                'minimum_stok' => 30,
                'stok_awal' => 15,
            ],
            [
                'kode' => 'TMS-002',
                'nama' => 'Ceker Ayam Olahan Bersih',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 35,
                'stok_awal' => 60,
            ],
            [
                'kode' => 'BMB-MRN-001',
                'nama' => 'Bumbu Marinasi Original',
                'kategori_id' => $katBumbu->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 10,
                'stok_awal' => 24,
            ],
            [
                'kode' => 'KMS-VAC-021',
                'nama' => 'Plastik Vacuum Roll 20x30 cm',
                'kategori_id' => $katKemasan->id,
                'satuan_id' => $satuanRoll->id,
                'minimum_stok' => 10,
                'stok_awal' => 18,
            ],
            [
                'kode' => 'KMS-KRD-005',
                'nama' => 'Kardus Packing Sukahati',
                'kategori_id' => $katKemasan->id,
                'satuan_id' => $satuanPcs->id,
                'minimum_stok' => 50,
                'stok_awal' => 150,
            ],
            [
                'kode' => 'BBM-SLR-012',
                'nama' => 'Solar Industri Genset RPA',
                'kategori_id' => $katBakar->id,
                'satuan_id' => $satuanLiter->id,
                'minimum_stok' => 30,
                'stok_awal' => 85,
            ],
            [
                'kode' => 'ES-BLK-001',
                'nama' => 'Es Balok Pendingin Karkas',
                'kategori_id' => $katKemasan->id,
                'satuan_id' => $satuanBalok->id,
                'minimum_stok' => 5,
                'stok_awal' => 12,
            ],
            [
                'kode' => 'BMB-TPG-010',
                'nama' => 'Tepung Bumbu Serbaguna',
                'kategori_id' => $katBumbu->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 15,
                'stok_awal' => 36,
            ],
        ];

        $sukahatiUnit = UnitBisnis::query()->firstOrCreate(
            ['nama' => 'Sukahati'],
            ['alamat' => 'Unit Bisnis Sukahati', 'keterangan' => 'Unit bisnis gudang umum Sukahati.', 'is_aktif' => true]
        );
        $sukahatiLokasi = LokasiPenyimpanan::defaultForUnit($sukahatiUnit->id);

        foreach ($sukahatiItems as $item) {
            $master = MasterBarang::firstOrCreate(
                ['kode' => $item['kode']],
                [
                    'nama' => $item['nama'],
                    'kategori_id' => $item['kategori_id'],
                    'satuan_id' => $item['satuan_id'],
                    'is_aktif' => true,
                ]
            );

            $barang = Barang::updateOrCreate(
                [
                    'scope' => 'unit_bisnis',
                    'kode' => $item['kode'],
                ],
                [
                    'master_barang_id' => $master->id,
                    'nama' => $item['nama'],
                    'kategori_id' => $item['kategori_id'],
                    'satuan_id' => $item['satuan_id'],
                    'minimum_stok' => $item['minimum_stok'],
                    'is_aktif' => true,
                ]
            );

            $harga = (float) ($barang->harga_satuan ?? 0);
            $qty = (float) $item['stok_awal'];

            $stok = Stok::query()->updateOrCreate(
                [
                    'unit_bisnis_id' => $sukahatiUnit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $sukahatiLokasi->id,
                ],
                [
                    'qty' => $qty,
                    'nilai_persediaan' => round($qty * $harga, 4),
                    'hpp_berjalan' => $harga,
                    'hpp_terakhir' => $harga,
                    'minimum_stok' => $item['minimum_stok'],
                    'is_aktif' => true,
                    'status' => 'aktif',
                ]
            );

            MutasiStok::query()->firstOrCreate(
                [
                    'unit_bisnis_id' => $sukahatiUnit->id,
                    'barang_id' => $barang->id,
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                ],
                [
                    'lokasi_id' => $sukahatiLokasi->id,
                    'tanggal' => '2026-10-01',
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                    'arah' => MutasiStok::ARAH_MASUK,
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => $qty,
                    'nilai_mutasi' => round($qty * $harga, 4),
                    'saldo_sebelum' => 0,
                    'saldo_sesudah' => $qty,
                    'saldo_nilai_setelah' => round($qty * $harga, 4),
                    'harga_satuan' => $harga,
                    'keterangan' => 'Saldo awal opname fisik gudang unit',
                    'status' => MutasiStok::STATUS_POSTED,
                    'posted_at' => now(),
                    'created_by' => $userAdmin?->id,
                ]
            );
        }

        $tamansariItems = [
            [
                'kode' => 'TMS-001',
                'nama' => 'Ayam Pejantan Segar Tamansari',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanEkor->id,
                'minimum_stok' => 60,
                'stok_awal' => 80,
            ],
            [
                'kode' => 'TMS-002',
                'nama' => 'Ceker Ayam Olahan Bersih',
                'kategori_id' => $katKarkas->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 35,
                'stok_awal' => 50,
            ],
            [
                'kode' => 'BMB-MRN-001',
                'nama' => 'Bumbu Marinasi Original',
                'kategori_id' => $katBumbu->id,
                'satuan_id' => $satuanKg->id,
                'minimum_stok' => 10,
                'stok_awal' => 20,
            ],
        ];

        $tamansariUnit = UnitBisnis::query()->firstOrCreate(
            ['nama' => 'Tamansari'],
            ['alamat' => 'Unit Bisnis Tamansari', 'keterangan' => 'Unit bisnis gudang umum Tamansari.', 'is_aktif' => true]
        );
        $tamansariLokasi = LokasiPenyimpanan::defaultForUnit($tamansariUnit->id);

        foreach ($tamansariItems as $item) {
            $master = MasterBarang::firstOrCreate(
                ['kode' => $item['kode']],
                [
                    'nama' => $item['nama'],
                    'kategori_id' => $item['kategori_id'],
                    'satuan_id' => $item['satuan_id'],
                    'is_aktif' => true,
                ]
            );

            $barang = Barang::updateOrCreate(
                [
                    'scope' => 'unit_bisnis',
                    'kode' => $item['kode'],
                ],
                [
                    'master_barang_id' => $master->id,
                    'nama' => $item['nama'],
                    'kategori_id' => $item['kategori_id'],
                    'satuan_id' => $item['satuan_id'],
                    'minimum_stok' => $item['minimum_stok'],
                    'is_aktif' => true,
                ]
            );

            $harga = (float) ($barang->harga_satuan ?? 0);
            $qty = (float) $item['stok_awal'];

            $stok = Stok::query()->updateOrCreate(
                [
                    'unit_bisnis_id' => $tamansariUnit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $tamansariLokasi->id,
                ],
                [
                    'qty' => $qty,
                    'nilai_persediaan' => round($qty * $harga, 4),
                    'hpp_berjalan' => $harga,
                    'hpp_terakhir' => $harga,
                    'minimum_stok' => $item['minimum_stok'],
                    'is_aktif' => true,
                    'status' => 'aktif',
                ]
            );

            MutasiStok::query()->firstOrCreate(
                [
                    'unit_bisnis_id' => $tamansariUnit->id,
                    'barang_id' => $barang->id,
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                ],
                [
                    'lokasi_id' => $tamansariLokasi->id,
                    'tanggal' => '2026-10-01',
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                    'arah' => MutasiStok::ARAH_MASUK,
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => $qty,
                    'nilai_mutasi' => round($qty * $harga, 4),
                    'saldo_sebelum' => 0,
                    'saldo_sesudah' => $qty,
                    'saldo_nilai_setelah' => round($qty * $harga, 4),
                    'harga_satuan' => $harga,
                    'keterangan' => 'Saldo awal opname fisik unit Tamansari',
                    'status' => MutasiStok::STATUS_POSTED,
                    'posted_at' => now(),
                    'created_by' => $userAdmin?->id,
                ]
            );
        }
    }
}
