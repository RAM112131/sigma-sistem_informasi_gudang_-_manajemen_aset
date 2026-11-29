# Integrated Warehouse Management System (IWMS)

## Rancangan Menu Website --- Versi 1.0

Dokumen ini memuat rancangan menu untuk lima role: Super Admin, SVP,
Admin Gudang Umum, Recording, dan Admin Gudang Store. Ini adalah
rancangan awal; hak akses dan workflow rinci masih perlu dikonfirmasi.

------------------------------------------------------------------------

# 1. Struktur Role

1.  **Super Admin** --- mengelola konfigurasi sistem, pengguna, role,
    hak akses, master data global, dan monitoring keseluruhan.
2.  **SVP** --- memeriksa dan menyetujui atau menolak PO.
3.  **Admin Gudang Umum (Admin GU)** --- administrasi GU, membuat PO ke
    supplier atau Store, monitoring operasional, rekapitulasi, dan
    laporan.
4.  **Recording** --- pencatatan operasional barang masuk dan barang
    keluar di Gudang Umum serta membuat permintaan/PO ke Store.
5.  **Admin Gudang Store** --- memproses permintaan yang disetujui,
    menyiapkan barang, dan mengelola pengiriman dari Gudang Store.

# 2. Menu Super Admin

**Tujuan:** pengelolaan sistem secara keseluruhan. Super Admin bukan
pelaksana transaksi gudang sehari-hari dan tidak otomatis menjadi
approver PO.

## 2.1 Dashboard

-   Ringkasan pengguna aktif
-   Ringkasan jumlah gudang
-   Ringkasan jumlah barang
-   Ringkasan transaksi
-   PO menunggu approval
-   Ringkasan aktivitas unit bisnis

## 2.2 Manajemen Pengguna

-   Data Pengguna
-   Tambah Pengguna
-   Edit Pengguna
-   Nonaktifkan Pengguna
-   Reset Password
-   Role dan Hak Akses
-   Penempatan Gudang
-   Penempatan Unit Bisnis
-   Riwayat Login

## 2.3 Master Data

-   Master Barang
-   Kategori Barang
-   Satuan Barang
-   Master Gudang
-   Master Unit Bisnis
-   Master Pemakai
-   Master Supplier

## 2.4 Manajemen Organisasi

-   Struktur Organisasi
-   Relasi Gudang dan Unit Bisnis
-   Pengaturan Akses Unit
-   Pengaturan Akses Gudang

## 2.5 Monitoring Transaksi

-   Semua Purchase Order
-   Semua Approval
-   Semua Penerimaan
-   Semua Pengeluaran
-   Semua Pengiriman
-   Semua Perpindahan Stok

## 2.6 Konfigurasi Sistem

-   Pengaturan Umum
-   Pengaturan Nomor Dokumen
-   Pengaturan Periode
-   Pengaturan HPP
-   Pengaturan Workflow Approval
-   Pengaturan Status Transaksi

## 2.7 Audit dan Laporan

-   Activity Log
-   Riwayat Perubahan Data
-   Audit Transaksi
-   Laporan Global
-   Export Data

# 3. Menu SVP

**Tujuan:** pemeriksaan dan persetujuan PO serta pemantauan status
permintaan dan pemenuhan.

## 3.1 Dashboard

-   Ringkasan PO menunggu persetujuan
-   Ringkasan PO disetujui
-   Ringkasan PO ditolak
-   Ringkasan pengiriman dan penerimaan

## 3.2 Approval

-   PO Menunggu Persetujuan
-   PO Disetujui
-   PO Ditolak
-   Riwayat Approval

## 3.3 Monitoring

-   PO Recording ke Store
-   PO Admin GU ke Store
-   PO Admin GU ke Supplier
-   Monitoring Pengiriman
-   Monitoring Penerimaan

## 3.4 Laporan

-   Laporan Pembelian
-   Laporan Permintaan Barang
-   Laporan Status PO
-   Laporan Aktivitas Gudang

Pada halaman approval, SVP perlu dapat melihat pemohon, unit bisnis,
tujuan PO, supplier atau gudang tujuan, rincian barang, kuantitas,
harga/nilai jika tersedia, alasan permintaan, dan catatan. SVP dapat
menyetujui atau menolak dengan memberikan catatan.

# 4. Menu Admin Gudang Umum

**Tujuan:** administrasi Gudang Umum, pembuatan PO, pemantauan
operasional Recording, rekapitulasi, dan laporan.

## 4.1 Dashboard

-   Ringkasan stok Gudang Umum
-   Ringkasan nilai persediaan
-   Ringkasan PO
-   Ringkasan penerimaan dan pengeluaran
-   Ringkasan pengeluaran per divisi
-   Peringatan stok minimum

