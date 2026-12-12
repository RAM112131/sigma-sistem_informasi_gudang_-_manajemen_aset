# PRODUCT REQUIREMENTS DOCUMENT (PRD)
## Multi-Business Unit Warehouse Management System (WMS)

**Versi:** 0.3 — Revisi konsep master barang dan kelengkapan atribut database  
**Status:** Draft teknis untuk validasi bisnis  
**Basis:** konsep role yang disampaikan pengguna, ERD dasar pengguna, dan workbook `10-OKTOBER.GU 26.xlsx`.

> Dokumen ini mempertahankan ERD dasar pengguna dan memperluasnya agar mendukung empat role serta kebutuhan administrasi Admin Gudang Umum (AdminGU) yang tercermin pada Excel. Nama kolom dan tipe data merupakan rancangan database, bukan klaim bahwa seluruh kolom tersebut sudah ada di Excel.

---

# 1. Ringkasan Produk

WMS adalah aplikasi terpusat untuk mengelola stok dan transaksi beberapa unit bisnis. Satu aplikasi dan database digunakan bersama, tetapi saldo stok, transaksi, lokasi, dan akses dipisahkan berdasarkan unit bisnis.

Unit bisnis awal:
- **Tamanhati Store** — dikelola oleh `ADMINSTORE`.
- **Sukahati / Gudang Umum** — aktivitas operasional dilakukan `RECORDINGGU`, sedangkan administrasi, rekap, HPP, dan laporan dilakukan `ADMINGU`.

Role:
1. `SUPERADMIN`
2. `ADMINSTORE`
3. `RECORDINGGU`
4. `ADMINGU`

Tujuan:
- Menggantikan workbook Excel dengan transaksi terstruktur.
- Menjaga stok per unit bisnis dan lokasi penyimpanan.
- Menyimpan jejak transaksi penerimaan, pembelian, pengeluaran, pengembalian, opname, dan transfer.
- Mengotomatisasi HPP rata-rata tertimbang sesuai pola Excel AdminGU.
- Menghasilkan rekap pembelian, pengeluaran, persediaan, HPP, dan selisih fisik.
- Memisahkan stok Store dan Gudang Umum Sukahati walaupun kode barang sama.
- Menyediakan audit trail dan hak akses berbasis role serta unit bisnis.

# 2. Analisis Excel sebagai Dasar Kebutuhan AdminGU

Workbook `10-OKTOBER.GU 26.xlsx` memiliki kelompok worksheet:
- `MASTER BARANG`
- `DATA USER`
- `REKAP PENGELUARAN`
- `REKAP PEMBELIAN`
- `KWH`
- Worksheet harian `01` sampai `31`

## 2.1 Master barang

Kolom yang terlihat pada `MASTER BARANG`:
- `JENIS BARANG`
- `KODE BARANG`
- `NAMA BARANG`
- `Suka` (header satuan pada workbook)
- `JENIS BARANG2` (formula yang merujuk jenis barang)

Kebutuhan database:
- Kode barang menjadi kode bisnis unik.
- Nama, kategori/jenis, dan satuan diambil dari master; tidak diketik ulang pada transaksi.
- Master barang disediakan secara global dan dapat dipilih oleh seluruh unit bisnis. Tidak ada tabel aktivasi barang per unit pada rancangan inti. Pemisahan stok dilakukan melalui `STOKS` berdasarkan unit bisnis dan lokasi.
- Nilai kategori dan satuan harus menjadi data master terpisah.

## 2.2 Data user / bagian penerima

Worksheet `DATA USER` memiliki `NO.` dan `USER`, dengan contoh nama seperti Area Kotor, Area Jeroan, Area Bersih, Klasifikasi, Parman A–F, Boneless, dan bagian lain.

Kebutuhan database:
- Data tersebut dimodelkan sebagai `DIVISI_PEMINTAS` atau entitas penerima/pemakai yang sesuai.
- Nama bagian/penerima bukan otomatis akun login aplikasi.
- Detail pengeluaran harus dapat menunjuk bagian/penerima dan menyimpan keterangan pemakaian.

## 2.3 Worksheet harian

Worksheet harian menampilkan kelompok data:
1. Baris transaksi pengeluaran: kode barang, nama barang, qty, user/bagian, keterangan, jenis barang.
2. Data base barang: kode, nama, satuan.
3. Stok awal: qty awal, HPP, nilai stok awal.
4. Pembelian: qty beli, harga beli, nilai beli.
5. Harga rataan: qty awal + beli, nilai awal + beli, HPP.
6. Pengeluaran: qty keluar, harga keluar, nilai keluar.
7. Stok akhir: qty akhir, HPP, nilai akhir.
8. Pemeriksaan fisik: fisik dan selisih.
9. Metadata penerimaan: Date, Supplier, PO Number, Receive Number, Part Number, Description1, Qty Receipt, Qty Real, UM, Cost, Total Netto, Qty Return, User Create, Date Create.

## 2.4 Rumus Excel yang menjadi aturan bisnis awal

Pola formula worksheet harian:
- `R = P * Q` — nilai stok awal.
- `S = SUMIFS(Qty Real, Part Number, Kode Barang)` — qty pembelian/diterima berdasarkan kode.
- `T = VLOOKUP(Kode Barang, tabel penerimaan, kolom harga, FALSE)` — harga pembelian yang diambil dari tabel penerimaan.
- `U = S * T` — nilai pembelian menurut formula workbook.
- `V = P + S` — qty tersedia.
- `W = R + U` — nilai tersedia.
- `X = IFERROR(W / V, 0)` — HPP rata-rata.
- `Y = SUMIFS(Qty Pengeluaran, Kode Barang)` — qty keluar.
- `Z = X`; `AA = Z * Y` — harga dan nilai pengeluaran.
- `AB = V - Y` — qty akhir.
- `AC = X`; `AD = AC * AB` — HPP dan nilai stok akhir.
- `AG = AF - AB` — selisih fisik terhadap stok sistem.
- Worksheet hari berikutnya mengambil qty akhir dan HPP hari sebelumnya sebagai stok awal.

**Catatan penting:** formula `T` menggunakan `VLOOKUP` satu harga, sementara qty pembelian dijumlahkan dengan `SUMIFS`. Jika kode barang sama diterima beberapa kali dengan harga berbeda, cara ini dapat menghasilkan nilai pembelian yang tidak tepat. WMS harus menghitung nilai pembelian per baris penerimaan (`qty_real × cost`) kemudian menjumlahkannya. Ini merupakan perbaikan implementasi agar maksud rata-rata tertimbang tetap benar.

## 2.5 Kebutuhan rekap Excel

`REKAP PEMBELIAN` mengelompokkan per barang dan tanggal: Qty, Harga, Total.  
`REKAP PENGELUARAN` mengelompokkan per barang dan tanggal: Qty, Harga, Total.

Dalam WMS, rekap tersebut sebaiknya menjadi **laporan/query terhitung dari transaksi sumber**, bukan tabel transaksi yang diisi ulang. AdminGU dapat memfilter tanggal, barang, kategori, penerima/bagian, supplier, dan periode, lalu mengekspor laporan.

## 2.6 KWH

Worksheet KWH mencatat tanggal, meter LWBP, selisih, meter WBP, selisih, nominal LWBP/WBP, dan keterangan. Rumus yang terlihat mencakup selisih pembacaan meter dan nominal berdasarkan tarif.

