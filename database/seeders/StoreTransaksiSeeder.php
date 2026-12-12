<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\PenerimaanBarangStore;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangDetail;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\TransferBarang;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Database\Seeder;

class StoreTransaksiSeeder extends Seeder
{
    /**
     * Run the database seeds for Store Transactions.
     * Uses users matched to their respective unit & role.
     */
    public function run(): void
    {
        // ── 4 core users untuk testing ──
        $adminStore = User::where('username', 'adminstore')->first()
                        ?? User::query()->orderBy('id')->first();
        $adminGU = User::where('username', 'admingu')->first()
                        ?? User::query()->orderBy('id')->first();
        $recordingGU = User::where('username', 'recordinggu')->first()
                        ?? $adminGU;

        // Alias untuk Tamansari — fallback ke user Sukahati yang ada
        $adminSukahati1 = $adminGU;
        $adminSukahati2 = $recordingGU;
        $adminTamansari1 = $adminGU;
        $adminTamansari2 = $recordingGU;
        $recSukahati1 = $recordingGU;
        $recSukahati2 = $adminGU;
        $recTamansari1 = $recordingGU;
        $recTamansari2 = $adminGU;
        $adminStore2 = $adminStore;

        if (! $adminStore) {
            return;
        }

        // ── Barang ──
        $barangBeras = Barang::where('kode', 'STR-004')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangMinyak = Barang::where('kode', 'STR-005')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangBumbu = Barang::where('kode', 'STR-006')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangPlastik = Barang::where('kode', 'PL-012')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangDeterjen = Barang::where('kode', 'STR-007')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangSosis = Barang::where('kode', 'STR-003')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangAir = Barang::where('kode', 'STR-008')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangEtiket = Barang::where('kode', 'STR-009')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();
        $barangNugget = Barang::where('kode', 'STR-002')->first() ?? Barang::query()->where('scope', 'store')->orderBy('id')->first();

        // ── Satuan ──
        $satuanPcs = Satuan::where('kode', 'PCS')->first() ?? Satuan::first();
        $satuanKg = Satuan::where('kode', 'KG')->first() ?? Satuan::first();
        $satuanPack = Satuan::where('kode', 'PACK')->first() ?? Satuan::first();
        $satuanRoll = Satuan::where('kode', 'ROLL')->first() ?? Satuan::first();

        // ══════════════════════════════════════════════════════════════
        // 1. LOKASI RAK & STOK AWAL GUDANG STORE
        // ══════════════════════════════════════════════════════════════
        $storeUnit = UnitBisnis::query()->firstOrCreate(
            ['nama' => 'Tamanhati Store'],
            ['alamat' => 'Unit Bisnis Tamanhati Store', 'keterangan' => 'Unit bisnis sentral Store.', 'is_aktif' => true]
        );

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

        $stokItems = [
            ['barang' => $barangBeras,    'qty' => 500, 'lokasi' => $rakA],
            ['barang' => $barangMinyak,   'qty' => 300, 'lokasi' => $rakA],
            ['barang' => $barangBumbu,    'qty' => 450, 'lokasi' => $rakA],
            ['barang' => $barangPlastik,  'qty' => 250, 'lokasi' => $rakB],
            ['barang' => $barangDeterjen, 'qty' => 150, 'lokasi' => $rakC],
            ['barang' => $barangSosis,    'qty' => 200, 'lokasi' => $rakC],
            ['barang' => $barangAir,      'qty' => 600, 'lokasi' => $rakA],
            ['barang' => $barangEtiket,   'qty' => 120, 'lokasi' => $rakB],
            ['barang' => $barangNugget,   'qty' => 180, 'lokasi' => $rakC],
        ];

        $seedDate = now()->startOfMonth()->toDateString();

        foreach ($stokItems as $sItem) {
            if (! $sItem['barang']) {
                continue;
            }

            $stok = Stok::query()->firstOrCreate(
                [
                    'unit_bisnis_id' => $storeUnit->id,
                    'barang_id' => $sItem['barang']->id,
                    'lokasi_id' => $sItem['lokasi']->id,
                ],
                [
                    'qty' => $sItem['qty'],
                    'nilai_persediaan' => round($sItem['qty'] * (float) ($sItem['barang']->harga_satuan ?? 0), 4),
                    'hpp_berjalan' => (float) ($sItem['barang']->harga_satuan ?? 0),
                    'hpp_terakhir' => $sItem['barang']->harga_satuan ?? 0,
                    'minimum_stok' => $sItem['barang']->minimum_stok ?? 10,
                    'is_aktif' => true,
                    'status' => 'aktif',
                ]
            );

            $hasOpening = MutasiStok::query()
                ->where('unit_bisnis_id', $storeUnit->id)
                ->where('barang_id', $sItem['barang']->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->exists();

            if (! $hasOpening) {
                MutasiStok::query()->create([
                    'unit_bisnis_id' => $storeUnit->id,
                    'barang_id' => $sItem['barang']->id,
                    'lokasi_id' => $stok->lokasi_id,
                    'tanggal' => $seedDate,
                    'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                    'arah' => MutasiStok::ARAH_MASUK,
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => $sItem['qty'],
                    'nilai_mutasi' => (float) $stok->nilai_persediaan,
                    'saldo_sebelum' => 0,
                    'saldo_sesudah' => $sItem['qty'],
                    'saldo_nilai_setelah' => (float) $stok->nilai_persediaan,
                    'harga_satuan' => $stok->hpp_terakhir,
                    'keterangan' => 'Saldo awal gudang Store',
                    'status' => MutasiStok::STATUS_POSTED,
                    'posted_at' => now(),
                    'created_by' => $adminStore?->id,
                ]);
            }
        }

        // ══════════════════════════════════════════════════════════════
        // 2. PENERIMAAN SUPPLIER KE STORE
        // ══════════════════════════════════════════════════════════════
        PenerimaanBarangStore::firstOrCreate(
            ['nomor_penerimaan' => 'RCV-STR-202609-001'],
            [
                'barang_id' => $barangPlastik?->id ?? $barangBeras->id,
                'qty_diterima' => 200,
                'satuan_id' => $barangPlastik?->satuan_id ?? $satuanRoll->id,
                'po_referensi' => 'PO-STORE-9921',
                'sumber_supplier' => 'PT Surya Cipta Packaging',
                'tanpa_surat_jalan' => false,
                'diterima_oleh' => $adminStore->id,
                'tanggal_diterima' => now()->subDays(3),
            ]
        );

        PenerimaanBarangStore::firstOrCreate(
            ['nomor_penerimaan' => 'RCV-STR-202609-002'],
            [
                'barang_id' => $barangBumbu?->id ?? $barangBeras->id,
                'qty_diterima' => 300,
                'satuan_id' => $barangBumbu?->satuan_id ?? $satuanKg->id,
                'po_referensi' => 'PO-STORE-9925',
                'sumber_supplier' => 'CV Bumbu Nusantara',
                'tanpa_surat_jalan' => false,
                'diterima_oleh' => $adminStore2->id,
                'tanggal_diterima' => now()->subDays(1),
            ]
        );

        PenerimaanBarangStore::firstOrCreate(
            ['nomor_penerimaan' => 'RCV-STR-202609-003'],
            [
                'barang_id' => $barangNugget?->id ?? $barangBeras->id,
                'qty_diterima' => 150,
                'satuan_id' => $barangNugget?->satuan_id ?? $satuanPack->id,
                'po_referensi' => 'PO-STORE-9930',
                'sumber_supplier' => 'PT Boga Prima Ritel',
                'tanpa_surat_jalan' => false,
                'diterima_oleh' => $adminStore->id,
                'tanggal_diterima' => now()->subHours(6),
            ]
        );

        // ══════════════════════════════════════════════════════════════
        // 3. PERMINTAAN DARI UNIT — beragam status & user sesuai unit
        // ══════════════════════════════════════════════════════════════

        // PR-1: REQ-SHT — Dibuat oleh Admin GU Sukahati (Agus)
        // Status: baru — belum diproses
        if ($barangBeras && $barangMinyak) {
            $pr1 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-SHT-30092026822-0001'],
                [
                    'status' => 'baru',
                    'catatan' => 'Kebutuhan beras & minyak goreng dapur utama operasional.',
                    'dibuat_oleh' => $adminSukahati1->id,
                    'created_at' => now()->subHours(4),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr1->id, 'barang_id' => $barangBeras->id],
                ['qty_diminta' => 20, 'qty_diproses' => 0, 'satuan_id' => $barangBeras->satuan_id]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr1->id, 'barang_id' => $barangMinyak->id],
                ['qty_diminta' => 15, 'qty_diproses' => 0, 'satuan_id' => $barangMinyak->satuan_id]
            );
        }

