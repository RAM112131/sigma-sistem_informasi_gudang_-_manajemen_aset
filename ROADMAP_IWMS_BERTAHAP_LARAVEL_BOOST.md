# Roadmap Revisi SIGMA2 menjadi IWMS — Bertahap dengan Laravel Boost

**Versi:** 1.0  
**Tanggal:** 30 November 2026  
**Basis:** SIGMA2, `Rancangan_Menu_IWMS_v1.1.md`, `IWMS_IMPLEMENTASI_TAHAP_1.md`, dan aturan proyek pada `AGENTS.md`.

## 1. Tujuan dan cara kerja

Pengembangan IWMS dilakukan bertahap. Satu menu atau satu sub-menu menjadi satu unit pekerjaan dan satu unit pengujian. Menu berikutnya tidak mulai dikembangkan sebelum menu sebelumnya melewati gerbang pengujian dan hasilnya dicatat.

Prinsip:

1. Pertahankan alur dan data SIGMA2 yang sudah berjalan. Perubahan database harus aditif bila memungkinkan.
2. Jangan membangun ulang fitur yang sudah tersedia sebelum audit kode dan pengujian membuktikan bahwa fitur tersebut memang perlu diubah.
3. Ikuti arsitektur proyek: Route middleware → Controller → FormRequest → Service → Eloquent.
4. Controller tipis; query dan aturan bisnis berada di Service. Service tidak menggunakan Request, session, atau auth global.
5. Gunakan Laravel Boost untuk eksplorasi proyek dan pemeriksaan saat pengembangan. Boost bukan pengganti PHPUnit maupun persetujuan pengguna atas keputusan bisnis.
6. Satu menu = satu siklus implementasi dan pengujian. Jika menu memiliki beberapa sub-menu yang saling bergantung, pecah menjadi unit yang lebih kecil.
7. Jangan melanjutkan ke menu berikutnya jika ada kegagalan kritis pada otorisasi, perhitungan stok, nilai persediaan, atau integritas transaksi.
8. Jangan mengarang aturan bisnis yang belum disepakati. Tandai sebagai `BUTUH KEPUTUSAN` dan hentikan bagian yang bergantung padanya.

## 2. Kondisi awal yang menjadi acuan

### Sudah tersedia dari SIGMA2

SIGMA2 telah memiliki fondasi role Super Admin, Admin GU, Recording GU, dan Admin Store; data barang; gudang; permintaan; transfer; penerimaan; pengeluaran; stok opname; laporan; dan beberapa fitur rekonsiliasi.

### Sudah dikerjakan pada Tahap 1

- Approval SVP untuk permintaan internal Store dari Admin GU dan Recording.
- Admin Store hanya dapat memproses permintaan yang sudah disetujui.
- Recording memiliki halaman untuk mengajukan permintaan ke Store.
- Audit log tidak lagi dapat dihapus melalui antarmuka.

### Belum boleh dianggap selesai

- PO supplier end-to-end dan relasi PO dengan penerimaan aktual.
- Master supplier yang lengkap.
- HPP moving weighted average dan riwayat HPP.
- Rekap pembelian/pengeluaran yang tervalidasi terhadap workbook.
- Modul KWH.
- Audit transaksi menyeluruh dan peninjauan jalur transfer legacy.

## 3. Dari mana harus dimulai?

**Mulai dari Tahap 0: baseline dan keputusan bisnis; kemudian Tahap 1: audit serta penyelesaian Master Data.** Jangan langsung membuat PO Supplier.

Alasannya: PO Supplier membutuhkan master supplier, master barang, satuan, gudang tujuan, format nomor dokumen, dan aturan harga. Penerimaan supplier membutuhkan hubungan PO–barang–kuantitas–harga. HPP dan rekap pembelian bergantung pada data penerimaan yang benar. Jika fondasi ini belum jelas, modul PO berisiko harus dibongkar ulang.