KWH dimodelkan sebagai modul terpisah dari persediaan barang. Detail tarif dan komponen meter perlu dikonfirmasi sebelum modul ini diimplementasikan.

## 2.7 Temuan yang harus divalidasi sebelum migrasi

- Tanggal pada sebagian worksheet harian tidak selalu cocok dengan nomor sheet atau nama file. Tanggal transaksi aktual harus menjadi acuan.
- Hubungan `Qty Receipt`, `Qty Real`, dan `Qty Return` perlu dikonfirmasi: apakah Qty Real sudah neto atau Qty Return harus dikurangkan lagi.
- Beberapa pembelian untuk satu barang dapat memiliki harga berbeda; simpan harga pada setiap detail penerimaan.
- Batas baris worksheet Excel bukan jumlah transaksi aktual; impor hanya baris yang berisi data.
- Perlakuan barang sisa yang dikembalikan dan dampak nilainya ke HPP harus ditetapkan.

# 3. Role, Tanggung Jawab, dan Batas Akses

| Role | Unit bisnis | Tanggung jawab utama |
|---|---|---|
| SUPERADMIN | Semua unit | Dashboard global, unit bisnis, pengguna, role, permission, activity log, konfigurasi |
| ADMINSTORE | Tamanhati Store | Penerimaan pembelian luar, stok Store, pengeluaran ke unit/karyawan, laporan Store |
| RECORDINGGU | Sukahati | Penerimaan fisik, pengeluaran fisik, opname harian, pengembalian barang sisa, data kebutuhan/draft PO |
| ADMINGU | Sukahati | Administrasi Excel, pemeriksaan transaksi, HPP, rekap pembelian/pengeluaran, stok akhir, rekonsiliasi, laporan |

Prinsip pembagian:
- RecordingGU adalah pelaksana pencatatan transaksi fisik Gudang Umum.
- AdminGU mengelola administrasi dan rekap berdasarkan transaksi, serta melakukan pemeriksaan/koreksi sesuai izin.
- AdminGU tidak boleh membuat salinan transaksi fisik yang sudah dicatat RecordingGU. Jika AdminGU diberi hak input, sistem harus membedakan sumber input dan mencegah duplikasi.
- AdminStore mengelola persediaan Store sendiri.
- Superadmin mengelola konfigurasi dan akses, bukan otomatis menjadi pelaksana transaksi gudang.
- PO: RecordingGU melakukan opname dan menyiapkan kebutuhan. Penentuan pembuat PO final dan pihak penyetuju masih memerlukan keputusan bisnis; role SVP tidak dimasukkan ke rancangan role inti versi ini karena daftar role saat ini terdiri dari empat role.

# 4. Menu Aplikasi per Role

## 4.1 SUPERADMIN
1. Dashboard Global
2. Unit Bisnis
3. Pengguna
4. Role & Permission
5. Master Data Global
   - Barang
   - Kategori
   - Satuan
   - Supplier
   - divisi peminta
6. Activity Log
7. Pengaturan Sistem

## 4.2 ADMINSTORE
1. Dashboard Store
2. Master Data Global (sub menu sesuai kebutuhan yang permissionnya di tetapkan oleh superadmin)
3. Supplier
4. Pembelian dari Supplier
5. Penerimaan Barang
6. Pengeluaran Barang
   - Ke unit bisnis lain
   - Ke karyawan
7. Transfer Antarunit (jika diputuskan sebagai alur formal)
8. Stok Store
9. Kartu Stok / Mutasi
10. Stok Opname Store
11. Laporan Pembelian, Penerimaan, Pengeluaran, dan Stok

## 4.3 RECORDINGGU
1. Dashboard Gudang Umum
2. Penerimaan Barang
3. Pengeluaran Barang
4. Pengembalian Barang Sisa
5. Stok Opname Harian
6. Rekomendasi Kebutuhan Barang
7. Draft Dokumen PO
8. Stok Saat Ini
9. Kartu Stok / Mutasi
10. Riwayat Transaksi

## 4.4 ADMINGU
1. Dashboard AdminGU
2. Master Data Global (sub menu sesuai kebutuhan yang permissionnya di tetapkan oleh superadmin)
3. Master Divisi & Penerima
4. Data Pembelian/Penerimaan
5. Pencatatan / Rekap Pengeluaran
6. Perhitungan Persediaan & HPP
7. Rekap Pembelian
8. Rekap Pengeluaran
9. Stok Akhir dan Nilai Persediaan
10. Stok Fisik & Selisih
11. Laporan Periode
12. Rekonsiliasi dan Koreksi Data
13. KWH (opsional)

# 5. Proses Bisnis Utama

## 5.1 Master barang dan pemakaian per unit
- `BARANGS` menyimpan identitas barang global.
- `BARANGS` merupakan master global; barang tidak perlu didaftarkan ulang untuk setiap unit bisnis.
- `STOKS` menghubungkan langsung `UNIT_BISNIS`, `BARANGS`, dan `LOKASI_PENYIMPANAN`.
- Saldo, HPP berjalan, dan nilai persediaan setiap unit tetap terpisah meskipun memakai barang master yang sama.
- Jika di masa depan ada pembatasan barang per unit, aturan itu dapat ditambahkan sebagai fitur konfigurasi tersendiri; bukan prasyarat struktur inti saat ini.

## 5.2 Pembelian dan penerimaan
1. Dokumen pembelian/PO menyimpan unit tujuan, supplier, nomor, tanggal, status, dan pembuat.
2. Penerimaan dapat merujuk PO atau dicatat sebagai penerimaan tanpa PO jika diizinkan.
3. Detail penerimaan menyimpan qty dokumen, qty aktual, satuan, harga aktual, nilai, dan retur/selisih sesuai aturan final.
4. Stok hanya bertambah setelah penerimaan dikonfirmasi.
5. Harga pembelian harus disimpan per baris detail, bukan hanya satu harga untuk satu kode barang.

## 5.3 Pengeluaran
1. Pilih barang aktif pada unit.
2. Sistem menampilkan satuan dan saldo.
3. Catat qty, penerima/divisi/karyawan, tanggal, tujuan, dan keterangan.
4. Validasi saldo dan kebijakan stok negatif.
5. Setelah dikonfirmasi, sistem membuat mutasi stok keluar.
6. Untuk AdminGU, harga keluar menggunakan HPP yang berlaku saat transaksi.

## 5.4 Pengembalian barang sisa
1. Pengembalian merujuk pengeluaran asal jika tersedia.
2. RecordingGU memeriksa qty dan kondisi.
3. Barang layak pakai kembali menambah stok tersedia.
4. Barang rusak/karantina ditempatkan pada status/lokasi terpisah dan tidak tersedia untuk pengeluaran.
5. Valuasi pengembalian harus mengikuti kebijakan yang disetujui; jangan otomatis menganggap semua barang kembali pada harga beli terbaru.

## 5.5 Stok opname dan kebutuhan PO
1. RecordingGU membuat sesi opname per tanggal/unit/lokasi.
2. Sistem menyimpan snapshot stok sistem saat opname dimulai.
3. RecordingGU menginput qty fisik.
4. Sistem menghitung selisih = qty fisik − qty sistem.
5. Sistem menandai barang minimum/menipis berdasarkan batas minimum.
6. Sistem menyusun rekomendasi kebutuhan dan draft PO.
7. Penyesuaian saldo dilakukan setelah hasil opname disetujui/ditetapkan sesuai kebijakan.

