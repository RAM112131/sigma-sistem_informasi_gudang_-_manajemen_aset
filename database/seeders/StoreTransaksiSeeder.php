<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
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
                ['nama' => 'Tamanhati Store', 'keterangan' => 'Unit Bisnis Tamanhati Store', 'is_aktif' => true]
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

        $transactionDate = now();
        $suppliers = [
            'PT Surya Cipta Packaging' => Supplier::query()->firstOrCreate(
                ['nama' => 'PT Surya Cipta Packaging'],
                ['is_aktif' => true],
            ),
            'CV Pangan Taman Hati' => Supplier::query()->firstOrCreate(
                ['nama' => 'CV Pangan Taman Hati'],
                ['is_aktif' => true],
            ),
        ];
        $receiptSpecs = [
            [
                'nomor' => 'RCV-STR-SEED-001',
                'supplier' => 'PT Surya Cipta Packaging',
                'pemesan' => 'Bagian Store',
                'pengambil_barang' => 'Budi Kurir',
                'metode_pembayaran' => 'Transfer',
                'catatan' => 'Data demo penerimaan Store pertama.',
                'items' => [
                    ['kode' => 'PL-012', 'qty' => 50, 'qty_real' => 50, 'qty_return' => 0, 'cost' => 45000],
                    ['kode' => 'STR-004', 'qty' => 20, 'qty_real' => 20, 'qty_return' => 0, 'cost' => 68000],
                    ['kode' => 'STR-005', 'qty' => 30, 'qty_real' => 29, 'qty_return' => 1, 'cost' => 17500],
                    ['kode' => 'STR-006', 'qty' => 25, 'qty_real' => 25, 'qty_return' => 0, 'cost' => 32000],
                    ['kode' => 'STR-008', 'qty' => 60, 'qty_real' => 60, 'qty_return' => 0, 'cost' => 3500],
                ],
            ],
            [
                'nomor' => 'RCV-STR-SEED-002',
                'supplier' => 'CV Pangan Taman Hati',
                'pemesan' => 'Operasional Store',
                'pengambil_barang' => 'Sari Logistik',
                'metode_pembayaran' => 'Tunai',
                'catatan' => 'Data demo penerimaan Store kedua.',
                'items' => [
                    ['kode' => 'STR-002', 'qty' => 40, 'qty_real' => 40, 'qty_return' => 0, 'cost' => 24000],
                    ['kode' => 'STR-003', 'qty' => 35, 'qty_real' => 35, 'qty_return' => 0, 'cost' => 29000],
                    ['kode' => 'STR-007', 'qty' => 30, 'qty_real' => 30, 'qty_return' => 0, 'cost' => 21000],
                    ['kode' => 'STR-009', 'qty' => 15, 'qty_real' => 15, 'qty_return' => 0, 'cost' => 15000],
                    ['kode' => 'BM-001', 'qty' => 18, 'qty_real' => 17, 'qty_return' => 1, 'cost' => 68000],
                ],
            ],
        ];

        foreach ($receiptSpecs as $receiptSpec) {
            $supplier = $suppliers[$receiptSpec['supplier']];
            $penerimaan = Penerimaan::query()->updateOrCreate(
                [
                    'unit_bisnis_id' => $storeUnit->id,
                    'nomor_penerimaan' => $receiptSpec['nomor'],
                ],
                [
                    'sumber_penerimaan' => 'supplier',
                    'supplier_id' => $supplier->getKey(),
                    'pemesan' => $receiptSpec['pemesan'],
                    'pengambil_barang' => $receiptSpec['pengambil_barang'],
                    'metode_pembayaran' => $receiptSpec['metode_pembayaran'],
                    'tanggal_penerimaan' => $transactionDate->toDateString(),
                    'status' => 'posted',
                    'dicatat_oleh' => $adminStore->id,
                    'posted_by' => $adminStore->id,
                    'posted_at' => $transactionDate,
                    'catatan' => $receiptSpec['catatan'],
                ],
            );

            foreach ($receiptSpec['items'] as $urutan => $itemSpec) {
                $barang = Barang::query()->where('kode', $itemSpec['kode'])->first();
                if (! $barang instanceof Barang) {
                    continue;
                }

                $qtyReal = (float) $itemSpec['qty_real'];
                $qtyReturn = (float) $itemSpec['qty_return'];
                DetailPenerimaan::query()->updateOrCreate(
                    [
                        'penerimaan_id' => $penerimaan->id,
                        'barang_id' => $barang->id,
                    ],
                    [
                        'deskripsi_barang' => $barang->nama,
                        'qty_receipt' => $itemSpec['qty'],
                        'qty_real' => $qtyReal,
                        'qty_return' => $qtyReturn,
                        'kondisi' => $qtyReturn > 0 ? 'Sebagian Return' : 'Baik',
                        'satuan_id' => $barang->satuan_id,
                        'cost' => $itemSpec['cost'],
                        'total_netto' => ($qtyReal - $qtyReturn) * $itemSpec['cost'],
                        'pemakai' => 'Store',
                        'urutan_sumber' => $urutan + 1,
                    ],
                );
            }
        }

        $expenseSpecs = [
            [
                'nomor' => 'OUT-STR-SEED-001',
                'pemohon' => 'Operasional Store',
                'petugas' => 'Budi Store',
                'nomor_bukti_asal' => 'SJ-STR-SEED-001',
                'catatan' => 'Data demo pengeluaran Store pertama.',
                'items' => [
                    ['kode' => 'STR-004', 'qty' => 3, 'hpp' => 68000, 'keterangan' => 'Distribusi operasional'],
                    ['kode' => 'STR-005', 'qty' => 6, 'hpp' => 17500, 'keterangan' => 'Kebutuhan dapur Store'],
                    ['kode' => 'STR-006', 'qty' => 4, 'hpp' => 32000, 'keterangan' => 'Kebutuhan produksi'],
                    ['kode' => 'STR-008', 'qty' => 12, 'hpp' => 3500, 'keterangan' => 'Konsumsi harian'],
                    ['kode' => 'PL-012', 'qty' => 5, 'hpp' => 45000, 'keterangan' => 'Kemasan produk'],
                ],
            ],
            [
                'nomor' => 'OUT-STR-SEED-002',
                'pemohon' => 'Gudang Umum',
                'petugas' => 'Sari Logistik',
                'nomor_bukti_asal' => 'SJ-STR-SEED-002',
                'catatan' => 'Data demo pengeluaran Store kedua.',
                'items' => [
                    ['kode' => 'STR-002', 'qty' => 8, 'hpp' => 24000, 'keterangan' => 'Pengiriman ke unit tujuan'],
                    ['kode' => 'STR-003', 'qty' => 7, 'hpp' => 29000, 'keterangan' => 'Pengiriman ke unit tujuan'],
                    ['kode' => 'STR-007', 'qty' => 6, 'hpp' => 21000, 'keterangan' => 'Kebutuhan sanitasi'],
                    ['kode' => 'STR-009', 'qty' => 4, 'hpp' => 15000, 'keterangan' => 'Kebutuhan etiket'],
                    ['kode' => 'BM-001', 'qty' => 3, 'hpp' => 68000, 'keterangan' => 'Kebutuhan produksi'],
                ],
            ],
        ];

        foreach ($expenseSpecs as $expenseSpec) {
            $pengeluaran = Pengeluaran::query()->updateOrCreate(
                ['nomor_pengeluaran' => $expenseSpec['nomor']],
                [
                    'unit_bisnis_id' => $storeUnit->id,
                    'jenis_penerima' => 'karyawan',
                    'tanggal_pengeluaran' => $transactionDate->toDateString(),
                    'sumber_pencatatan' => 'dokumen_internal',
                    'nomor_bukti_asal' => $expenseSpec['nomor_bukti_asal'],
                    'tanggal_bukti_asal' => $transactionDate->toDateString(),
                    'pemohon' => $expenseSpec['pemohon'],
                    'petugas' => $expenseSpec['petugas'],
                    'catatan' => $expenseSpec['catatan'],
                    'status' => 'posted',
                    'dicatat_oleh' => $adminStore->id,
                    'posted_by' => $adminStore->id,
                    'posted_at' => $transactionDate,
                ],
            );

            foreach ($expenseSpec['items'] as $itemSpec) {
                $barang = Barang::query()->where('kode', $itemSpec['kode'])->first();
                if (! $barang instanceof Barang) {
                    continue;
                }

                DetailPengeluaran::query()->updateOrCreate(
                    [
                        'pengeluaran_id' => $pengeluaran->id,
                        'barang_id' => $barang->id,
                    ],
                    [
                        'qty' => $itemSpec['qty'],
                        'satuan_id' => $barang->satuan_id,
                        'keterangan_detail' => $itemSpec['keterangan'],
                        'kategori_penggunaan' => 'operasional',
                        'hpp_unit_snapshot' => $itemSpec['hpp'],
                        'hpp_unit_saat_transaksi' => $itemSpec['hpp'],
                        'nilai_pengeluaran' => $itemSpec['qty'] * $itemSpec['hpp'],
                    ],
                );
            }
        }
    }
}
