# Integrated Warehouse Management System (IWMS)

## Rancangan Menu dan Urutan Implementasi — Versi 1.2

Dokumen ini memperbarui rancangan menu v1.1 dengan urutan implementasi bertahap. Satu menu/sub-menu menjadi satu unit implementasi dan satu gerbang pengujian. Detail metode kerja dan test gate ada di `ROADMAP_IWMS_BERTAHAP_LARAVEL_BOOST.md`.

## 1. Struktur menu berdasarkan role

### 1.1 Super Admin

1. Dashboard Global
2. Manajemen Pengguna
3. Role dan Permission
4. Master Data
   - Supplier
   - Barang
   - Kategori Barang
   - Satuan
   - Gudang
   - Unit Bisnis
   - Divisi/Pemakai
5. Manajemen Organisasi dan penempatan user
6. Monitoring transaksi lintas gudang
7. Konfigurasi sistem
8. Audit Log dan Audit Transaksi (audit log read-only dari UI)

### 1.2 SVP

1. Dashboard Approval
2. Approval Permintaan Internal Store
   - Dari Admin GU
   - Dari Recording
3. Approval PO Supplier dari Admin GU
4. Riwayat Approval
5. Monitoring status PO, pengiriman, dan penerimaan
6. Laporan ringkas pembelian dan permintaan

### 1.3 Admin Gudang Umum

1. Dashboard GU
2. Purchase Order
   - PO Supplier
   - Permintaan/PO Internal Store
   - Riwayat dokumen
3. Monitoring
   - Penerimaan Supplier
   - Penerimaan dari Store
   - Pengeluaran Recording
   - Stok GU dan stok minimum
4. Inventory
   - Stok dan kartu stok
   - Barang masuk/keluar
   - Stock Opname dan penyesuaian
5. HPP dan Nilai Persediaan
6. Rekapitulasi
   - Rekap Pembelian
   - Rekap Pengeluaran per Divisi/Pemakai
   - Stok Harian/Bulanan
   - HPP dan Nilai Persediaan
   - Retur dan Selisih
7. Master Data sesuai permission
8. Utilitas KWH
9. Laporan dan Export

### 1.4 Recording

1. Dashboard Operasional
2. Permintaan Barang ke Store
3. Status Approval dan Pemenuhan
4. Penerimaan Barang
   - Penerimaan Supplier berdasarkan PO
   - Penerimaan dari Store
   - Penerimaan sebagian dan pencatatan selisih
5. Pengeluaran ke Divisi/Pemakai
6. Pengembalian sisa barang
7. Inventory GU dan Kartu Stok (read-only sesuai izin)
8. Laporan Operasional
9. Input fisik Stock Opname (jika disetujui sebagai tanggung jawab Recording)

### 1.5 Admin Gudang Store

1. Dashboard Store
2. Antrean Permintaan yang Sudah Disetujui SVP
3. Picking dan Pemenuhan
4. Surat Jalan dan Pengiriman (termasuk parsial)
5. Inventory Store dan Kartu Stok
6. Penerimaan Supplier Store
7. Transfer dan Riwayat Pengiriman
8. Laporan Stok dan Pemenuhan

## 2. Urutan implementasi per menu