## 5.6 Transfer Store ke unit lain
- Pengeluaran Store ke unit bisnis lain harus memiliki unit tujuan, detail barang, dan bukti serah terima.
- Rekomendasi status: `DRAFT → SENT/IN_TRANSIT → RECEIVED`.
- Stok Store berkurang saat barang dikirim (atau ditahan sebagai stok dalam perjalanan sesuai kebijakan); stok unit tujuan bertambah saat diterima.
- Pengeluaran langsung ke karyawan dicatat sebagai pengeluaran dengan identitas penerima, bukan transfer stok unit.

# 6. Logika Stok dan HPP AdminGU

## 6.1 Moving weighted average / rata-rata tertimbang bergerak

Untuk setiap barang pada unit dan lokasi:
- Nilai stok awal = qty awal × HPP sebelumnya.
- Nilai pembelian = jumlah seluruh (qty diterima bersih per baris × harga aktual per baris).
- Qty tersedia = qty awal + qty pembelian bersih.
- Nilai tersedia = nilai stok awal + nilai pembelian bersih.
- HPP baru = nilai tersedia ÷ qty tersedia.
- Nilai pengeluaran = qty keluar × HPP yang berlaku pada saat pengeluaran.
- Qty akhir = qty tersedia − qty keluar.
- Nilai stok akhir = qty akhir × HPP berjalan.

Contoh:
- Sisa stok lama 40 unit × Rp10.000 = Rp400.000.
- Pembelian baru 100 unit × Rp12.000 = Rp1.200.000.
- Qty tersedia 140 unit; nilai tersedia Rp1.600.000.
- HPP baru Rp1.600.000 ÷ 140 = Rp11.428,5714/unit.

Jika ada dua atau lebih penerimaan dengan harga berbeda:
`nilai_pembelian = SUM(qty_real_i × cost_i)` untuk seluruh baris penerimaan barang yang sama pada urutan transaksi terkait.

## 6.2 Waktu perhitungan
- WMS sebaiknya menghitung HPP setiap transaksi penerimaan/pengeluaran terposting secara kronologis, bukan hanya ketika laporan dibuka.
- Penerimaan menambah qty dan nilai, lalu menghitung HPP baru.
- Pengeluaran menggunakan HPP berjalan sebelum transaksi pengeluaran tersebut.
- Pengeluaran mengurangi qty dan nilai persediaan pada HPP berjalan; HPP unit tidak berubah hanya karena pengeluaran.
- Transaksi mundur tanggal, pembatalan, atau koreksi transaksi lama dapat mengubah HPP sesudahnya; sistem harus melakukan recalculation kronologis dan mencatat audit.
- Simpan snapshot HPP pada detail pengeluaran (`hpp_unit_saat_transaksi`) agar laporan historis dapat ditelusuri.
- Hindari pembulatan HPP terlalu dini; simpan presisi desimal yang memadai dan bulatkan nilai tampilan/akuntansi sesuai kebijakan.

## 6.3 Rumus dan validasi
- Stok akhir = stok awal + penerimaan bersih + retur masuk + transfer masuk − pengeluaran − retur pembelian − transfer keluar ± penyesuaian opname.
- Saldo tidak boleh negatif kecuali ada izin khusus.
- Qty nol tidak boleh menyebabkan pembagian nol.
- Rekap pembelian/pengeluaran adalah agregasi dari detail transaksi yang sudah terposting.
- HPP harus memiliki sumber perhitungan yang dapat diaudit.

# 7. ERD Final Konseptual

ERD ini memperluas ERD awal pengguna. Nama tabel dipertahankan sedekat mungkin dengan rancangan awal. Entitas tambahan khusus kebutuhan AdminGU diberi penjelasan di bagian 8.

```mermaid
erDiagram
    ROLES ||--o{ USER_ROLES : diberikan
    USERS ||--o{ USER_ROLES : memiliki
    ROLES ||--o{ ROLE_PERMISSIONS : memiliki
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : diatur
    USERS ||--o{ ACTIVITY_LOGS : melakukan

    UNIT_BISNIS ||--o{ DIVISI_PEMINTAS : memiliki
        KATEGORI_BARANGS ||--o{ BARANGS : mengelompokkan
    SATUANS ||--o{ BARANGS : satuan
    UNIT_BISNIS ||--o{ LOKASI_PENYIMPANAN : memiliki
    UNIT_BISNIS ||--o{ STOKS : menyimpan
    BARANGS ||--o{ STOKS : memiliki
    LOKASI_PENYIMPANAN o|--o{ STOKS : lokasi

    UNIT_BISNIS ||--o{ PERMINTAAN_BARANGS : melayani
    DIVISI_PEMINTAS o|--o{ PERMINTAAN_BARANGS : mengajukan
    PERMINTAAN_BARANGS ||--|{ DETAIL_PERMINTAAN : berisi
    BARANGS ||--o{ DETAIL_PERMINTAAN : diminta

    UNIT_BISNIS ||--o{ PEMBELIANS : tujuan
    SUPPLIERS ||--o{ PEMBELIANS : pemasok
    PEMBELIANS ||--|{ DETAIL_PEMBELIANS : berisi
    BARANGS ||--o{ DETAIL_PEMBELIANS : dipesan
    PEMBELIANS o|--o{ PENERIMAANS : direalisasikan
    UNIT_BISNIS ||--o{ PENERIMAANS : menerima
    SUPPLIERS o|--o{ PENERIMAANS : pemasok_aktual
    PENERIMAANS ||--|{ DETAIL_PENERIMAANS : memiliki
    BARANGS ||--o{ DETAIL_PENERIMAANS : diterima

    UNIT_BISNIS ||--o{ PENGELUARANS : mengeluarkan
    PENGELUARANS ||--|{ DETAIL_PENGELUARANS : memiliki
    BARANGS ||--o{ DETAIL_PENGELUARANS : dikeluarkan
    DIVISI_PEMINTAS o|--o{ DETAIL_PENGELUARANS : penerima

    UNIT_BISNIS ||--o{ PENGEMBALIANS : memproses
    PENGELUARANS o|--o{ PENGEMBALIANS : sumber
    PENGEMBALIANS ||--|{ DETAIL_PENGEMBALIANS : memiliki
    BARANGS ||--o{ DETAIL_PENGEMBALIANS : dikembalikan

    UNIT_BISNIS ||--o{ STOK_OPNAMES : melakukan
    STOK_OPNAMES ||--|{ DETAIL_STOK_OPNAME : memiliki
    BARANGS ||--o{ DETAIL_STOK_OPNAME : dihitung

    UNIT_BISNIS ||--o{ MUTASI_STOKS : mencatat
    BARANGS ||--o{ MUTASI_STOKS : bergerak

    UNIT_BISNIS ||--o{ TRANSFER_STOKS : unit_asal
    UNIT_BISNIS ||--o{ TRANSFER_STOKS : unit_tujuan
    TRANSFER_STOKS ||--|{ DETAIL_TRANSFER_STOKS : memiliki
    BARANGS ||--o{ DETAIL_TRANSFER_STOKS : dipindahkan

    PERIODE_STOK ||--o{ SALDO_STOK_PERIODE : merangkum
    BARANGS ||--o{ SALDO_STOK_PERIODE : saldo
    UNIT_BISNIS ||--o{ SALDO_STOK_PERIODE : memiliki
    UNIT_BISNIS ||--o{ HPP_HISTORIES : valuasi
    BARANGS ||--o{ HPP_HISTORIES : dihitung
    MUTASI_STOKS ||--o{ HPP_HISTORIES : memicu
    UNIT_BISNIS ||--o{ PERIODE_STOK : memiliki

    UNIT_BISNIS ||--o{ KWH_RECORDS : mencatat
```