## 4.2 Purchase Order

-   Buat PO Supplier
-   Buat PO ke Store
-   Daftar PO
-   PO Menunggu Approval
-   PO Disetujui
-   PO Ditolak
-   Riwayat PO

## 4.3 Monitoring Gudang

-   Monitoring Penerimaan Recording
-   Monitoring Pengeluaran Recording
-   Monitoring Pengiriman Store
-   Monitoring Stok GU
-   Monitoring Stok Minimum

## 4.4 Master Data

-   Master Barang
-   Kategori Barang
-   Satuan Barang
-   Master Supplier
-   Master Pemakai
-   Master Penerima

**Catatan:** rancangan awal menempatkan pengelolaan master global pada
Super Admin. Kewenangan Admin GU untuk menambah atau mengedit master
perlu dikonfirmasi.

## 4.5 Rekapitulasi

-   Rekap Pengeluaran
-   Rekap Pembelian
-   Rekap Stok Harian
-   Rekap Stok Bulanan
-   Rekap HPP
-   Rekap Nilai Persediaan
-   Rekap Pengeluaran per Divisi
-   Rekap Selisih Stok

## 4.6 Inventory

-   Stok Gudang Umum
-   Kartu Stok
-   Riwayat Barang Masuk
-   Riwayat Barang Keluar
-   Stock Opname
-   Penyesuaian Stok

## 4.7 Utilitas

-   Pencatatan KWH
-   Laporan KWH

## 4.8 Laporan

-   Laporan Harian
-   Laporan Mingguan
-   Laporan Bulanan
-   Export Excel
-   Cetak Laporan

Admin GU terutama melakukan monitoring dan rekapitulasi. Pencatatan
fisik penerimaan dan pengeluaran harian dilakukan oleh Recording agar
tidak terjadi pencatatan transaksi ganda.

# 5. Menu Recording

**Tujuan:** pencatatan operasional barang masuk dan barang keluar di
Gudang Umum.

## 5.1 Dashboard

-   Ringkasan stok GU
-   PO yang dibuat Recording
-   PO menunggu approval
-   Barang yang sedang dikirim
-   Penerimaan yang perlu dikonfirmasi

## 5.2 Purchase Order

-   Buat PO ke Store
-   Daftar PO Saya
-   PO Menunggu Approval
-   PO Disetujui
-   PO Ditolak
-   Riwayat PO

## 5.3 Barang Masuk

-   Penerimaan dari Supplier
-   Penerimaan dari Store
-   Konfirmasi Penerimaan
-   Penerimaan Sebagian
-   Riwayat Barang Masuk

## 5.4 Barang Keluar

-   Input Barang Keluar
-   Pengeluaran per Pemakai
-   Riwayat Barang Keluar

## 5.5 Inventory

-   Stok Gudang Umum
-   Kartu Stok
-   Riwayat Pergerakan Barang
-   Stock Opname

## 5.6 Laporan

-   Laporan Barang Masuk
-   Laporan Barang Keluar
-   Laporan Stok

Recording mencatat jumlah barang yang benar-benar diterima atau
dikeluarkan. Stok GU bertambah setelah penerimaan dikonfirmasi dan
berkurang setelah pengeluaran disimpan sesuai aturan transaksi.

# 6. Menu Admin Gudang Store

**Tujuan:** pengelolaan stok Store, pemenuhan permintaan yang disetujui,
dan pengiriman barang.

## 6.1 Dashboard

-   Ringkasan stok Store
-   Permintaan menunggu proses
-   Barang yang harus disiapkan
-   Pengiriman berjalan

## 6.2 Permintaan Barang

-   Permintaan dari Recording
-   Permintaan dari Admin GU
-   Permintaan Menunggu Proses
-   Permintaan Disetujui
-   Riwayat Permintaan

## 6.3 Pemenuhan Barang

-   Daftar Barang yang Harus Disiapkan
-   Proses Picking
-   Konfirmasi Kuantitas
-   Barang Siap Kirim

## 6.4 Pengiriman

-   Buat Surat Jalan
-   Daftar Pengiriman
-   Konfirmasi Pengiriman
-   Pengiriman Sebagian
-   Status Pengiriman
-   Riwayat Pengiriman

## 6.5 Inventory Store

-   Stok Gudang Store
-   Kartu Stok
-   Barang Masuk
-   Barang Keluar
-   Stock Opname

## 6.6 Laporan

-   Laporan Permintaan
-   Laporan Pengiriman
-   Laporan Stok Store
-   Laporan Pergerakan Barang

Admin Gudang Store hanya memproses permintaan setelah persetujuan SVP
sesuai workflow yang ditetapkan.

# 7. Alur Integrasi Antarrole