Urutan prioritas keseluruhan:

1. Baseline proyek dan keputusan bisnis.
2. Master Data yang menjadi dependensi transaksi.
3. PO Supplier.
4. Approval PO Supplier oleh SVP.
5. Penerimaan Supplier oleh Recording.
6. HPP dan kartu stok bernilai.
7. Permintaan internal Store sampai penerimaan GU (regresi dan penyempurnaan Tahap 1).
8. Pengeluaran GU per divisi/pemakai.
9. Rekap pembelian dan pengeluaran.
10. Stock opname dan penyesuaian.
11. Retur pembelian/pengembalian.
12. KWH.
13. Dashboard dan laporan per role.
14. Audit trail, kontrol periode, dan rekonsiliasi akhir.
15. Uji integrasi menyeluruh dan persiapan produksi.

Urutan rinci dapat berubah jika audit kode menunjukkan menu yang sudah lengkap atau jika keputusan bisnis mengubah dependensi. Setiap perubahan urutan harus dicatat.

## 4. Tahapan implementasi dan unit pengujian

Status awal seluruh tahap setelah Tahap 1 adalah **BELUM DIKERJAKAN / perlu audit kode**. Jangan menganggap fitur yang ada di menu berarti prosesnya sudah lengkap.

| Urutan | Tahap / menu yang dikerjakan | Role utama | Hasil minimum sebelum dinyatakan selesai |
|---|---|---|---|
| 0 | Baseline, audit kode, data, dan keputusan bisnis | Developer / pemilik proses | Peta route-menu-service-model-test; baseline test; daftar keputusan; daftar risiko |
| 1A | Master Data — Supplier | Super Admin, Admin GU (sesuai izin) | CRUD supplier, status aktif, validasi duplikasi, pencarian, otorisasi |
| 1B | Master Data — Satuan dan kategori barang | Super Admin | Relasi konsisten dengan barang lama; validasi pemakaian data |
| 1C | Master Data — Barang | Super Admin | Kode unik, satuan, kategori, status aktif; tidak merusak transaksi historis |
| 1D | Master Data — Gudang dan unit bisnis/divisi/pemakai | Super Admin | Relasi user–gudang–unit; batas akses gudang teruji |
| 2 | Admin GU — Daftar dan pembuatan PO Supplier | Admin GU | Header/detail PO, nomor dokumen, supplier, gudang tujuan, harga dan total tersimpan benar |
| 3 | SVP — Approval PO Supplier | SVP | Antrean, detail, setujui/tolak, catatan, riwayat, larangan self-approval bila relevan |
| 4 | Recording — Penerimaan Supplier berdasarkan PO | Recording | Penerimaan penuh/sebagian, validasi sisa PO, harga aktual, bukti dan selisih |
| 5A | Inventory — Mutasi dan kartu stok kuantitas | Recording, Admin GU, Admin Store | Semua mutasi terlacak dan saldo per gudang konsisten |
| 5B | Inventory — Mesin HPP | Sistem, Admin GU | Moving weighted average, riwayat HPP, nilai stok, kasus pembelian multi-harga |
| 6 | Admin GU/Recording — Permintaan internal Store dan penerimaan GU | Admin GU, Recording, SVP, Admin Store | Alur request → approval → picking → kirim → terima aktual; partial dan selisih |
| 7 | Recording — Pengeluaran ke divisi/pemakai | Recording | Stok berkurang sesuai kuantitas sah; pemakai dan tujuan wajib valid |
| 8A | Admin GU — Rekap Pembelian | Admin GU | Total dan detail sesuai transaksi PO/penerimaan dan definisi workbook |
| 8B | Admin GU — Rekap Pengeluaran | Admin GU | Rekap dari transaksi Recording, tidak ada input ulang/dobel |
| 8C | Admin GU — Rekap Stok/HPP harian dan bulanan | Admin GU | Saldo awal, pembelian, keluar, saldo akhir, HPP, nilai dan pembulatan tervalidasi |
| 9 | Admin GU/Recording — Stock Opname | Recording, Admin GU | Input fisik, verifikasi, persetujuan, selisih, penyesuaian dan audit |
| 10 | Admin GU — Retur pembelian | Admin GU, Recording, SVP bila ditetapkan | Retur terkait penerimaan/PO, stok dan nilai persediaan terkoreksi |
| 11 | Admin GU — KWH | Petugas yang ditetapkan | Meter awal/akhir, LWBP/WBP, tarif, perhitungan dan laporan |
| 12 | Dashboard dan laporan per role | Semua role | Angka bersumber dari transaksi aktual; filter tanggal/gudang dan izin benar |
| 13 | Audit, periode, dan kontrol transaksi | Super Admin, Admin GU | Audit create/update/approve/receive/issue/adjust/void; koreksi beralasan |
| 14 | Uji integrasi dan rilis | Semua role | Skenario lintas role lulus, backup/restore dan deployment checklist selesai |