**Catatan desain:** `MUTASI_STOKS` adalah ledger pergerakan stok. `STOKS` menyimpan saldo terkini untuk pembacaan cepat. `SALDO_STOK_PERIODE` menyimpan snapshot periode. Ketiganya memiliki fungsi berbeda dan tidak boleh menjadi tiga sumber saldo yang saling diedit manual.

## 7.1 Keputusan desain master barang dan stok

Rancangan inti **tidak menggunakan tabel `BARANG_UNIT_BISNIS`**. Alasannya, kebutuhan yang telah ditetapkan adalah satu master barang global yang dapat dipakai oleh semua unit bisnis. Relasi unit dengan barang operasional dilakukan langsung melalui `STOKS`.

- `BARANGS`: identitas barang global (kode, nama, kategori, satuan).
- `STOKS`: saldo per kombinasi unit bisnis, barang, dan lokasi; menyimpan qty, nilai persediaan, HPP berjalan, serta batas minimum/maksimum bila diperlukan.
- `MUTASI_STOKS`: ledger seluruh pergerakan stok.
- `SALDO_STOK_PERIODE`: snapshot saldo per periode.

Dengan desain ini, barang yang sama cukup dibuat sekali. Contoh: barang `BRG001` dapat memiliki satu saldo pada Tamanhati Store dan saldo lain pada Gudang Umum Sukahati. HPP dan kuantitasnya tidak digabung.

Tabel `BARANG_UNIT_BISNIS` baru diperlukan apabila bisnis memutuskan ada daftar barang yang dibatasi per unit atau atribut aktivasi khusus per unit yang tidak cocok disimpan pada saldo. Keputusan tersebut tidak menjadi kebutuhan wajib pada versi PRD ini.

## 7.2 Keputusan desain divisi dan penerima

Tabel `DIVISI_PEMINTAS` dipertahankan namanya agar selaras dengan ERD awal, tetapi cakupannya diperluas menjadi master **Divisi & Penerima**. Atribut `jenis_entitas`, `dapat_mengajukan`, dan `dapat_menerima` memungkinkan satu data dipakai sebagai peminta, penerima, atau keduanya. Data dari sheet `DATA USER` tidak otomatis dianggap sebagai akun login.

Penerima pengeluaran ditempatkan pada `DETAIL_PENGELUARANS`, bukan hanya header `PENGELUARANS`, karena satu dokumen dapat mencatat barang untuk lebih dari satu bagian/penerima.

# 8. Kamus Data / Atribut Tabel

Tipe data menggunakan notasi umum MySQL. `BIGINT` dapat diganti UUID/ULID jika standar proyek menghendaki. Seluruh tabel master dan transaksi yang dapat diubah sebaiknya memiliki `created_at` dan `updated_at`. Tabel yang diinput pengguna sebaiknya juga memiliki `created_by` dan `updated_by`. Transaksi yang diposting perlu menyimpan `posted_by` dan `posted_at`. Atribut audit yang sudah dicantumkan pada tabel tetap menjadi acuan implementasi.

## 8.1 Organisasi, akun, dan hak akses

### `UNIT_BISNIS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID unit |
| kode_unit | VARCHAR(30) UNIQUE | Kode unit |
| nama_unit | VARCHAR(150) | Nama unit, mis. Sukahati / Tamanhati Store |
| jenis_unit | VARCHAR(50) | Tipe unit |
| alamat | TEXT NULL | Alamat |
| status | ENUM('aktif','nonaktif') | Status |
| created_at, updated_at | TIMESTAMP | Audit waktu |

### `USERS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID pengguna |
| nama | VARCHAR(150) | Nama lengkap |
| username | VARCHAR(80) UNIQUE | Username login |
| email | VARCHAR(150) NULL UNIQUE | Email |
| password | VARCHAR(255) | Hash password |
| no_telepon | VARCHAR(30) NULL | Kontak |
| status | ENUM('aktif','nonaktif','terkunci') | Status akun |
| last_login_at | DATETIME NULL | Login terakhir |
| created_at, updated_at | TIMESTAMP | Audit waktu |

### `ROLES`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID role |
| kode_role | VARCHAR(40) UNIQUE | SUPERADMIN, ADMINSTORE, RECORDINGGU, ADMINGU |
| nama_role | VARCHAR(100) | Nama tampilan |
| deskripsi | TEXT NULL | Deskripsi |

### `PERMISSIONS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID permission |
| kode_permission | VARCHAR(100) UNIQUE | Contoh `pengeluaran.create` |
| nama_permission | VARCHAR(150) | Nama hak akses |
| modul | VARCHAR(80) | Modul |
| deskripsi | TEXT NULL | Keterangan |

### `USER_ROLES`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| user_id | BIGINT FK | `USERS.id` |
| role_id | BIGINT FK | `ROLES.id` |
| unit_bisnis_id | BIGINT FK NULL | Unit cakupan role; null untuk role global |
| UNIQUE(user_id, role_id, unit_bisnis_id) | UNIQUE | Hindari role ganda pada cakupan sama |

### `ROLE_PERMISSIONS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| role_id | BIGINT FK | `ROLES.id` |
| permission_id | BIGINT FK | `PERMISSIONS.id` |
| UNIQUE(role_id, permission_id) | UNIQUE | Satu permission per role |

**Keputusan akses pengguna ke unit bisnis:** tabel `USER_UNIT_BISNIS` tidak digunakan. Cakupan unit ditentukan langsung pada `USER_ROLES.unit_bisnis_id`: nilai berisi ID unit untuk role yang berlaku pada unit tertentu, sedangkan `NULL` digunakan untuk role global. Dengan demikian, penetapan role sekaligus menentukan cakupan unit dan tidak dibuatkan tabel relasi pengguna-unit terpisah.

### `ACTIVITY_LOGS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID log |
| user_id | BIGINT FK NULL | Pelaku |
| unit_bisnis_id | BIGINT FK NULL | Unit terkait |
| modul | VARCHAR(80) | Modul |
| aksi | VARCHAR(50) | create/update/post/cancel/login, dll. |
| tabel_referensi | VARCHAR(100) NULL | Tabel sumber |
| record_id | BIGINT NULL | ID record sumber |
| data_sebelum | JSON NULL | Snapshot sebelum |
| data_sesudah | JSON NULL | Snapshot sesudah |
| ip_address | VARCHAR(45) NULL | IP |
| user_agent | TEXT NULL | Browser/perangkat |
| created_at | TIMESTAMP | Waktu aktivitas |

## 8.2 Master data

### `KATEGORI_BARANGS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID kategori |
| kode_kategori | VARCHAR(30) UNIQUE | Kode |
| nama_kategori | VARCHAR(120) | Jenis barang pada Excel |
| deskripsi | TEXT NULL | Keterangan |
| status | BOOLEAN | Aktif |