## 7.1 Recording meminta barang dari Store

1.  Recording membuat PO/permintaan ke Store.
2.  Sistem mengirim permintaan ke antrean approval SVP.
3.  SVP menyetujui atau menolak permintaan.
4.  Jika disetujui, permintaan masuk ke Admin Gudang Store.
5.  Admin Gudang Store menyiapkan barang dan membuat pengiriman.
6.  Recording memeriksa barang yang tiba dan mengonfirmasi jumlah
    diterima.
7.  Stok Gudang Umum bertambah berdasarkan jumlah yang benar-benar
    diterima.

## 7.2 Admin GU membeli dari supplier

1.  Admin GU membuat PO kepada supplier.
2.  SVP memeriksa dan menyetujui atau menolak PO.
3.  Jika disetujui, PO diteruskan kepada supplier.
4.  Supplier mengirim barang.
5.  Recording memeriksa dan mencatat penerimaan aktual.
6.  Stok Gudang Umum bertambah berdasarkan penerimaan yang dikonfirmasi.

## 7.3 Admin GU meminta barang dari Store

1.  Admin GU membuat PO/permintaan ke Store.
2.  SVP melakukan approval.
3.  Admin Gudang Store memproses permintaan yang disetujui.
4.  Admin Gudang Store menyiapkan dan mengirim barang.
5.  Recording mengonfirmasi penerimaan di Gudang Umum.
6.  Stok GU diperbarui berdasarkan jumlah diterima.

## 7.4 Recording mengeluarkan barang ke divisi

1.  Recording memilih barang dan memasukkan kuantitas keluar.
2.  Recording memilih divisi atau penerima.
3.  Sistem memvalidasi ketersediaan stok.
4.  Recording menyimpan transaksi pengeluaran.
5.  Stok GU berkurang.
6.  Data transaksi tersedia untuk rekap pengeluaran per divisi oleh
    Admin GU.

# 8. Aturan Penting Sistem

1.  **Pemisahan PO eksternal dan permintaan internal:** pembelian dari
    supplier merupakan transaksi pembelian eksternal. Permintaan barang
    dari Store merupakan permintaan/transfer antar-gudang, meskipun
    istilah PO internal tetap dapat digunakan pada tampilan.
2.  **Approval:** PO yang termasuk dalam alur persetujuan harus
    disetujui SVP sebelum diproses lebih lanjut.
3.  **Penerimaan aktual:** stok GU tidak bertambah hanya karena barang
    dinyatakan telah dikirim. Stok bertambah setelah Recording
    mengonfirmasi penerimaan.
4.  **Pengiriman sebagian:** sistem harus mendukung jumlah dikirim dan
    jumlah diterima yang berbeda, termasuk pencatatan selisih.
5.  **Audit:** perubahan dan koreksi transaksi harus memiliki riwayat
    pengguna, waktu, alasan, serta nilai sebelum dan sesudah.
6.  **Master barang bersama:** satu kode barang digunakan lintas gudang.
    Saldo stok disimpan terpisah berdasarkan gudang.
7.  **Hak akses:** pengguna hanya dapat mengakses gudang dan unit bisnis
    sesuai penugasan.
8.  **Pemisahan tugas:** Super Admin mengelola sistem; SVP melakukan
    approval; Recording dan Admin Store menjalankan transaksi
    operasional; Admin GU mengelola administrasi dan rekap.

# 9. Elemen Navigasi Umum

Setiap role dapat memiliki elemen navigasi umum sesuai hak akses: -
Profil Saya - Notifikasi - Ubah Password - Bantuan/Panduan - Keluar

# 10. Hal yang Masih Perlu Dikonfirmasi

Sebelum rancangan menu dikunci dan diterjemahkan menjadi database serta
aplikasi, hal berikut perlu dipastikan:

1.  Apakah Admin GU boleh menambah atau mengedit master barang,
    supplier, divisi, dan satuan, atau hanya Super Admin?
2.  Apakah Gudang Store hanya melayani Gudang Umum atau juga unit bisnis
    lain?
3.  Apakah semua PO Admin GU (ke supplier maupun Store) dan PO Recording
    ke Store wajib melalui SVP?
4.  Apakah Admin GU hanya merekap pengeluaran yang dicatat Recording,
    atau juga perlu membuat transaksi pengeluaran sendiri?
5.  Apakah stock opname dilakukan oleh Recording, Admin GU, Admin Store,
    atau lebih dari satu role?

------------------------------------------------------------------------

**Status dokumen:** Rancangan menu awal IWMS versi 1.0. Dokumen ini
menjadi dasar diskusi lanjutan untuk matriks hak akses, workflow rinci,
ERD database, dan desain antarmuka website.