### Catatan pemecahan unit menu

- Tahap 1A–1D adalah empat unit pekerjaan dan empat gerbang pengujian terpisah.
- PO Supplier dan Approval PO Supplier adalah dua unit terpisah karena role, izin, dan tanggung jawabnya berbeda.
- Penerimaan Supplier adalah unit terpisah dari PO karena pencatatan kuantitas fisik dilakukan Recording.
- Rekap Pembelian, Rekap Pengeluaran, dan Rekap Stok/HPP adalah tiga unit terpisah.
- Dashboard dikerjakan setelah transaksi sumbernya stabil, agar tidak membuat angka statis atau menghitung ulang aturan bisnis.

## 5. Template wajib untuk setiap menu

Sebelum coding, buat catatan menu dengan bagian berikut:

### A. Identitas menu
- Nama menu:
- Route dan nama route saat ini:
- Role yang boleh melihat:
- Role yang boleh membuat/mengubah/menyetujui/membatalkan:
- Status: belum diaudit / tersedia / perlu revisi / baru:

### B. Analisis kode dengan Boost
- Route yang ditemukan:
- Controller dan FormRequest:
- Service yang dipakai:
- Model, relasi, tabel, migration:
- View dan asset frontend:
- Permission/middleware:
- Test yang sudah ada:
- Integrasi atau menu lain yang terdampak:

### C. Aturan bisnis dan acceptance criteria
Tuliskan alur normal, kondisi gagal, batasan status, siapa yang bertanggung jawab, dan apa dampaknya terhadap stok/nilai. Semua kriteria harus dapat diuji.

### D. Rencana perubahan
Daftar file yang akan ditambah/diubah, perubahan skema beserta `down()`, kompatibilitas data lama, dan strategi rollback. Hindari perubahan di luar cakupan menu.

### E. Rencana pengujian
Minimal mencakup:
1. Tampilan/menu dapat dibuka oleh role yang benar.
2. Role tanpa izin mendapat 403 atau redirect sesuai pola aplikasi.
3. Pengguna tidak dapat mengakses data gudang lain.
4. Validasi input gagal dengan respons yang benar.
5. Skenario berhasil.
6. Perubahan status dan transaksi database benar.
7. Saldo stok/nilai tidak berubah jika transaksi gagal.
8. Audit log tercatat untuk aksi penting.
9. Data historis/fitur lama tidak rusak.
10. Uji regresi pada menu yang berhubungan.

### F. Hasil dan keputusan
- Test yang dijalankan dan hasilnya:
- Temuan Boost/browser/log:
- Temuan PHPUnit:
- Temuan manual per role:
- Bug tersisa:
- Keputusan yang menunggu pemilik proses:
- Status gerbang: LULUS / GAGAL / TERTAHAN:

## 6. Cara menggunakan Laravel Boost pada setiap siklus