### `SATUANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID satuan |
| kode_satuan | VARCHAR(20) UNIQUE | Kode |
| nama_satuan | VARCHAR(50) | pcs, Bh, Pcs, Btl, Pack, Rim, dll. |
| status | BOOLEAN | Aktif |

### `BARANGS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID internal |
| kode_barang | VARCHAR(50) UNIQUE | KODE BARANG Excel |
| nama_barang | VARCHAR(200) | NAMA BARANG Excel |
| kategori_barang_id | BIGINT FK | `KATEGORI_BARANGS.id` |
| satuan_id | BIGINT FK | `SATUANS.id` |
| deskripsi | TEXT NULL | Deskripsi tambahan |
| status | ENUM('aktif','nonaktif') | Status master |
| created_at, updated_at | TIMESTAMP | Audit waktu |

### `SUPPLIERS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID supplier |
| kode_supplier | VARCHAR(40) UNIQUE | Kode supplier |
| nama_supplier | VARCHAR(180) | Nama supplier |
| alamat | TEXT NULL | Alamat |
| telepon | VARCHAR(40) NULL | Telepon |
| email | VARCHAR(150) NULL | Email |
| kontak_person | VARCHAR(120) NULL | Kontak |
| status | BOOLEAN | Aktif |

### `DIVISI_PEMINTAS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID bagian/peminta |
| unit_bisnis_id | BIGINT FK | Unit pemilik |
| kode_divisi | VARCHAR(40) NULL | Kode internal |
| nama_divisi | VARCHAR(150) | USER pada Excel, mis. Area Jeroan |
| jenis_entitas | ENUM('divisi','bagian','area','jabatan','karyawan','lainnya') | Jenis data sesuai daftar bagian/penerima Excel |
| dapat_mengajukan | BOOLEAN DEFAULT TRUE | Dapat dipilih sebagai peminta pada permintaan barang |
| dapat_menerima | BOOLEAN DEFAULT TRUE | Dapat dipilih sebagai penerima pada detail pengeluaran |
| nama_penanggung_jawab | VARCHAR(150) NULL | PIC jika tersedia |
| keterangan | TEXT NULL | Keterangan tambahan |
| status | ENUM('aktif','nonaktif') | Status data |
| created_at, updated_at | TIMESTAMP | Audit waktu |

> Jika daftar DATA USER Excel hanya berupa nama bagian, impor ke `DIVISI_PEMINTAS`. Jika nantinya perlu menyimpan karyawan individual, dapat ditambah tabel `KARYAWANS` atau menggunakan entitas penerima terpisah; jangan menjadikan setiap nama bagian sebagai akun `USERS`.

### `LOKASI_PENYIMPANAN`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID lokasi |
| unit_bisnis_id | BIGINT FK | Pemilik lokasi |
| kode_lokasi | VARCHAR(40) | Kode lokasi |
| nama_lokasi | VARCHAR(120) | Nama lokasi |
| deskripsi | TEXT NULL | Keterangan |
| status | BOOLEAN | Aktif |
| UNIQUE(unit_bisnis_id, kode_lokasi) | UNIQUE | Kode lokasi unik per unit |

## 8.3 Stok, saldo, dan ledger

### `STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID saldo terkini |
| unit_bisnis_id | BIGINT FK | Unit pemilik stok |
| barang_id | BIGINT FK | Barang |
| lokasi_penyimpanan_id | BIGINT FK NULL | Lokasi |
| qty_tersedia | DECIMAL(18,4) DEFAULT 0 | Saldo kuantitas saat ini |
| nilai_persediaan | DECIMAL(20,4) DEFAULT 0 | Nilai persediaan |
| hpp_berjalan | DECIMAL(20,6) DEFAULT 0 | HPP rata-rata berjalan |
| minimum_stok | DECIMAL(18,4) NULL | Batas minimum untuk peringatan stok unit/lokasi ini |
| maksimum_stok | DECIMAL(18,4) NULL | Batas maksimum opsional |
| status | ENUM('aktif','nonaktif') DEFAULT 'aktif' | Status pencatatan barang pada unit/lokasi |
| created_at, updated_at | TIMESTAMP | Audit waktu dan pembaruan saldo |
| UNIQUE(unit_bisnis_id, barang_id, lokasi_penyimpanan_id) | UNIQUE | Saldo per unit-barang-lokasi |

### `MUTASI_STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID ledger |
| unit_bisnis_id | BIGINT FK | Unit yang stoknya bergerak |
| barang_id | BIGINT FK | Barang |
| lokasi_penyimpanan_id | BIGINT FK NULL | Lokasi |
| tanggal_transaksi | DATETIME | Waktu efektif |
| jenis_mutasi | ENUM('saldo_awal','penerimaan','pengeluaran','pengembalian','retur_pembelian','transfer_masuk','transfer_keluar','penyesuaian_opname') | Jenis |
| arah | ENUM('masuk','keluar','penyesuaian') | Arah stok |
| qty | DECIMAL(18,4) | Jumlah |
| harga_unit | DECIMAL(20,6) NULL | Harga/HPP yang digunakan |
| nilai_mutasi | DECIMAL(20,4) NULL | Nilai |
| saldo_qty_setelah | DECIMAL(18,4) NULL | Snapshot saldo setelah mutasi |
| saldo_nilai_setelah | DECIMAL(20,4) NULL | Snapshot nilai setelah mutasi |
| sumber_tabel | VARCHAR(80) | Tabel transaksi asal |
| sumber_id | BIGINT | ID transaksi asal |
| sumber_detail_id | BIGINT NULL | ID detail asal |
| created_by | BIGINT FK | User pencatat |
| posted_at | DATETIME NULL | Waktu posting |
| status | ENUM('draft','posted','reversed') | Status |

### `SALDO_STOK_PERIODE`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| periode_stok_id | BIGINT FK | `PERIODE_STOK.id` |
| unit_bisnis_id | BIGINT FK | Unit (redundan-terkendali untuk filter dan validasi) |
| barang_id | BIGINT FK | Barang |
| lokasi_penyimpanan_id | BIGINT FK NULL | Lokasi |
| qty_awal | DECIMAL(18,4) | Qty awal |
| hpp_awal | DECIMAL(20,6) | HPP awal |
| nilai_awal | DECIMAL(20,4) | Nilai awal |
| qty_masuk | DECIMAL(18,4) | Total masuk |
| nilai_masuk | DECIMAL(20,4) | Nilai masuk |
| qty_keluar | DECIMAL(18,4) | Total keluar |
| nilai_keluar | DECIMAL(20,4) | Nilai keluar |
| qty_akhir | DECIMAL(18,4) | Qty akhir |
| hpp_akhir | DECIMAL(20,6) | HPP akhir |
| nilai_akhir | DECIMAL(20,4) | Nilai akhir |
| status | ENUM('draft','closed') | Status periode |
| UNIQUE(periode_stok_id, barang_id, lokasi_penyimpanan_id) | UNIQUE | Satu saldo barang-lokasi dalam satu periode |