        // PR-2: REQ-SHT — Dibuat oleh Recording GU Sukahati (Budi)
        // Status: baru — belum diproses
        if ($barangBumbu && $barangEtiket) {
            $pr2 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-SHT-30092026615-0002'],
                [
                    'status' => 'baru',
                    'catatan' => 'Bumbu marinasi & etiket label untuk batch produksi pagi.',
                    'dibuat_oleh' => $recSukahati1->id,
                    'created_at' => now()->subHours(2),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr2->id, 'barang_id' => $barangBumbu->id],
                ['qty_diminta' => 25, 'qty_diproses' => 0, 'satuan_id' => $barangBumbu->satuan_id]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr2->id, 'barang_id' => $barangEtiket->id],
                ['qty_diminta' => 10, 'qty_diproses' => 0, 'satuan_id' => $barangEtiket->satuan_id]
            );
        }

        // PR-3: REQ-SHT — Dibuat oleh Recording GU Sukahati (Fitri)
        // Status: diproses — sebagian terpenuhi
        if ($barangPlastik && $barangBumbu) {
            $pr3 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-SHT-30092026338-0003'],
                [
                    'status' => 'diproses',
                    'catatan' => 'Stok kemasan vacuum & bumbu marinasi produksi.',
                    'dibuat_oleh' => $recSukahati2->id,
                    'created_at' => now()->subHours(12),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr3->id, 'barang_id' => $barangPlastik->id],
                ['qty_diminta' => 50, 'qty_diproses' => 25, 'satuan_id' => $barangPlastik->satuan_id]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr3->id, 'barang_id' => $barangBumbu->id],
                ['qty_diminta' => 30, 'qty_diproses' => 30, 'satuan_id' => $barangBumbu->satuan_id]
            );

            TransferBarang::firstOrCreate(
                ['nomor_sj' => 'OUT-20260930-001'],
                [
                    'permintaan_barang_id' => $pr3->id,
                    'barang_id' => $barangBumbu->id,
                    'qty_diminta' => 30,
                    'qty_dikirim' => 30,
                    'qty_diterima' => 0,
                    'status' => 'dikirim',
                    'supir_pengantar' => 'Rahmat (Driver Armada #02)',
                    'dikirim_oleh' => $adminStore->id,
                    'dikirim_at' => now()->subHours(2),
                ]
            );
        }

        // PR-4: REQ-TMS — Dibuat oleh Admin GU Tamansari (Dedi)
        // Status: baru — belum diproses
        if ($barangDeterjen && $barangAir) {
            $pr4 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-TMS-30092026911-0001'],
                [
                    'status' => 'baru',
                    'catatan' => 'Permintaan kebutuhan kebersihan & konsumsi area potong Tamansari.',
                    'dibuat_oleh' => $adminTamansari1->id,
                    'created_at' => now()->subHours(2),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr4->id, 'barang_id' => $barangDeterjen->id],
                ['qty_diminta' => 10, 'qty_diproses' => 0, 'satuan_id' => $barangDeterjen->satuan_id]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr4->id, 'barang_id' => $barangAir->id],
                ['qty_diminta' => 24, 'qty_diproses' => 0, 'satuan_id' => $barangAir->satuan_id]
            );
        }

        // PR-5: REQ-TMS — Dibuat oleh Recording GU Tamansari (Joko)
        // Status: baru
        if ($barangNugget) {
            $pr5 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-TMS-30092026503-0002'],
                [
                    'status' => 'baru',
                    'catatan' => 'Kebutuhan nugget untuk display outlet Tamansari.',
                    'dibuat_oleh' => $recTamansari1->id,
                    'created_at' => now()->subHour(),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr5->id, 'barang_id' => $barangNugget->id],
                ['qty_diminta' => 30, 'qty_diproses' => 0, 'satuan_id' => $barangNugget->satuan_id]
            );
        }

        // PR-6: REQ-SHT — Dibuat oleh Admin GU Sukahati (Wati)
        // Status: selesai — terpenuhi penuh
        if ($barangAir) {
            $pr6 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-SHT-29092026744-0001'],
                [
                    'status' => 'selesai',
                    'catatan' => 'Pasokan air minum konsumsi staf shift malam.',
                    'dibuat_oleh' => $adminSukahati2->id,
                    'created_at' => now()->subDays(1),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr6->id, 'barang_id' => $barangAir->id],
                ['qty_diminta' => 50, 'qty_diproses' => 50, 'satuan_id' => $barangAir->satuan_id]
            );
            TransferBarang::firstOrCreate(
                ['nomor_sj' => 'OUT-20260929-001'],
                [
                    'permintaan_barang_id' => $pr6->id,
                    'barang_id' => $barangAir->id,
                    'qty_diminta' => 50,
                    'qty_dikirim' => 50,
                    'qty_diterima' => 50,
                    'status' => 'diterima',
                    'supir_pengantar' => 'Budi (Kurir Internal)',
                    'dikirim_oleh' => $adminStore->id,
                    'diterima_oleh' => $adminSukahati1->id,
                    'dikirim_at' => now()->subDays(1),
                    'diterima_at' => now()->subHours(20),
                ]
            );
        }

        // PR-7: REQ-TMS — Dibuat oleh Recording GU Tamansari (Nurul)
        // Status: selesai
        if ($barangMinyak) {
            $pr7 = PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-TMS-29092026281-0001'],
                [
                    'status' => 'selesai',
                    'catatan' => 'Minyak goreng untuk kebutuhan pengolahan harian.',
                    'dibuat_oleh' => $recTamansari2->id,
                    'created_at' => now()->subDays(1)->subHours(3),
                ]
            );
            PermintaanBarangDetail::firstOrCreate(
                ['permintaan_barang_id' => $pr7->id, 'barang_id' => $barangMinyak->id],
                ['qty_diminta' => 20, 'qty_diproses' => 20, 'satuan_id' => $barangMinyak->satuan_id]
            );
            TransferBarang::firstOrCreate(
                ['nomor_sj' => 'OUT-20260929-002'],
                [
                    'permintaan_barang_id' => $pr7->id,
                    'barang_id' => $barangMinyak->id,
                    'qty_diminta' => 20,
                    'qty_dikirim' => 20,
                    'qty_diterima' => 20,
                    'status' => 'diterima',
                    'supir_pengantar' => 'Hartono (Driver Armada #03)',
                    'dikirim_oleh' => $adminStore2->id,
                    'diterima_oleh' => $adminTamansari1->id,
                    'dikirim_at' => now()->subDays(1),
                    'diterima_at' => now()->subDays(1)->addHours(3),
                ]
            );
        }

        // PR-8: REQ-SHT — Dibuat oleh Admin GU Sukahati (Agus)
        // Status: ditolak
        if ($barangSosis) {
            PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-SHT-28092026112-0001'],
                [
                    'status' => 'ditolak',
                    'catatan' => 'Stok sosis crispy untuk promo akhir bulan.',
                    'alasan_penolakan' => 'Stok sosis sedang di-quarantine oleh tim QC pabrik. Harap ajukan ulang pekan depan.',
                    'dibuat_oleh' => $adminSukahati1->id,
                    'created_at' => now()->subDays(2),
                ]
            );
        }

        // PR-9: REQ-TMS — Dibuat oleh Admin GU Tamansari (Sri)
        // Status: ditolak
        if ($barangBeras) {
            PermintaanBarang::firstOrCreate(
                ['nomor_pr' => 'REQ-TMS-28092026445-0001'],
                [
                    'status' => 'ditolak',
                    'catatan' => 'Beras untuk konsumsi karyawan shift malam.',
                    'alasan_penolakan' => 'Kuota beras bulan ini sudah terpenuhi. Ajukan di awal bulan berikutnya.',
                    'dibuat_oleh' => $adminTamansari2->id,
                    'created_at' => now()->subDays(2)->subHours(5),
                ]
            );
        }
    }
}
