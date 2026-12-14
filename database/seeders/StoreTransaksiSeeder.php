<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Database\Seeder;

class StoreTransaksiSeeder extends Seeder
{
    public function run(): void
    {
        $adminStore = User::query()->where('username', 'adminstore')->first() ?? User::query()->first();
        $storeUnit = UnitBisnis::query()->where('kode', 'STR')->first()
            ?? UnitBisnis::query()->firstOrCreate(
                ['kode' => 'STR'],
                ['nama' => 'Tamanhati Store', 'jenis' => 'store', 'alamat' => 'Unit Bisnis Tamanhati Store', 'is_aktif' => true]
            );

        if (! $adminStore instanceof User) {
            return;
        }

        $rakA = LokasiPenyimpanan::query()->firstOrCreate(
            ['unit_bisnis_id' => $storeUnit->id, 'kode' => 'RAK-A'],
            ['nama' => 'Rak A', 'keterangan' => 'Bahan Pokok & Olahan', 'is_aktif' => true]
        );
        $rakB = LokasiPenyimpanan::query()->firstOrCreate(
            ['unit_bisnis_id' => $storeUnit->id, 'kode' => 'RAK-B'],
            ['nama' => 'Rak B', 'keterangan' => 'Kemasan & Etiket', 'is_aktif' => true]
        );
        $rakC = LokasiPenyimpanan::query()->firstOrCreate(
            ['unit_bisnis_id' => $storeUnit->id, 'kode' => 'RAK-C'],
            ['nama' => 'Rak C', 'keterangan' => 'Cold Storage & Sanitasi', 'is_aktif' => true]
        );

        $seedDate = now()->startOfMonth()->toDateString();

        $stockSpecs = [
            ['kode' => 'STR-004', 'qty' => 500, 'hpp' => 68000, 'lokasi' => $rakA],
            ['kode' => 'STR-005', 'qty' => 300, 'hpp' => 17500, 'lokasi' => $rakA],
            ['kode' => 'STR-006', 'qty' => 450, 'hpp' => 32000, 'lokasi' => $rakA],
            ['kode' => 'PL-012',  'qty' => 250, 'hpp' => 45000, 'lokasi' => $rakB],
            ['kode' => 'STR-007', 'qty' => 150, 'hpp' => 21000, 'lokasi' => $rakC],
            ['kode' => 'STR-003', 'qty' => 200, 'hpp' => 29000, 'lokasi' => $rakC],
            ['kode' => 'STR-008', 'qty' => 600, 'hpp' => 3500,  'lokasi' => $rakA],
            ['kode' => 'STR-009', 'qty' => 120, 'hpp' => 15000, 'lokasi' => $rakB],
            ['kode' => 'STR-002', 'qty' => 180, 'hpp' => 24000, 'lokasi' => $rakC],
        ];

        foreach ($stockSpecs as $spec) {
            $barang = Barang::query()->where('kode', $spec['kode'])->first();
            if (! $barang instanceof Barang) {
                continue;
            }

            $stok = Stok::query()->firstOrCreate(
                ['unit_bisnis_id' => $storeUnit->id, 'barang_id' => $barang->id],
                [
                    'lokasi_id' => $spec['lokasi']->id,
                    'qty' => $spec['qty'],
                    'nilai_persediaan' => $spec['qty'] * $spec['hpp'],
                    'hpp_terakhir' => $spec['hpp'],
                    'minimum_stok' => $barang->minimum_stok ?? 10,
                    'is_aktif' => true,
                ]
            );

            $hasOpening = MutasiStok::query()
                ->where('unit_bisnis_id', $storeUnit->id)
                ->where('barang_id', $barang->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->exists();

            if (! $hasOpening) {
                MutasiStok::query()->create([
                    'unit_bisnis_id' => $storeUnit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $stok->lokasi_id,
                    'tanggal' => $seedDate,
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                    'arah' => 'masuk',
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => $spec['qty'],
                    'harga_satuan' => $spec['hpp'],
                    'nilai_mutasi' => $spec['qty'] * $spec['hpp'],
                    'saldo_sebelum' => 0,
                    'saldo_sesudah' => $spec['qty'],
                    'saldo_nilai_setelah' => $spec['qty'] * $spec['hpp'],
                    'keterangan' => 'Saldo awal gudang Store',
                    'created_by' => $adminStore->id,
                    'posted_at' => now(),
                    'status' => 'posted',
                ]);
            }
        }

        $supplier = Supplier::query()->firstOrCreate(
            ['kode' => 'SUP-SCP'],
            ['nama' => 'PT Surya Cipta Packaging', 'is_aktif' => true]
        );

        $plastik = Barang::query()->where('kode', 'PL-012')->first();
        if ($plastik instanceof Barang) {
            $penerimaan = Penerimaan::query()->firstOrCreate(
                ['unit_bisnis_id' => $storeUnit->id, 'nomor_penerimaan' => 'RCV-STR-SEED-001'],
                [
                    'sumber_penerimaan' => 'supplier',
                    'supplier_id' => $supplier->id,
                    'tanggal_penerimaan' => now()->subDays(2)->toDateString(),
                    'status' => 'posted',
                    'dicatat_oleh' => $adminStore->id,
                    'posted_by' => $adminStore->id,
                    'posted_at' => now()->subDays(2),
                    'catatan' => 'Penerimaan awal seeding PRD v0.7',
                ]
            );

            if ($penerimaan->wasRecentlyCreated) {
                DetailPenerimaan::query()->create([
                    'penerimaan_id' => $penerimaan->id,
                    'barang_id' => $plastik->id,
                    'deskripsi_barang' => $plastik->nama,
                    'qty_receipt' => 50,
                    'qty_real' => 50,
                    'qty_return' => 0,
                    'satuan_id' => $plastik->satuan_id,
                    'cost' => 45000,
                    'total_netto' => 2250000,
                    'urutan_sumber' => 1,
                ]);
            }
        }
    }
}