### `HPP_HISTORIES`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID histori HPP |
| unit_bisnis_id | BIGINT FK | Unit |
| barang_id | BIGINT FK | Barang |
| mutasi_stok_id | BIGINT FK | Mutasi pemicu perhitungan |
| tanggal_efektif | DATETIME | Waktu HPP berlaku |
| qty_sebelum | DECIMAL(18,4) | Qty sebelum |
| nilai_sebelum | DECIMAL(20,4) | Nilai sebelum |
| qty_masuk | DECIMAL(18,4) | Qty masuk pada mutasi |
| nilai_masuk | DECIMAL(20,4) | Nilai masuk |
| hpp_sebelum | DECIMAL(20,6) | HPP sebelumnya |
| hpp_sesudah | DECIMAL(20,6) | HPP setelah transaksi |
| qty_sesudah | DECIMAL(18,4) | Qty setelah |
| nilai_sesudah | DECIMAL(20,4) | Nilai setelah |
| recalculation_version | INT DEFAULT 1 | Versi kalkulasi |

## 8.4 Permintaan dan pengadaan

### `PERMINTAAN_BARANGS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_permintaan | VARCHAR(50) UNIQUE | Nomor dokumen |
| unit_bisnis_id | BIGINT FK | Unit yang diminta |
| divisi_peminta_id | BIGINT FK NULL | Bagian peminta |
| tanggal_permintaan | DATETIME | Tanggal |
| jenis_permintaan | ENUM('kebutuhan_internal','rekomendasi_opname','lainnya') | Sumber |
| alasan | TEXT NULL | Alasan |
| status | ENUM('draft','diajukan','diproses','selesai','ditolak','batal') | Status |
| dibuat_oleh | BIGINT FK | User |

### `DETAIL_PERMINTAAN`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| permintaan_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang |
| qty_diminta | DECIMAL(18,4) | Qty |
| qty_disetujui | DECIMAL(18,4) NULL | Qty disetujui |
| catatan | TEXT NULL | Catatan |

### `PEMBELIANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID pembelian/PO |
| nomor_po | VARCHAR(60) UNIQUE | PO Number Excel |
| unit_bisnis_id | BIGINT FK | Unit tujuan |
| supplier_id | BIGINT FK | Supplier |
| tanggal_po | DATE | Tanggal PO |
| sumber_permintaan_id | BIGINT FK NULL | Permintaan/draft kebutuhan |
| status | ENUM('draft','diajukan','disetujui','ditolak','dipesan','sebagian_diterima','selesai','batal') | Status |
| catatan | TEXT NULL | Catatan |
| dibuat_oleh | BIGINT FK | Pembuat |
| disetujui_oleh | BIGINT FK NULL | Penyetuju jika ada |
| disetujui_at | DATETIME NULL | Waktu persetujuan |

### `DETAIL_PEMBELIANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| pembelian_id | BIGINT FK | Header PO |
| barang_id | BIGINT FK | Barang |
| qty_pesan | DECIMAL(18,4) | Qty dipesan |
| satuan_id | BIGINT FK | Satuan |
| estimasi_harga | DECIMAL(20,6) NULL | Harga estimasi |
| estimasi_total | DECIMAL(20,4) NULL | Nilai estimasi |
| catatan | TEXT NULL | Catatan |

## 8.5 Penerimaan

### `PENERIMAANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID penerimaan |
| nomor_penerimaan | VARCHAR(60) UNIQUE | Receive Number Excel |
| unit_bisnis_id | BIGINT FK | Unit penerima |
| pembelian_id | BIGINT FK NULL | PO sumber |
| supplier_id | BIGINT FK NULL | Supplier aktual |
| tanggal_penerimaan | DATETIME | Date Excel |
| status | ENUM('draft','diperiksa','dikonfirmasi','batal') | Status |
| catatan | TEXT NULL | Catatan |
| diterima_oleh | BIGINT FK | Recording/AdminStore |
| dikonfirmasi_oleh | BIGINT FK NULL | Pengonfirmasi |
| dikonfirmasi_at | DATETIME NULL | Waktu konfirmasi |

### `DETAIL_PENERIMAANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID detail |
| penerimaan_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang / Part Number |
| deskripsi_barang | VARCHAR(255) NULL | Description1 |
| qty_receipt | DECIMAL(18,4) NULL | Qty Receipt pada dokumen |
| qty_real | DECIMAL(18,4) | Qty Real aktual |
| qty_return | DECIMAL(18,4) DEFAULT 0 | Qty Return; makna perlu divalidasi |
| qty_diterima_bersih | DECIMAL(18,4) | Qty yang menambah stok setelah aturan retur |
| satuan_id | BIGINT FK | UM |
| cost | DECIMAL(20,6) | Cost/harga aktual per unit |
| total_netto | DECIMAL(20,4) | Nilai netto per detail |
| user_create_text | VARCHAR(150) NULL | User Create dari sumber impor |
| date_create_source | DATETIME NULL | Date Create dari sumber impor |
| catatan | TEXT NULL | Catatan selisih |

## 8.6 Pengeluaran

### `PENGELUARANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_pengeluaran | VARCHAR(60) UNIQUE | Nomor dokumen |
| unit_bisnis_id | BIGINT FK | Unit pengeluar |
| tanggal_pengeluaran | DATETIME | Tanggal transaksi |
| tujuan_pengeluaran | VARCHAR(200) NULL | Tujuan |
| keterangan | TEXT NULL | Keterangan pemakaian |
| status | ENUM('draft','dikonfirmasi','posted','batal') | Status |
| dibuat_oleh | BIGINT FK | Pencatat |
| dikonfirmasi_oleh | BIGINT FK NULL | Konfirmasi |
| posted_at | DATETIME NULL | Waktu posting |

### `DETAIL_PENGELUARANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| pengeluaran_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Kode barang |
| qty | DECIMAL(18,4) | Qty pengeluaran |
| satuan_id | BIGINT FK | Satuan |
| divisi_peminta_id | BIGINT FK NULL | Bagian/area/penerima pada baris pengeluaran ini |
| hpp_unit_saat_transaksi | DECIMAL(20,6) NULL | HPP saat barang keluar |
| nilai_pengeluaran | DECIMAL(20,4) NULL | Qty × HPP |
| keterangan_detail | TEXT NULL | Catatan per barang |

> Data nama barang, kategori, dan satuan ditampilkan dari master. Nilai HPP disimpan sebagai snapshot pada transaksi agar laporan historis dapat ditelusuri. `divisi_peminta_id` berada pada detail karena satu dokumen pengeluaran dapat memuat barang untuk beberapa bagian/penerima. Nama tabel `DIVISI_PEMINTAS` dipertahankan demi kompatibilitas ERD awal, tetapi secara fungsi tabel ini menjadi master divisi/bagian/area/penerima.

## 8.7 Pengembalian barang sisa

### `PENGEMBALIANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_pengembalian | VARCHAR(60) UNIQUE | Nomor retur masuk |
| unit_bisnis_id | BIGINT FK | Unit penerima kembali |
| pengeluaran_asal_id | BIGINT FK NULL | Pengeluaran sumber |
| tanggal_pengembalian | DATETIME | Tanggal |
| dikembalikan_oleh_nama | VARCHAR(150) NULL | Nama pengembali |
| diperiksa_oleh | BIGINT FK | RecordingGU |
| status | ENUM('draft','diperiksa','dikonfirmasi','batal') | Status |