Gunakan tool Boost yang tersedia di instalasi proyek. Nama tool dapat berbeda menurut versi Boost dan client MCP; periksa daftar tool yang benar-benar tersedia, jangan mengasumsikan nama tool.

### Langkah 1 — Pahami menu yang akan dikerjakan

Minta Boost membantu menemukan dan menjelaskan:
- route terkait menu;
- controller, FormRequest, service, model dan relasi;
- skema tabel dan foreign key;
- view Blade, komponen, JS/CSS;
- permission dan middleware;
- test yang sudah mencakup menu tersebut.

Cocokkan hasilnya dengan source code. Jangan menerima ringkasan AI sebagai bukti tunggal bahwa fitur sudah ada.

### Langkah 2 — Periksa dokumentasi dan versi

Gunakan Laravel Boost docs search untuk memeriksa API Laravel/package yang sesuai versi proyek. Versi runtime proyek tercatat pada `AGENTS.md`; tetap verifikasi `composer.json`, `composer.lock`, dan package yang terpasang sebelum memakai API baru.

### Langkah 3 — Rancang sebelum mengubah

Minta Boost/AI membuat rencana perubahan terbatas pada satu menu. Review sendiri dampak terhadap route lama, role lain, transaksi, data historis, dan skema. Jangan langsung menerapkan perubahan besar tanpa membaca file terkait.

### Langkah 4 — Implementasi

Ikuti pola proyek. Semua penulisan multi-tabel/stok berada dalam `DB::transaction`. Lock baris yang rawan diproses bersamaan. Service menerima input eksplisit dan tidak bergantung pada Request/session/auth global.

### Langkah 5 — Uji menu

Gunakan Boost untuk membantu memeriksa route, skema, log aplikasi, dan perilaku browser jika tool tersebut tersedia. Jalankan pengujian otomatis dari terminal. Pemeriksaan browser/Boost melengkapi, bukan menggantikan, test otomatis.

### Langkah 6 — Catat hasil

Perbarui status menu pada dokumen roadmap. Sertakan perintah test, hasil aktual, keterbatasan lingkungan, dan bukti perbaikan. Jangan menulis “lulus” jika test tidak dijalankan.

## 7. Perintah verifikasi standar

Jalankan perintah yang sesuai dengan lingkungan proyek dan fokus pada test menu yang sedang dikerjakan:

```bash
# Daftar route menu
php artisan route:list --path=<segmen-route>

# Test feature spesifik menu
php artisan test --compact tests/Feature/<NamaTestMenu>.php

# Filter satu test bila dibutuhkan
php artisan test --compact --filter=<NamaTest>

# Seluruh test setelah test fokus lulus
php artisan test

# Format PHP dan Blade
vendor/bin/pint --dirty --format agent
npm run format:blade

# Build dan pemeriksaan view
npm run build
php artisan view:cache
php artisan view:clear

# Reset cache permission setelah perubahan role/permission
php artisan permission:cache-reset

# JavaScript test bila asset/menu memiliki test JS
node --test tests/js/*.test.js
```

Jangan menyatakan semua validasi lulus bila perintah terhalang ekstensi PHP, dependency frontend, database, atau konfigurasi. Catat error persis dan jalankan pemeriksaan alternatif yang memang valid.

## 8. Gerbang kelulusan satu menu

Satu menu hanya boleh berstatus **LULUS** bila seluruh poin yang relevan terpenuhi:

- [ ] Scope menu sesuai rancangan dan tidak melebar tanpa persetujuan.
- [ ] Route dan middleware benar.
- [ ] Permission diuji untuk role yang diizinkan dan ditolak.
- [ ] Validasi dan skenario sukses/gagal diuji.
- [ ] Aturan transaksi dan konsistensi stok/nilai diuji bila relevan.
- [ ] Audit trail diuji untuk aksi penting.
- [ ] Test feature menu lulus.
- [ ] Test regresi terkait lulus.
- [ ] Pemeriksaan UI/browser dilakukan bila memungkinkan.
- [ ] Tidak ada error baru pada log.
- [ ] Dokumen menu dan hasil test diperbarui.