| Urutan | Menu/unit kerja | Role utama | Status awal |
|---|---|---|---|
| 0 | Audit baseline, keputusan bisnis, peta dependensi | Developer/pemilik proses | Perlu dikerjakan |
| 1A | Master Data — Supplier | Super Admin | Perlu audit lalu implementasi |
| 1B | Master Data — Satuan dan Kategori | Super Admin | Perlu audit |
| 1C | Master Data — Barang | Super Admin | Fondasi tersedia; perlu audit dan test |
| 1D | Master Data — Gudang, Unit Bisnis, Divisi/Pemakai | Super Admin | Fondasi sebagian tersedia; perlu audit |
| 2 | Admin GU — PO Supplier | Admin GU | Belum lengkap |
| 3 | SVP — Approval PO Supplier | SVP | Belum dikerjakan |
| 4 | Recording — Penerimaan Supplier berdasarkan PO | Recording | Perlu integrasi PO |
| 5A | Inventory — Kartu Stok dan Mutasi Kuantitas | Recording/Admin GU/Admin Store | Fondasi tersedia; perlu audit |
| 5B | Inventory — HPP Moving Weighted Average | Sistem/Admin GU | Belum dikerjakan penuh |
| 6 | Permintaan Store sampai penerimaan GU | Admin GU/Recording/SVP/Admin Store | Approval internal Tahap 1 sudah dibuat; perlu regresi end-to-end |
| 7 | Recording — Pengeluaran Divisi/Pemakai | Recording | Fondasi tersedia; perlu audit |
| 8A | Admin GU — Rekap Pembelian | Admin GU | Perlu validasi terhadap workbook |
| 8B | Admin GU — Rekap Pengeluaran | Admin GU | Perlu validasi terhadap workbook |
| 8C | Admin GU — Rekap Stok/HPP | Admin GU | Perlu validasi terhadap workbook |
| 9 | Stock Opname dan Penyesuaian | Recording/Admin GU | Fondasi tersedia; alur pengesahan perlu konfirmasi |
| 10 | Retur Supplier | Admin GU/Recording | Belum dipastikan |
| 11 | KWH | Petugas yang ditetapkan | Perlu keputusan dan implementasi |
| 12 | Dashboard dan Laporan per Role | Semua role | Dilakukan setelah transaksi sumber stabil |
| 13 | Audit transaksi, periode dan koreksi | Super Admin/Admin GU | Audit log read-only tersedia; audit transaksi perlu dilengkapi |
| 14 | Uji integrasi lintas role dan persiapan produksi | Semua role | Belum dikerjakan |

## 3. Ketentuan pengujian

Setiap menu diuji secara terpisah sebelum berpindah ke menu berikutnya. Minimal test mencakup:

- Hak akses menu dan tindakan per role.
- Validasi input dan pesan kesalahan.
- Skenario berhasil dan gagal.
- Batas akses data antar gudang.
- Konsistensi transaksi dan saldo stok/nilai jika terdampak.
- Audit trail untuk aksi penting.
- Regresi pada menu yang terhubung.
- Pemeriksaan UI/browser jika tersedia.

Laravel Boost digunakan untuk eksplorasi kode, route, skema, dokumentasi, log, dan browser tools yang tersedia. PHPUnit tetap menjadi test otomatis utama. Jangan menyebut menu lulus jika test yang relevan belum dijalankan.

## 4. Aturan proses yang dipertahankan

1. PO Supplier dan permintaan internal Store adalah dokumen berbeda.
2. PO Supplier Admin GU wajib melalui approval SVP sebelum dikirim ke supplier.
3. Permintaan internal Store dari Admin GU dan Recording wajib melalui approval SVP.
4. Admin Store hanya memproses permintaan internal yang telah disetujui.
5. Pengiriman Store dan penerimaan GU adalah kejadian terpisah.
6. Recording mencatat kuantitas fisik yang benar-benar diterima dan dikeluarkan.
7. Rekap pengeluaran per divisi berasal dari transaksi Recording, bukan input ulang Admin GU.
8. Satu kode barang digunakan lintas gudang; saldo disimpan per gudang.
9. Koreksi transaksi yang sudah disahkan harus memiliki alasan dan jejak audit.
10. Jalur transfer legacy harus ditinjau agar tidak menjadi jalur bypass approval tanpa sengaja.

## 5. Keputusan bisnis yang masih diperlukan

- Apakah HPP Store dan GU dihitung terpisah atau bersama?
- Apakah dasar HPP menggunakan harga PO, invoice, atau harga penerimaan aktual?
- Bagaimana menangani penerimaan lebih/kurang dari PO?
- Bagaimana mekanisme retur supplier?
- Siapa yang input fisik opname dan siapa yang mengesahkan?
- Apakah Store hanya melayani GU atau unit bisnis lain juga?
- Siapa petugas input KWH?
- Apa definisi kuantitas fisik/real dan nilai netto di workbook?
- Bagaimana aturan penutupan periode dan koreksi transaksi?

## 6. Referensi

- `ROADMAP_IWMS_BERTAHAP_LARAVEL_BOOST.md` — panduan siklus kerja, pemakaian Boost, test gate, dan urutan detail.
- `IWMS_IMPLEMENTASI_TAHAP_1.md` — catatan perubahan yang sudah diterapkan pada Tahap 1.
- `AGENTS.md` — arsitektur dan aturan teknis proyek.