### `DETAIL_PENGEMBALIANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| pengembalian_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang |
| qty_dikembalikan | DECIMAL(18,4) | Qty |
| qty_layak_pakai | DECIMAL(18,4) | Qty layak |
| qty_rusak | DECIMAL(18,4) DEFAULT 0 | Qty rusak |
| kondisi | ENUM('layak','rusak','karantina','campuran') | Kondisi |
| nilai_unit_referensi | DECIMAL(20,6) NULL | Nilai referensi sesuai kebijakan |
| catatan | TEXT NULL | Catatan |

## 8.8 Stok opname

### `STOK_OPNAMES`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID sesi |
| nomor_opname | VARCHAR(60) UNIQUE | Nomor opname |
| unit_bisnis_id | BIGINT FK | Unit |
| lokasi_penyimpanan_id | BIGINT FK NULL | Lokasi |
| tanggal_opname | DATETIME | Waktu opname |
| jenis_opname | ENUM('harian','periodik','khusus') | Jenis |
| status | ENUM('draft','berjalan','diajukan','disetujui','ditolak','selesai') | Status |
| snapshot_at | DATETIME | Waktu snapshot saldo sistem |
| dilakukan_oleh | BIGINT FK | RecordingGU |
| diperiksa_oleh | BIGINT FK NULL | Pemeriksa |

### `DETAIL_STOK_OPNAME`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| stok_opname_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang |
| qty_sistem | DECIMAL(18,4) | Snapshot qty sistem |
| qty_fisik | DECIMAL(18,4) NULL | Hasil hitung fisik |
| selisih_qty | DECIMAL(18,4) | Fisik − sistem |
| hpp_referensi | DECIMAL(20,6) NULL | HPP referensi |
| nilai_selisih | DECIMAL(20,4) NULL | Selisih nilai |
| alasan_selisih | TEXT NULL | Penjelasan |
| status_tindak_lanjut | ENUM('belum','disetujui','ditolak','disesuaikan') | Tindak lanjut |

## 8.9 Transfer antarunit

### `TRANSFER_STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_transfer | VARCHAR(60) UNIQUE | Nomor transfer |
| unit_asal_id | BIGINT FK | Umumnya Tamanhati Store |
| unit_tujuan_id | BIGINT FK | Unit penerima |
| tanggal_transfer | DATETIME | Tanggal |
| status | ENUM('draft','dikirim','dalam_perjalanan','diterima_sebagian','diterima','batal') | Status |
| dikirim_oleh | BIGINT FK NULL | Petugas asal |
| diterima_oleh | BIGINT FK NULL | Petugas tujuan |
| dikirim_at | DATETIME NULL | Waktu kirim |
| diterima_at | DATETIME NULL | Waktu terima |
| catatan | TEXT NULL | Catatan |

### `DETAIL_TRANSFER_STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| transfer_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang |
| qty_dikirim | DECIMAL(18,4) | Qty kirim |
| qty_diterima | DECIMAL(18,4) NULL | Qty diterima |
| satuan_id | BIGINT FK | Satuan |
| hpp_asal_snapshot | DECIMAL(20,6) NULL | HPP asal untuk jejak nilai |
| catatan | TEXT NULL | Selisih/keterangan |

## 8.10 Kebutuhan khusus AdminGU: periode dan rekap

### `PERIODE_STOK`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID periode |
| unit_bisnis_id | BIGINT FK | Unit, misalnya Sukahati |
| kode_periode | VARCHAR(20) | Mis. 2026-10 |
| tanggal_mulai | DATE | Awal periode |
| tanggal_selesai | DATE | Akhir periode |
| status | ENUM('draft','aktif','ditutup') | Status |
| dibuka_oleh | BIGINT FK | Pembuka |
| ditutup_oleh | BIGINT FK NULL | Penutup |
| ditutup_at | DATETIME NULL | Waktu tutup |
| UNIQUE(unit_bisnis_id, kode_periode) | UNIQUE | Periode unik per unit |

### Rekap Pembelian dan Rekap Pengeluaran
Tidak dibuat tabel input manual terpisah. Keduanya dibuat sebagai query/view laporan dari:
- `PENERIMAANS` + `DETAIL_PENERIMAANS` untuk rekap pembelian/penerimaan aktual.
- `PENGELUARANS` + `DETAIL_PENGELUARANS` untuk rekap pengeluaran.
- `BARANGS`, `SATUANS`, `DIVISI_PEMINTAS`, dan `SUPPLIERS` untuk nama/kategori/penerima/supplier.
- `MUTASI_STOKS` dan `HPP_HISTORIES` untuk rekonsiliasi kuantitas dan nilai.

Kolom laporan Rekap Pembelian:
- tanggal, kode_barang, nama_barang, satuan, supplier, nomor_po, nomor_penerimaan, qty_receipt, qty_real, qty_return, qty_bersih, harga_unit, total_nilai.

Kolom laporan Rekap Pengeluaran:
- tanggal, kode_barang, nama_barang, satuan, qty_keluar, penerima/bagian, keterangan, hpp_saat_transaksi, total_nilai.

Kolom laporan Stok Harian:
- tanggal, kode_barang, nama_barang, satuan, qty_awal, hpp_awal, nilai_awal, qty_masuk, nilai_masuk, qty_tersedia, nilai_tersedia, hpp_rata_rata, qty_keluar, nilai_keluar, qty_akhir, hpp_akhir, nilai_akhir, qty_fisik, selisih.

### `KWH_RECORDS` (modul opsional)
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| unit_bisnis_id | BIGINT FK | Unit |
| tanggal_catat | DATE | Tanggal |
| meter_lwbp | DECIMAL(18,4) NULL | Angka meter LWBP |
| selisih_lwbp | DECIMAL(18,4) NULL | Pemakaian LWBP |
| meter_wbp | DECIMAL(18,4) NULL | Angka meter WBP |
| selisih_wbp | DECIMAL(18,4) NULL | Pemakaian WBP |
| tarif_lwbp | DECIMAL(20,6) NULL | Tarif |
| tarif_wbp | DECIMAL(20,6) NULL | Tarif |
| nominal_lwbp | DECIMAL(20,4) NULL | Nominal |
| nominal_wbp | DECIMAL(20,4) NULL | Nominal |
| keterangan | TEXT NULL | Keterangan |
| dicatat_oleh | BIGINT FK | User |

# 9. Matriks Kebutuhan AdminGU terhadap Tabel

| Kebutuhan/menu AdminGU | Tabel sumber/utama | Keterangan |
|---|---|---|
| Dashboard AdminGU | STOKS, MUTASI_STOKS, PEMBELIANS, PENERIMAANS, PENGELUARANS, STOK_OPNAMES | Ringkasan dari data transaksi |
| Master Barang | BARANGS, KATEGORI_BARANGS, SATUANS | Master barang global yang dipakai bersama |
| Data User/Bagian | DIVISI_PEMINTAS | Sumber daftar DATA USER Excel |
| Data Pembelian/Penerimaan | PEMBELIANS, DETAIL_PEMBELIANS, PENERIMAANS, DETAIL_PENERIMAANS, SUPPLIERS | Menyimpan PO dan aktual penerimaan |
| Pencatatan/Rekap Pengeluaran | PENGELUARANS, DETAIL_PENGELUARANS, DIVISI_PEMINTAS | Qty, penerima, keterangan, HPP |
| Perhitungan Persediaan & HPP | STOKS, MUTASI_STOKS, HPP_HISTORIES, DETAIL_PENERIMAANS, DETAIL_PENGELUARANS | Moving weighted average |
| Rekap Pembelian | DETAIL_PENERIMAANS, PENERIMAANS, SUPPLIERS, BARANGS | Qty, harga, total per tanggal/barang/supplier |
| Rekap Pengeluaran | DETAIL_PENGELUARANS, PENGELUARANS, DIVISI_PEMINTAS, BARANGS | Qty, HPP, total per tanggal/barang/bagian |
| Stok Akhir | STOKS, SALDO_STOK_PERIODE | Qty, HPP, nilai akhir |
| Stok Fisik & Selisih | STOK_OPNAMES, DETAIL_STOK_OPNAME | Qty fisik vs sistem |
| Laporan Periode | PERIODE_STOK dan seluruh tabel transaksi | Filter periode dan ekspor |
| Rekonsiliasi/Koreksi | MUTASI_STOKS, HPP_HISTORIES, ACTIVITY_LOGS | Koreksi terlacak |
| KWH | KWH_RECORDS | Modul utilitas terpisah |