Jika ada poin penting yang gagal atau belum bisa dijalankan, statusnya **GAGAL** atau **TERTUNDA**, bukan LULUS.

## 9. Keputusan bisnis yang harus diselesaikan sebelum modul terkait

| Keputusan | Harus diputuskan sebelum | Catatan |
|---|---|---|
| HPP Store dan GU terpisah atau bersama | Penerimaan dan HPP | Mempengaruhi valuasi stok per gudang |
| Sumber harga HPP: PO, invoice, atau harga penerimaan aktual | PO Supplier dan HPP | Harga PO dapat berbeda dari harga invoice/aktual |
| Penerimaan lebih/kurang dari PO | Penerimaan Supplier | Tentukan toleransi, alasan, dan otorisasi |
| Retur supplier sebagai transaksi retur atau koreksi penerimaan | Retur dan HPP | Harus menjaga jejak transaksi asli |
| Stock opname: siapa input fisik dan siapa mengesahkan | Stock Opname | Rekomendasi awal: Recording input fisik, Admin GU verifikasi/finalisasi; konfirmasi pemilik proses |
| Store melayani GU saja atau unit bisnis lain | Permintaan dan transfer | Menentukan cakupan tujuan permintaan |
| Petugas yang menginput KWH | KWH | Belum ditetapkan |
| Periode transaksi boleh dikoreksi sampai kapan | Audit/periode | Tentukan lock period dan mekanisme koreksi |
| Definisi kuantitas fisik/real dan nilai netto di workbook | Rekap dan opname | Cocokkan formula dan contoh data aktual workbook |

## 10. Rekomendasi pekerjaan pertama

Pekerjaan pertama yang disarankan adalah **Tahap 0 — Audit baseline + keputusan bisnis**, lalu **Tahap 1A — Master Data Supplier** setelah dipastikan tidak ada modul supplier yang sudah memadai.

Checklist pekerjaan pertama:

- [ ] Buka proyek dan baca `AGENTS.md` serta aturan `.ai/rules`/`.ai/guidelines` yang relevan.
- [ ] Jalankan baseline test sebelum perubahan.
- [ ] Dengan Boost, petakan route, tabel, model, service, view, permission, dan test untuk Master Supplier serta PO/penerimaan yang sudah ada.
- [ ] Tentukan apakah master supplier sudah tersedia sebagian di SIGMA2.
- [ ] Putuskan field supplier minimum dan aturan aktif/nonaktif.
- [ ] Buat test Master Supplier sebelum atau bersamaan dengan implementasi.
- [ ] Implementasikan hanya menu Master Supplier.
- [ ] Jalankan gerbang pengujian menu dan dokumentasikan hasilnya.

**Setelah Master Supplier lulus, baru mulai Master Data berikutnya atau PO Supplier sesuai hasil audit dependensi.**

## 11. Format penamaan dokumen per menu

Simpan rancangan dan hasil tiap menu dengan pola:

- `docs/iwms/00-ROADMAP-IWMS.md`
- `docs/iwms/01A-MASTER-SUPPLIER.md`
- `docs/iwms/01B-MASTER-SATUAN-KATEGORI.md`
- `docs/iwms/01C-MASTER-BARANG.md`
- `docs/iwms/01D-MASTER-GUDANG-UNIT-DIVISI.md`
- `docs/iwms/02-PO-SUPPLIER.md`
- `docs/iwms/03-APPROVAL-PO-SUPPLIER.md`
- dan seterusnya sesuai urutan tahap.

Setiap dokumen menu berisi analisis kondisi saat ini, aturan bisnis, rancangan UI/alur, perubahan database, izin role, acceptance criteria, test case, hasil test, dan status.