# 10. Aturan Teknis dan Integritas Data

1. Semua tabel transaksi memiliki foreign key dan indeks untuk `unit_bisnis_id`, tanggal, nomor dokumen, status, serta barang.
2. Gunakan transaksi database (DB transaction) saat posting penerimaan/pengeluaran agar header, detail, mutasi, saldo, dan histori HPP tersimpan atomik.
3. `STOKS` adalah cache/saldo terkini yang diperbarui dari posting ledger; jangan mengubahnya langsung dari form.
4. `MUTASI_STOKS` tidak dihapus permanen setelah posted. Pembatalan memakai reversal.
5. Unique constraint pada kode barang, nomor dokumen, dan kombinasi saldo mencegah duplikasi.
6. Simpan `created_by`, `updated_by`, `posted_by`, `posted_at`, serta audit perubahan penting.
7. Semua query transaksi harus dibatasi berdasarkan unit bisnis sesuai role.
8. HPP dan nilai persediaan menggunakan tipe DECIMAL, bukan FLOAT.
9. Detail transaksi menyimpan snapshot harga/HPP saat transaksi untuk menjaga laporan historis.
10. Periode yang sudah ditutup hanya dapat dibuka kembali oleh kewenangan khusus dan tercatat di audit log.
11. `BARANGS.kode_barang` unik secara global; transaksi hanya boleh memilih barang yang berstatus aktif.
12. Kombinasi saldo `unit_bisnis_id + barang_id + lokasi_penyimpanan_id` harus unik; implementasi MySQL perlu menangani nilai lokasi NULL secara konsisten agar tidak menghasilkan saldo ganda.
13. `DIVISI_PEMINTAS` hanya dapat dipilih sebagai peminta jika `dapat_mengajukan = true`, dan sebagai penerima jika `dapat_menerima = true`.
14. `DETAIL_PENGELUARANS.divisi_peminta_id` boleh NULL hanya jika jenis pengeluaran memang tidak ditujukan ke bagian/penerima internal atau alasan pengecualian disimpan.

# 11. Kebutuhan Fungsional Utama

- **FR-01** Sistem menyediakan login dan akses sesuai role.
- **FR-02** Superadmin dapat mengelola unit bisnis, user, role, permission, dan activity log.
- **FR-03** Master barang global dapat digunakan oleh seluruh unit bisnis; stoknya tetap dipisahkan per unit dan lokasi.
- **FR-04** AdminStore dapat mencatat pembelian luar, penerimaan, stok, pengeluaran, dan laporan Store.
- **FR-05** RecordingGU dapat mencatat penerimaan, pengeluaran, pengembalian barang sisa, dan opname harian.
- **FR-06** RecordingGU dapat membuat daftar kebutuhan/draft PO dari hasil opname.
- **FR-07** AdminGU dapat melihat dan merekonsiliasi transaksi operasional Sukahati.
- **FR-08** AdminGU dapat melihat HPP, stok awal, pembelian, pengeluaran, stok akhir, nilai persediaan, dan selisih fisik.
- **FR-09** Sistem menghasilkan rekap pembelian dan pengeluaran berdasarkan periode.
- **FR-10** Sistem menghitung HPP rata-rata tertimbang dari seluruh nilai penerimaan aktual.
- **FR-11** Sistem menyimpan kartu stok/mutasi dan histori HPP.
- **FR-12** Sistem mendukung ekspor laporan.
- **FR-13** Sistem memisahkan stok per unit bisnis dan lokasi.
- **FR-14** Sistem mencatat audit trail untuk transaksi dan perubahan master.
- **FR-15** Master Divisi & Penerima dapat diklasifikasikan untuk fungsi peminta, penerima, atau keduanya.
- **FR-16** Detail pengeluaran menyimpan penerima per baris agar laporan pengeluaran per divisi/bagian akurat.
- **FR-17** Barang global dapat digunakan lintas unit tanpa duplikasi master, sedangkan stok dan HPP tetap terpisah per unit/lokasi.

# 12. Pertanyaan Bisnis yang Belum Final

Hal-hal berikut tidak boleh diputuskan hanya dari asumsi teknis:
1. Apakah AdminGU hanya memeriksa/merekap transaksi RecordingGU, atau juga boleh input transaksi tertentu?
2. Siapa yang membuat PO final dan siapa yang menyetujui PO?
3. Apakah `Qty Real` sudah neto setelah `Qty Return`, atau retur harus dikurangkan terpisah?
4. Bagaimana nilai barang sisa yang dikembalikan: memakai HPP saat pengeluaran asal atau aturan lain?
5. Apakah pengeluaran stok negatif dilarang sepenuhnya?
6. Apakah HPP diposting setiap transaksi atau dibukukan per hari? Rekomendasi sistem: setiap transaksi secara kronologis dengan laporan harian.
7. Bagaimana perlakuan penerimaan dari Tamanhati Store ke Sukahati: rancangan awal menggunakan stok keluar Store dan penerimaan masuk Sukahati; apakah nilai transfer mengikuti HPP Store perlu dikonfirmasi.
8. Apakah modul KWH tetap menjadi bagian WMS atau hanya modul tambahan?

# 13. Tahapan Implementasi yang Disarankan

1. Finalisasi proses bisnis dan matriks permission.
2. Finalisasi ERD dan migration database, termasuk unique key saldo per unit-barang-lokasi dan indeks laporan.
3. Bangun autentikasi, unit bisnis, user, role, permission.
4. Bangun master barang, kategori, satuan, supplier, divisi, lokasi.
5. Bangun ledger stok dan saldo.
6. Bangun pembelian, penerimaan, pengeluaran, pengembalian, transfer.
7. Bangun opname dan rekomendasi kebutuhan PO.
8. Bangun engine HPP dan histori perhitungan.
9. Bangun dashboard dan menu AdminGU untuk rekap Excel.
10. Bangun laporan, ekspor, audit, dan modul KWH jika disetujui.
11. Uji rekonsiliasi hasil website terhadap sampel Excel sebelum go-live.

---

**Catatan akhir:** ERD dan atribut pada versi ini adalah rancangan implementasi yang disarankan berdasarkan ERD awal dan struktur workbook yang diperiksa. Sebelum migration Laravel dibuat, keputusan bisnis pada Bagian 12 harus dikonfirmasi, terutama hak input AdminGU, alur PO, dan perlakuan retur.
