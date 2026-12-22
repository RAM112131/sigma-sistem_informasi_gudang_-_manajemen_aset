# PRODUCT REQUIREMENTS DOCUMENT (PRD)
## Multi-Business Unit Warehouse Management System (WMS)

**Versi:** 0.9 — Master barang global dengan akses unit melalui `STOKS`; digitalisasi persediaan GU tanpa modul PR/PO dan approval SVP  
**Status:** Draft product baseline untuk validasi pemilik proses sebelum development  
**Basis:** konsep role dan keputusan bisnis pengguna, ERD dasar pengguna, workbook `10-OKTOBER.GU 26.xlsx`, dan revisi master barang global v0.9.

> Dokumen ini mempertahankan keputusan struktur inti dari versi 0.6–0.8, tetapi menegaskan bahwa `BARANGS` adalah master global tanpa kolom `scope`. Akses barang per unit bisnis ditandai oleh baris `STOKS` aktif; tidak ada tabel relasi baru. Empat role aplikasi adalah SUPERADMIN, ADMINSTORE, RECORDINGGU, dan ADMINGU. Nama kolom dan tipe data merupakan rancangan database; penambahan field aplikasi yang tidak ada di Excel diberi penanda.

---

# 1. Ringkasan Produk

WMS adalah aplikasi terpusat untuk mengelola persediaan Tamanhati Store dan Gudang Umum Sukahati. Satu aplikasi dan database digunakan bersama, tetapi saldo, transaksi, lokasi penyimpanan, dan kewenangan dipisahkan berdasarkan unit bisnis.

**Unit bisnis awal**
- **Tamanhati Store** — proses persediaan dikelola oleh `ADMINSTORE`.
- **Sukahati / Gudang Umum (GU)** — aktivitas fisik dijalankan oleh `RECORDINGGU`, sedangkan seluruh pencatatan workbook Excel GU dilakukan oleh `ADMINGU`.

**Role aplikasi:** `SUPERADMIN`, `ADMINSTORE`, `RECORDINGGU`, dan `ADMINGU`.

**Tujuan produk**
1. Menggantikan workbook `10-OKTOBER.GU 26.xlsx` dengan halaman input terstruktur dan laporan otomatis.
2. Menjamin satu kejadian barang masuk/keluar hanya menghasilkan satu pencatatan dan satu mutasi stok.
3. Memisahkan pelaksana fisik, pencatat administrasi, dan pengelola stok Store; proses PR/PO tetap berada di sistem perusahaan.
4. Mempertahankan perhitungan stok/HPP harian yang ada di workbook GU sampai pemilik proses menyetujui perubahan rumus.
5. Menyediakan saldo per unit dan lokasi, kartu stok, histori HPP, stok opname khusus Gudang Umum, serta audit trail.

**Prinsip produk yang tidak boleh ditafsirkan berbeda oleh developer**
- `ADMINGU` adalah **single system-entry owner** untuk seluruh data GU yang sekarang diinput dalam workbook: master barang, DATA USER, penerimaan/pembelian, pengeluaran, perhitungan saldo/HPP, stok fisik, rekap, dan KWH.
- `RECORDINGGU` adalah **physical-operation owner** untuk GU. RecordingGU menyerahkan bukti/hasil pemeriksaan fisik kepada AdminGU dan tidak membuat transaksi penerimaan/pengeluaran/opname kedua di aplikasi.
- `ADMINSTORE` menginput dan mem-posting transaksi persediaan Store. Aturan kepemilikan input AdminGU tidak berlaku untuk workbook/administrasi Store.
- WMS tidak memiliki role SVP, modul PR/PO, maupun approval pengadaan.
- Saldo stok hanya berubah dari transaksi berstatus `posted` atau penyesuaian opname GU yang telah disetujui. Menyimpan draft tidak mengubah stok.
- Tidak digunakan tabel `USER_UNIT_BISNIS` dan `BARANG_UNIT_BISNIS` pada rancangan inti; akses barang per unit bisnis ditandai oleh baris `STOKS` aktif.

**Dalam ruang lingkup**: master, penerimaan aktual, pengeluaran aktual, stok/HPP, opname GU, rekomendasi kebutuhan pengadaan, laporan persediaan, KWH, audit dan ekspor.

**Di luar ruang lingkup**: pembuatan/pengajuan PR, pembuatan PO, persetujuan PR/PO, dan workflow pengadaan pada sistem perusahaan. WMS hanya menyimpan nomor PR/PO eksternal sebagai referensi bila diperlukan.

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
- Kode barang dan nama barang unik secara global tanpa membedakan huruf besar/kecil (case-insensitive). Aturan ini berlaku untuk input manual, quick-add, impor master barang, dan impor stok awal.
- Nama, kategori/jenis, dan satuan diambil dari master; tidak diketik ulang pada transaksi.
- Master barang (`BARANGS`) bersifat global tanpa kolom `scope`. Tidak ada tabel aktivasi barang per unit baru; akses barang pada suatu unit bisnis ditandai oleh baris `STOKS` aktif untuk kombinasi `(unit_bisnis_id, barang_id)`.
- Kategori dan satuan harus berupa data master terpisah yang aktif.
- Minimum stok global pada `BARANGS` hanya nilai default awal (0 untuk barang baru); batas minimum operasional per unit disimpan pada `STOKS.minimum_stok`.
- Pencabutan akses barang dari unit bisnis hanya boleh dilakukan bila `STOKS.qty = 0` dan tidak ada riwayat transaksi barang tersebut di unit itu; akses yang dicabut ditandai `STOKS.is_aktif = false` tanpa menghapus baris.
- Super Admin, AdminGU, dan AdminStore dapat membuat/menambah master barang melalui quick-add sesuai permission `barang.create`; RecordingGU bersifat read-only.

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

Pada worksheet harian, barang yang dipilih untuk unit bisnis harus memiliki akses aktif pada `STOKS` unit tersebut. Quick-add membuat/menghubungkan master barang global sekaligus mengaktifkan akses ke unit yang sedang digunakan. Impor stok awal tidak boleh menimpa data master global (`harga_satuan`, `minimum_stok`); nilai khusus unit dicatat pada `STOKS`.

## 2.4 Rumus Excel yang menjadi aturan bisnis awal

Pola formula worksheet harian:
- `R = P * Q` — nilai stok awal.
- `S = SUMIFS(Qty Real, Part Number, Kode Barang)` — qty pembelian/diterima berdasarkan kode.
- `T = IFERROR(VLOOKUP(Kode Barang, tabel penerimaan, kolom Cost, FALSE), 0)` — mengambil harga Cost dari kecocokan pertama yang ditemukan oleh VLOOKUP.
- `U = S * T` — nilai pembelian menurut formula workbook; seluruh Qty Real yang terjumlah untuk kode barang dikalikan satu harga hasil VLOOKUP.
- `V = P + S` — qty tersedia.
- `W = R + U` — nilai tersedia.
- `X = IFERROR(W / V, 0)` — HPP rata-rata.
- `Y = SUMIFS(Qty Pengeluaran, Kode Barang)` — qty keluar.
- `Z = X`; `AA = Z * Y` — harga dan nilai pengeluaran.
- `AB = V - Y` — qty akhir.
- `AC = X`; `AD = AC * AB` — HPP dan nilai stok akhir.
- `AG = AF - AB` — selisih fisik terhadap stok sistem.
- Worksheet hari berikutnya mengambil qty akhir dan HPP hari sebelumnya sebagai stok awal.

**Catatan kesetiaan terhadap Excel:** formula workbook memang menjumlahkan seluruh `Qty Real` dengan `SUMIFS`, tetapi mengambil satu nilai `Cost` melalui `VLOOKUP` (kecocokan pertama) lalu mengalikan keduanya. PRD v0.7 menetapkan website mengikuti perilaku formula tersebut karena kebutuhan yang disampaikan adalah mempertahankan rumus Excel. Jika satu kode barang diterima dengan beberapa Cost berbeda dalam hari yang sama, hasil formula dapat berbeda dari penjumlahan nilai setiap baris penerimaan. Perbedaan ini harus ditampilkan/diuji saat rekonsiliasi, bukan diam-diam diubah oleh developer.

## 2.5 Kebutuhan rekap Excel dan klasifikasi pengeluaran

`REKAP PEMBELIAN` mengelompokkan pembelian/penerimaan per barang dan tanggal: Qty, Harga, Total. `REKAP PENGELUARAN` mengelompokkan pengeluaran per barang dan tanggal: Qty, Harga, Total. Keduanya harus menjadi laporan terhitung dari transaksi sumber, bukan form input baru.

Pada worksheet harian, kolom `USER` adalah bagian/area penerima, bukan akun login; `JENIS BARANG` adalah klasifikasi barang dari master. Keduanya tidak boleh dipakai sebagai pengganti satu sama lain.

AdminGU membutuhkan rekap keseluruhan per divisi/area/penerima, sedangkan kebutuhan RecordingGU untuk melihat pengeluaran produksi merupakan **filter atas data pengeluaran yang sama**, bukan modul/tabel transaksi lain. Workbook yang dianalisis belum mempunyai kolom eksplisit yang membedakan tujuan pemakaian seperti produksi, teknisi, atau operasional. Oleh karena itu PRD mengusulkan field aplikasi tambahan `kategori_penggunaan` pada detail pengeluaran. Nilai awal yang diusulkan: `produksi`, `teknisi`, `operasional`, `lainnya`, `belum_diklasifikasikan`. Field ini harus diisi berdasarkan bukti/keterangan yang tersedia; AdminGU tidak boleh menebak klasifikasi. `kategori_penggunaan` berbeda dari `jenis_barang`.

Jika field tersebut belum disepakati oleh pemilik proses, implementasi awal tetap menampilkan rekap per barang dan per USER/divisi/area, sedangkan laporan khusus produksi ditunda sampai kamus kategorinya disetujui.

## 2.6 KWH

Worksheet KWH mencatat tanggal, meter LWBP, selisih, meter WBP, selisih, nominal LWBP/WBP, dan keterangan. Rumus yang terlihat mencakup selisih pembacaan meter dan nominal berdasarkan tarif.

KWH dimodelkan sebagai modul terpisah dari persediaan barang. Detail tarif dan komponen meter perlu dikonfirmasi sebelum modul ini diimplementasikan.

## 2.7 Temuan yang harus divalidasi sebelum migrasi

- Tanggal pada sebagian worksheet harian tidak selalu cocok dengan nomor sheet atau nama file. Tanggal transaksi aktual harus menjadi acuan.
- Sesuai formula worksheet, kuantitas pembelian yang dijumlahkan adalah `Qty Real`; `Qty Return` tetap disimpan sebagai data sumber dan tidak dikurangkan lagi dalam rumus stok agar tidak terjadi pengurangan ganda. Validasi sampel tetap dilakukan saat migrasi.
- Beberapa baris penerimaan untuk satu barang dapat memiliki Cost berbeda; formula Excel yang ada tetap menggunakan Cost hasil VLOOKUP pertama untuk seluruh Qty Real yang dijumlahkan pada kode tersebut.
- Batas baris worksheet Excel bukan jumlah transaksi aktual; impor hanya baris yang berisi data.
- Perlakuan barang sisa yang dikembalikan dan dampak nilainya ke HPP harus ditetapkan.

# 3. Role, Tanggung Jawab, dan Batas Akses

| Role | Cakupan | Boleh melakukan | Tidak boleh melakukan |
|---|---|---|---|
| `SUPERADMIN` | Global | Mengelola pengguna, role, permission, unit bisnis, master global, dan audit | Tidak menjadi operator transaksi rutin dan tidak menjalankan approval PR/PO |
| `ADMINSTORE` | Tamanhati Store | Mengelola penerimaan supplier, stok Store, pengeluaran Store termasuk pengeluaran ke GU, laporan Store | Tidak mengubah saldo GU secara langsung dan tidak mengelola PR/PO di WMS |
| `RECORDINGGU` | Operasional fisik GU | Menerima/memeriksa barang, menyerahkan barang ke divisi/area, menghitung fisik, memeriksa barang sisa, memantau stok dan menyampaikan kebutuhan stok rendah | Tidak membuat/mem-posting transaksi stok GU di aplikasi dan tidak menginput ulang transaksi AdminGU |
| `ADMINGU` | Administrasi GU | Menginput dan mem-posting penerimaan/pengeluaran GU, master barang dan penerima, stok/HPP, hasil opname, rekap, rekomendasi kebutuhan pengadaan, KWH, laporan dan ekspor | Tidak membuat PR/PO atau melakukan approval pengadaan di WMS; tidak mem-posting transaksi Store |

## 3.1 Aturan pemisahan pelaksana fisik dan pencatat sistem

1. AdminGU adalah satu-satunya role yang membuat dan mem-posting transaksi penerimaan, pengeluaran, hasil opname, dan pengembalian GU yang menjadi pengganti workbook.
2. RecordingGU bertanggung jawab terhadap aktivitas fisik: menerima/memeriksa barang, menyerahkan barang ke bagian peminta, menghitung stok fisik, serta memeriksa kondisi barang sisa. Hasilnya disampaikan kepada AdminGU melalui bukti/konfirmasi yang dapat ditelusuri.
3. AdminGU memasukkan data dari bukti tersebut satu kali ke aplikasi. Sistem menyimpan `dicatat_oleh` sebagai AdminGU dan, bila diketahui, `pelaksana_fisik_id` sebagai petugas fisik.
4. RecordingGU tidak diberi tombol create/edit/post transaksi stok GU. Menu RecordingGU untuk stok bersifat monitoring/read-only.
5. Penerimaan/pengeluaran Store dicatat oleh AdminStore.
6. Aktivitas fisik dan pencatatan sistem adalah dua tanggung jawab berbeda, tetapi hanya pencatatan sistem yang menghasilkan mutasi stok WMS.

## 3.2 Pemisahan master penerima dan akun aplikasi

Nama pada worksheet `DATA USER` seperti Area Kotor, Area Jeroan, Area Bersih, Klasifikasi, Parman A–F, dan Boneless dimodelkan sebagai master divisi/bagian/area/penerima. Nama tersebut bukan akun login aplikasi.

## 3.3 Batas WMS dan sistem pengadaan perusahaan

1. PR/PO dan seluruh persetujuan pengadaan dilakukan pada sistem perusahaan yang sudah tersedia.
2. WMS tidak membuat nomor PR/PO, tidak mengirim dokumen approval, tidak menyimpan status persetujuan, dan tidak menyediakan dashboard approval.
3. AdminGU membuat **Laporan Kebutuhan/Pengadaan** dari data stok, minimum stok, pemakaian, dan kebutuhan periode. Laporan menjadi bahan pengajuan PR melalui sistem perusahaan.
4. WMS boleh menyimpan `nomor_pr_eksternal` dan `nomor_po_eksternal` sebagai referensi setelah nomor tersedia. Field ini hanya metadata, bukan workflow.
5. Rekomendasi kebutuhan tidak mengunci stok, tidak memesan barang, dan tidak mengubah saldo.


# 4. Menu Aplikasi per Role

## 4.1 SUPERADMIN
1. Dashboard Global — ringkasan user, unit, persediaan dan transaksi.
2. Manajemen Unit Bisnis.
3. Manajemen Pengguna.
4. Role & Permission.
5. Master Data Global — barang, kategori, satuan, supplier, divisi/penerima dan lokasi. Saat membuat, mengimpor, atau menghubungkan barang, Super Admin wajib memilih minimal satu unit bisnis aktif; barang tetap tersimpan sebagai master global.
6. Activity Log & Audit.

## 4.2 ADMINSTORE
1. Dashboard Store.
2. Master Barang — lihat/pilih master global dan kelola barang sesuai permission; dengan `barang.create` dapat membuat barang manual maupun quick-add. Akses unit bisnis otomatis diberikan untuk seluruh unit bisnis aktif yang ditugaskan kepada pengguna.
3. Penerimaan Supplier — catat barang aktual yang datang dan posting stok Store; quick-add barang baru tersedia pada form penerimaan dan stok awal.
4. Pengeluaran Store — pengeluaran ke karyawan, unit lain, maupun Gudang Umum.
5. Stok Store, Kartu Stok & Mutasi — daftar dan ringkasan stok hanya memuat barang dengan akses `STOKS` aktif di unit Store; quick-add pada form stok awal membuat master global lalu mengaktifkan akses Store.
6. Laporan Penerimaan, Pengeluaran, dan Persediaan Store dalam satu menu Laporan Store.
7. Referensi dokumen PR/PO eksternal (opsional, hanya nomor referensi).

**Tidak termasuk AdminStore:** Stok Opname. Konsep, menu, dokumen, dan alur stok opname hanya berlaku untuk Gudang Umum; Store tidak memiliki stok opname.

## 4.3 RECORDINGGU
1. Dashboard Operasional GU.
2. Monitoring Stok GU — read-only; RecordingGU tidak dapat membuat/mengubah master barang atau quick-add.
3. Monitoring Penerimaan & Pengeluaran GU — read-only atas data AdminGU.
4. Monitoring Stok Minimum — daftar barang yang perlu diinformasikan kepada AdminGU.
5. Bukti Operasional — melihat/menelusuri dokumen operasional sesuai permission.
6. Hasil Opname Operasional — menyerahkan hasil hitung fisik kepada AdminGU.
7. Pengembalian Fisik — pemeriksaan kondisi barang sisa; pencatatan sistem dilakukan AdminGU.
8. Kartu Stok & Riwayat Aktivitas — read-only.
9. Laporan Pengeluaran Produksi — filter dari transaksi pengeluaran yang sama jika klasifikasi disepakati.
10. Master Data read-only untuk User Peminta/Area dan Supplier sesuai permission `area.read` dan `supplier.read` (tanpa create/update/delete default).

## 4.4 ADMINGU
1. Dashboard AdminGU — stok, nilai persediaan, barang minimum, penerimaan/pengeluaran, kebutuhan pengadaan.
2. Master Barang — kelola master barang global dan quick-add sesuai permission; akses unit bisnis otomatis untuk seluruh unit aktif yang ditugaskan. Form penerimaan dan stok awal menyediakan quick-add untuk membuat barang sekaligus mengaktifkan akses ke unit GU.
3. Master Data: CRUD User Peminta/Area (`area.*`) dan Supplier (`supplier.*`), serta kelola master barang/kategori/satuan sesuai permission.
4. Lembar Kerja Harian GU: Penerimaan Aktual, Pengeluaran Harian per divisi/area, Perhitungan Persediaan & HPP, Stok Fisik & Selisih, Ringkasan Harian.
5. Stok & Kartu Stok — daftar dan ringkasan stok hanya memuat barang dengan baris `STOKS` aktif di unit tersebut.
6. Rekap Pembelian/Penerimaan.
7. Rekap Pengeluaran seluruh divisi/area.
8. Rekap Pengeluaran Produksi — filter data yang sama setelah klasifikasi disepakati.
9. Laporan Persediaan dan HPP.
10. Laporan Kebutuhan/Pengadaan — hasil analisis stok untuk diajukan melalui sistem perusahaan.
11. Referensi PR/PO Eksternal — simpan nomor referensi tanpa workflow approval.
12. Pengembalian Barang Sisa.
13. Stok Opname & Rekonsiliasi.
14. KWH.
15. Periode & Penutupan.
16. Laporan & Ekspor.

**Kontrak CRUD AdminGU:** master dan dokumen sumber mempunyai form create/edit/detail sesuai status. Rekap, dashboard, kartu stok, dan laporan adalah read-only/derived; tidak boleh dibuatkan form input duplikat. Laporan Kebutuhan/Pengadaan adalah hasil olahan data stok, bukan dokumen PR/PO.


# 5. Proses Bisnis Utama dan Status Dokumen

## 5.1 Master barang dan master penerima
1. `BARANGS` adalah master global; kode dan nama barang unik secara global tanpa membedakan huruf besar/kecil. Tidak ada kolom `scope` yang menentukan kepemilikan unit pada master barang.
2. Hak akses barang per unit bisnis ditandai oleh baris `STOKS` aktif untuk `(unit_bisnis_id, barang_id)`. Satu barang global dapat memiliki saldo dan akses aktif di beberapa unit sekaligus; saldo, HPP, rak utama, dan minimum stok tetap terpisah per unit.
3. Super Admin, AdminGU, dan AdminStore dapat membuat master barang atau quick-add sesuai permission `barang.create`. RecordingGU hanya read-only.
4. Super Admin wajib memilih minimal satu unit bisnis aktif saat membuat, mengimpor, atau mengubah akses barang. Pengguna unit non-Super Admin otomatis diberikan akses ke seluruh unit bisnis aktif yang ditugaskan kepadanya.
5. Semua jalur pembuatan/penggunaan barang (master manual, quick-add, impor master barang, impor stok awal, stok awal manual) wajib melewati satu gate terpusat yang memvalidasi identitas global, kategori/satuan aktif, dan akses unit. Gate membuat/mengaktifkan baris `STOKS` untuk unit target tanpa membuat master barang duplikat.
6. Pencabutan akses unit dilakukan dengan menonaktifkan baris `STOKS` (`is_aktif = false`). Pencabutan ditolak bila saldo `STOKS.qty` tidak nol atau barang memiliki riwayat transaksi pada unit tersebut; tidak boleh ada penghapusan diam-diam atas saldo/riwayat.
7. Impor stok awal dan input stok awal hanya menambah/mengubah saldo dan parameter unit pada `STOKS`; data master global seperti `harga_satuan` dan `minimum_stok` tidak boleh ditimpa dari data unit. Barang baru hasil master/impor memiliki `minimum_stok` global 0; minimum operasional unit disimpan di `STOKS.minimum_stok`.
8. Daftar stok dan ringkasan stok unit hanya menampilkan barang yang memiliki baris `STOKS` aktif di unit tersebut. Sebaliknya, katalog master barang tetap global dan dapat menampilkan barang yang belum terdaftar di unit mana pun (status registrasi belum).
9. `DIVISI_PEMINTAS` menyimpan bagian/area/penerima dari workbook.
10. Nama barang, satuan, dan jenis barang pada transaksi ditampilkan dari master.

## 5.2 Proses pengadaan berada di sistem perusahaan
1. RecordingGU mengamati stok fisik dan menyampaikan barang yang mulai menipis/kebutuhan operasional kepada AdminGU.
2. AdminGU memeriksa saldo sistem, stok fisik terakhir, pemakaian, minimum stok, dan kebutuhan periode.
3. WMS menghasilkan Laporan Kebutuhan/Pengadaan berisi barang, stok tersedia, minimum stok, pemakaian periode, jumlah rekomendasi, dan alasan.
4. AdminGU menggunakan laporan tersebut untuk mengajukan PR melalui sistem perusahaan yang sudah ada.
5. Persetujuan PR, pembuatan PO, pemilihan supplier, dan status pengadaan diproses sepenuhnya pada sistem perusahaan.
6. Jika nomor PR/PO sudah tersedia, AdminGU dapat menyimpannya sebagai referensi eksternal pada WMS.
7. Rekomendasi kebutuhan dan referensi PR/PO tidak mengubah stok.

## 5.3 Penerimaan aktual Gudang Umum
1. Barang datang ke GU dari supplier atau Tamanhati Store.
2. RecordingGU memeriksa jumlah/kondisi fisik dan menyerahkan bukti penerimaan kepada AdminGU.
3. AdminGU membuat dokumen penerimaan aktual dengan sumber `supplier`, `store`, atau `lainnya`; nomor PR/PO eksternal boleh dicatat sebagai referensi.
4. Detail menyimpan Part Number/kode barang, Description1, Qty Receipt, Qty Real, UM, Cost, Total Netto, Qty Return, dan metadata sumber jika tersedia.
5. AdminGU memvalidasi dokumen dan melakukan posting.
6. Hanya posting penerimaan yang menambah stok GU satu kali dan memicu kalkulasi HPP harian.
7. Penerimaan tidak mensyaratkan adanya PO di WMS. Dokumen pengadaan ditelusuri melalui sistem perusahaan di luar WMS.

## 5.4 Pengeluaran harian Gudang Umum
1. RecordingGU menyerahkan barang secara fisik kepada divisi/area/penerima.
2. AdminGU menerima bukti pengeluaran dan memasukkan satu transaksi melalui form `Pencatatan Pengeluaran Harian`.
3. Setiap detail minimal memuat tanggal, kode barang, qty, penerima, dan keterangan.
4. Sistem menampilkan nama barang, satuan, jenis barang, HPP, dan nilai otomatis.
5. AdminGU memvalidasi saldo dan mem-posting pengeluaran.
6. Saat posting, sistem mengurangi stok GU satu kali dan menyimpan snapshot HPP harian.
7. Rekap AdminGU mencakup seluruh pengeluaran per divisi/area. RecordingGU dapat melihat filter produksi dari transaksi yang sama jika klasifikasinya disepakati.
8. RecordingGU tidak membuat transaksi kedua untuk barang yang sama.

## 5.5 Pengeluaran Tamanhati Store ke Gudang Umum
1. Jika Store mengirim barang ke GU, AdminStore mencatatnya sebagai **Pengeluaran Store** dengan `jenis_penerima='unit_bisnis'` dan unit tujuan Gudang Umum.
2. Posting pengeluaran tersebut mengurangi stok Store satu kali.
3. Dokumen pengeluaran Store mencantumkan nomor bukti pengiriman, tanggal, barang, qty, dan HPP Store saat pengeluaran.
4. RecordingGU memeriksa barang yang tiba secara fisik di GU dan menyerahkan bukti penerimaan kepada AdminGU.
5. AdminGU mencatat penerimaan aktual GU dengan referensi nomor dokumen pengeluaran Store.
6. Posting penerimaan GU menambah stok GU satu kali. HPP masuk menggunakan HPP Store snapshot pada saat pengeluaran Store.
7. WMS tidak membuat PO internal, approval SVP, atau modul transfer yang berdiri sendiri. Dari sisi Store kejadian ini adalah pengeluaran; dari sisi GU barang yang diterima tetap dicatat sebagai penerimaan.
8. Selisih qty kirim dan qty terima dicatat dan ditelusuri melalui dokumen sumber.

## 5.6 Pengembalian barang sisa dari divisi/area
1. RecordingGU menerima dan memeriksa fisik barang sisa serta memisahkan barang layak, rusak, atau karantina.
2. RecordingGU menyerahkan jumlah/kondisi dan bukti kepada AdminGU.
3. AdminGU memasukkan pengembalian dengan referensi pengeluaran asal.
4. Valuasi barang layak kembali direkomendasikan memakai HPP pengeluaran asal; barang rusak/karantina tidak tersedia untuk issue normal.
5. Posting pengembalian stok hanya diaktifkan setelah kebijakan valuasi disahkan.

## 5.7 Stok opname dan selisih (khusus Gudang Umum)
1. Stok opname hanya berlaku untuk Gudang Umum; AdminStore tidak memiliki menu, dokumen, maupun alur opname Store.
2. RecordingGU melakukan penghitungan fisik dan menyerahkan hasil kepada AdminGU.
3. AdminGU memasukkan qty fisik; sistem menyimpan snapshot qty sistem dan menghitung selisih.
4. Selisih ditinjau dan diberi alasan. Penyesuaian hanya dapat diposting oleh role dengan permission khusus.
5. Tanpa approver/permission penyesuaian yang ditetapkan, hasil opname tetap menjadi catatan dan tidak mengubah saldo.

## 5.8 Pembelian dan persediaan Tamanhati Store
1. PR/PO pembelian Store diproses pada sistem perusahaan.
2. AdminStore mencatat penerimaan supplier yang benar-benar datang dan mem-posting stok Store.
3. AdminStore mencatat pengeluaran ke karyawan atau unit lain. Pengeluaran Store ke GU tetap dicatat sebagai pengeluaran Store dengan unit tujuan GU.
4. HPP Store yang digunakan sebagai nilai referensi penerimaan GU adalah snapshot pada saat pengeluaran Store.

## 5.9 Periode dan penutupan
- Periode stok dibuat per unit bisnis dan rentang tanggal.
- AdminGU meninjau kelengkapan penerimaan, pengeluaran, saldo harian, stok fisik, dan laporan sebelum menutup periode GU.
- Periode ditutup tidak dapat menerima posting atau edit tanggal mundur.
- Pembukaan kembali memerlukan permission khusus, alasan, dan audit log.

## 5.10 KWH
AdminGU memasukkan data pada modul KWH terpisah dari stok barang. Tarif dan formula selisih/nominal harus dipetakan ke workbook sebelum kalkulasi otomatis diaktifkan.

## 5.11 Diagram alur lintas-role

### A. Kebutuhan barang sampai pengajuan PR eksternal
```mermaid
flowchart TD
 A[RecordingGU mengamati stok/kebutuhan] --> B[Informasikan kebutuhan ke AdminGU]
 B --> C[AdminGU validasi stok dan pemakaian]
 C --> D[WMS menghasilkan Laporan Kebutuhan/Pengadaan]
 D --> E[AdminGU mengajukan PR di sistem perusahaan]
 E --> F[Approval dan PO diproses di sistem perusahaan]
 F --> G[Barang datang dari supplier atau Store]
 G --> H[RecordingGU memeriksa fisik]
 H --> I[AdminGU mencatat penerimaan aktual di WMS]
 I --> J[Posting menambah stok GU]
```

### B. Pengeluaran Gudang Umum
```mermaid
flowchart TD
 A[RecordingGU menyerahkan barang] --> B[Bukti diserahkan ke AdminGU]
 B --> C[AdminGU input transaksi]
 C --> D[Validasi barang, penerima, qty, dan saldo]
 D --> E[AdminGU posting]
 E --> F[Satu mutasi stok keluar]
 F --> G[Rekap per divisi/area diperbarui]
```

### C. Barang Store dikirim ke GU
```mermaid
flowchart TD
 A[AdminStore siapkan barang] --> B[AdminStore catat Pengeluaran Store]
 B --> C[Posting mengurangi stok Store]
 C --> D[RecordingGU periksa barang yang tiba]
 D --> E[AdminGU catat Penerimaan GU dengan referensi bukti Store]
 E --> F[Posting menambah stok GU]
```

**Kontrak efek stok:** PR/PO eksternal dan Laporan Kebutuhan tidak mengubah stok. Pengeluaran Store mengurangi stok Store. Penerimaan GU menambah stok GU. Pengeluaran GU mengurangi stok GU. Hasil opname GU mengubah stok hanya setelah penyesuaian berizin.


# 6. Logika Stok dan HPP AdminGU

## 6.1 Metode yang digunakan: kalkulasi harian sesuai workbook GU

Website harus mereplikasi logika worksheet harian Excel GU. **Perhitungan dilakukan per barang per tanggal (daily bucket), bukan moving average yang berubah setiap transaksi dalam hari yang sama.** Urutannya adalah: saldo awal hari + seluruh penerimaan hari itu → hitung HPP harian → nilai seluruh pengeluaran hari itu dengan HPP yang sama → saldo akhir hari.

| Kolom Excel | Formula | Makna |
|---|---|---|
| R | `P * Q` | Nilai stok awal |
| S | `SUMIFS(Qty Real, Part Number, Kode Barang)` | Total Qty Real masuk pada tanggal tersebut untuk kode barang |
| T | `IFERROR(VLOOKUP(Kode Barang, tabel penerimaan, kolom Cost, FALSE), 0)` | Cost dari baris pertama yang cocok pada urutan sumber |
| U | `S * T` | Nilai pembelian menurut formula Excel saat ini |
| V | `P + S` | Qty tersedia |
| W | `R + U` | Nilai tersedia |
| X | `IFERROR(W / V, 0)` | HPP rata-rata harian |
| Y | `SUMIFS(Qty Pengeluaran, Kode Barang)` | Total Qty keluar pada tanggal tersebut |
| Z | `X` | HPP pengeluaran hari tersebut |
| AA | `Z * Y` | Nilai pengeluaran |
| AB | `V - Y` | Qty akhir |
| AC | `X` | HPP akhir |
| AD | `AC * AB` | Nilai stok akhir |
| AG | `AF - AB` | Selisih fisik terhadap stok sistem |

Keterangan kolom:
- P/Q/R = qty awal/HPP awal/nilai awal.
- AP/AM/AR pada workbook adalah Qty Real/Part Number/Cost di area penerimaan.
- D/B adalah qty pengeluaran/kode barang pada area pengeluaran.
- AF adalah qty fisik.
- Nilai `AB`, `AC`, `AD` pada tanggal D menjadi nilai awal `P`, `Q`, `R` pada tanggal D+1.

## 6.2 Aturan VLOOKUP yang harus direplikasi

Workbook menjumlahkan semua `Qty Real` yang cocok dengan kode barang menggunakan `SUMIFS`, tetapi mengambil **satu** `Cost` dari baris pertama yang cocok dengan `VLOOKUP`, kemudian menghitung `U = S × T`. Ini dapat menghasilkan nilai yang berbeda dari `SUM(Qty Real × Cost)` apabila terdapat beberapa harga untuk barang yang sama pada tanggal yang sama.

Untuk konsistensi dan rekonsiliasi:
1. Website v0.7 mempertahankan hasil formula Excel tersebut; developer tidak boleh menggantinya dengan penjumlahan nilai per baris penerimaan tanpa persetujuan perubahan bisnis.
2. Urutan baris sumber harus deterministik. Pada impor Excel, sistem menyimpan nama sheet dan nomor/urutan baris sumber. Pada input web baru, sistem memakai urutan detail yang disimpan saat dibuat. Baris pertama yang cocok dalam urutan tersebut menjadi sumber Cost.
3. Sistem tetap menyimpan `Cost` pada setiap detail penerimaan sehingga sumber harga dapat diaudit.
4. Jika ditemukan lebih dari satu Cost untuk kode yang sama pada hari yang sama, UI menampilkan peringatan `Harga penerimaan berbeda dalam satu hari; HPP mengikuti Cost baris pertama sesuai rumus Excel`. Jangan diam-diam membetulkan hasilnya.
5. Total Netto disimpan sebagaimana sumber dan diperiksa terhadap Qty/Cost, tetapi tidak menggantikan formula `S × T` selama kesetiaan workbook menjadi aturan.

## 6.3 Urutan proses per hari

Untuk setiap kode barang dan tanggal:
1. Ambil stok awal dari saldo awal periode untuk hari pertama, atau dari stok akhir tanggal sebelumnya.
2. Jumlahkan `Qty Real` dari seluruh detail penerimaan pada tanggal tersebut.
3. Ambil Cost dari detail penerimaan pertama yang cocok sesuai urutan sumber.
4. Hitung nilai pembelian, qty tersedia, nilai tersedia, dan HPP harian.
5. Jumlahkan semua qty pengeluaran pada tanggal yang sama.
6. Nilai seluruh pengeluaran pada HPP harian yang sama.
7. Hitung qty, HPP, dan nilai stok akhir.
8. Bandingkan qty fisik dengan qty akhir bila hasil opname sudah dicatat.

Semua baris pengeluaran pada tanggal yang sama menggunakan HPP harian yang sama, terlepas dari jam input atau urutan penyerahan barang. Jangan menggunakan metode chronological moving average per transaksi untuk GU pada versi ini.

## 6.4 Carry-forward dan koreksi tanggal lampau

- Hari pertama periode: saldo awal diinput/divalidasi AdminGU melalui proses saldo awal.
- Hari selanjutnya: saldo awal otomatis berasal dari saldo akhir hari sebelumnya.
- Penerimaan/pengeluaran tanggal lampau yang diedit sebelum periode ditutup memicu kalkulasi ulang tanggal tersebut dan semua tanggal berikutnya.
- Periode yang telah ditutup tidak dapat dikoreksi langsung. Harus dibuka kembali dengan alasan dan permission khusus.
- HPP yang telah dipakai pada detail pengeluaran disimpan sebagai snapshot hasil kalkulasi tanggal tersebut; saat recalculation, sistem membuat versi kalkulasi baru dan memperbarui nilai turunan yang terdampak dengan audit trail.

## 6.5 Validasi dan batas integritas

- `Qty Akhir = Qty Awal + Qty Real - Qty Keluar`.
- Stok negatif dilarang tanpa pengecualian. Karena worksheet GU menghitung secara harian (bukan intrahari), validasi kuantitas GU dilakukan pada agregat tanggal: `qty_awal + seluruh qty_real posted pada tanggal tersebut - seluruh qty_keluar yang akan diposting` tidak boleh kurang dari nol. Pengeluaran baru dapat diposting setelah penerimaan pada tanggal itu dicatat bila penerimaan tersebut diperlukan untuk mencukupi saldo harian. Saldo dikunci saat posting untuk mencegah dua pengeluaran bersamaan melampaui saldo.
- Jika qty tersedia nol, HPP mengikuti `IFERROR(...,0)` dan sistem tidak membagi dengan nol.
- `Qty Return` disimpan dari sumber, tetapi tidak dikurangkan lagi dari `Qty Real` pada formula workbook saat ini.
- Pengeluaran hari D hanya dapat diposting jika agregat qty keluar tidak membuat saldo akhir harian negatif. Pengeluaran yang diinput lebih awal dalam hari yang sama tetap divalidasi terhadap agregat harian, bukan saldo intraday yang belum difinalisasi.
- Seluruh nominal menggunakan DECIMAL; bukan FLOAT.
- Rekap pembelian/pengeluaran adalah hasil agregasi transaksi posted, bukan data yang diinput ulang.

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

    UNIT_BISNIS ||--o{ REKOMENDASI_PENGADAANS : memiliki
    REKOMENDASI_PENGADAANS ||--|{ DETAIL_REKOMENDASI_PENGADAANS : berisi
    REKOMENDASI_PENGADAANS o|--o{ PENERIMAANS : referensi_kebutuhan
    BARANGS ||--o{ DETAIL_REKOMENDASI_PENGADAANS : direkomendasikan
    UNIT_BISNIS ||--o{ PENERIMAANS : menerima
    SUPPLIERS o|--o{ PENERIMAANS : pemasok_aktual
    PENGELUARANS o|--o{ PENERIMAANS : sumber_pengeluaran_store\n    PENERIMAANS ||--|{ DETAIL_PENERIMAANS : memiliki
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


    PERIODE_STOK ||--o{ SALDO_STOK_PERIODE : merangkum
    BARANGS ||--o{ SALDO_STOK_PERIODE : saldo
    UNIT_BISNIS ||--o{ SALDO_STOK_PERIODE : memiliki
    UNIT_BISNIS ||--o{ HPP_HISTORIES : valuasi
    BARANGS ||--o{ HPP_HISTORIES : dihitung
    DETAIL_PENERIMAANS o|--o{ HPP_HISTORIES : sumber_cost_vlookup
    UNIT_BISNIS ||--o{ PERIODE_STOK : memiliki

    UNIT_BISNIS ||--o{ KWH_RECORDS : mencatat
```


## 7.1 Keputusan desain master barang dan stok

Rancangan inti **tidak menggunakan tabel `BARANG_UNIT_BISNIS`**. Satu master barang global dipakai lintas unit bisnis; relasi operasional unit dengan barang dilakukan langsung melalui `STOKS`.

- `BARANGS`: identitas barang global (kode, nama, kategori, satuan, deskripsi, status aktif, minimum stok global default). Tidak menggunakan kolom `scope`; kolom `scope` lama hanya dipertahankan sementara untuk kompatibilitas deployment dan akan dihapus melalui migrasi terpisah setelah verifikasi data.
- `STOKS`: saldo per kombinasi unik `(unit_bisnis_id, barang_id)`; menyimpan qty, nilai persediaan, HPP terakhir, batas minimum/maksimum unit, lokasi/rak utama, serta penanda akses `is_aktif`. Baris `STOKS` dengan `is_aktif = true` adalah definisi akses barang pada unit tersebut.
- `MUTASI_STOKS`: ledger seluruh pergerakan stok.
- `SALDO_STOK_PERIODE`: snapshot saldo per periode.

Dengan desain ini, barang yang sama cukup dibuat sekali. Contoh: barang `BRG001` dapat memiliki satu baris `STOKS` pada Tamanhati Store dan baris `STOKS` lain pada Gudang Umum Sukahati. HPP dan kuantitasnya tidak digabung. Akses unit dicabut dengan menonaktifkan baris `STOKS`, bukan menghapusnya, dan hanya boleh dilakukan bila saldo nol serta tidak ada riwayat transaksi pada unit tersebut.

Uniqueness kode dan nama barang berlaku global dan case-insensitive. Semua jalur create/import/quick-add/stok awal menggunakan gate terpusat yang sama sehingga tidak ada master barang duplikat lintas unit.

Tabel `BARANG_UNIT_BISNIS` tidak dibutuhkan pada versi PRD ini dan tidak boleh ditambahkan tanpa requirement bisnis baru yang disetujui. Tidak ada perubahan skema baru yang menambah tabel untuk akses unit; `STOKS` yang sudah ada berfungsi sebagai penanda akses.

## 7.2 Keputusan desain divisi dan penerima

Tabel `DIVISI_PEMINTAS` dipertahankan namanya agar selaras dengan ERD awal, tetapi cakupannya menjadi master **Divisi & Penerima** dengan PK `id_divisi_peminta`. Tidak ada kolom kode, jenis entitas, flag dapat mengajukan/menerima, maupun nama penanggung jawab; seluruh data aktif dapat dipakai sebagai peminta pada permintaan barang maupun penerima pada detail pengeluaran. Nama unik per unit bisnis secara case-insensitive. Data dari sheet `DATA USER` tidak otomatis dianggap sebagai akun login.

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
| id_kategori | BIGINT PK | ID kategori (primary key); tidak ada kolom kode kategori |
| nama | VARCHAR(100) UNIQUE (case-insensitive) | Nama kategori; unik global tanpa membedakan huruf besar/kecil melalui indeks `LOWER(TRIM(nama))` |
| deskripsi | TEXT NULL | Keterangan |
| is_aktif | BOOLEAN DEFAULT TRUE | Aktif |
| created_at, updated_at | TIMESTAMP | Audit waktu |
| deleted_at | TIMESTAMP NULL | Soft delete |

> Kategori tidak memakai `kode`. Nama kategori wajib diisi, dinormalisasi spasi, dan unik case-insensitive; label UI "Nama Kategori" memetakan langsung ke kolom `nama`.

### `SATUANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id_satuan | BIGINT PK | ID satuan (primary key); tidak ada kolom kode satuan |
| nama | VARCHAR(30) UNIQUE (case-insensitive) | Nama satuan baku; selalu berisi nama panjang kanonik (mis. `Buah`, `Liter`); unik melalui indeks `LOWER(TRIM(nama))` |
| nama_panjang | VARCHAR(50) UNIQUE (case-insensitive) | Nama panjang baku; disamakan dengan `nama`; unik melalui indeks `LOWER(TRIM(nama_panjang))` |
| is_aktif | BOOLEAN DEFAULT TRUE | Aktif |
| created_at, updated_at | TIMESTAMP | Audit waktu |
| deleted_at | TIMESTAMP NULL | Soft delete |

> Singkatan/alias satuan dinormalisasi ke nama panjang baku sebelum disimpan, baik pada master, quick-add, maupun impor: `bh` → `Buah`, `ltr` → `Liter`, `kg` → `Kilogram`, `pcs` → `Pieces`, dan sejenisnya. Singkatan tidak disimpan sebagai nama satuan.

### `BARANGS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID internal |
| kode_barang | VARCHAR(50) UNIQUE | KODE BARANG Excel; unik global case-insensitive |
| nama_barang | VARCHAR(200) UNIQUE (logical, case-insensitive) | NAMA BARANG Excel; unik global case-insensitive |
| kategori_id | BIGINT FK | `KATEGORI_BARANGS.id_kategori` aktif |
| satuan_id | BIGINT FK | `SATUANS.id_satuan` aktif |
| minimum_stok | INTEGER DEFAULT 0 | Nilai minimum global/default; bukan batas operasional per unit |
| harga_satuan | DECIMAL(20,4) DEFAULT 0 | Harga referensi global; tidak ditimpa oleh impor data unit |
| deskripsi | TEXT NULL | Deskripsi tambahan |
| foto_path | VARCHAR(255) NULL | Foto barang bila ada |
| status | ENUM('aktif','nonaktif') | Status master |
| created_at, updated_at | TIMESTAMP | Audit waktu |

> `BARANGS` tidak memiliki kolom `scope`. Kolom `scope` lama yang masih ada di database merupakan sisa kompatibilitas dan tidak boleh dipakai oleh logika aplikasi; kolom tersebut dihapus melalui migrasi terpisah setelah verifikasi pascadeploy. Uniqueness kode dan nama dicek case-insensitive secara global, termasuk oleh quick-add dan impor.

### `SUPPLIERS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id_supplier | BIGINT PK | ID supplier |
| nama | VARCHAR(180) | Nama supplier |
| telepon | VARCHAR(40) NULL | Telepon |
| email | VARCHAR(150) NULL | Email |
| alamat | TEXT NULL | Alamat |
| is_aktif | BOOLEAN DEFAULT TRUE | Status aktif |
| created_at, updated_at, deleted_at | TIMESTAMP | Audit waktu dan soft delete |

> `SUPPLIERS` adalah master global (tanpa `unit_bisnis_id`) dan tidak memakai kolom kode supplier; identitas memakai `id_supplier`. Panjang kolom diselaraskan dengan validasi form: `nama` 180, `telepon` 40, `email` 150, `alamat` TEXT.

### `DIVISI_PEMINTAS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id_divisi_peminta | BIGINT PK | ID bagian/peminta |
| unit_bisnis_id | BIGINT FK | Unit pemilik (wajib) |
| nama | VARCHAR(150) | USER pada Excel, mis. Area Jeroan |
| keterangan | TEXT NULL | Keterangan tambahan |
| is_aktif | BOOLEAN DEFAULT TRUE | Status aktif |
| created_at, updated_at | TIMESTAMP | Audit waktu |

> Unik `(unit_bisnis_id, nama)` secara case-insensitive. Tidak ada kolom kode divisi, `jenis_entitas`, `dapat_mengajukan`, `dapat_menerima`, maupun `nama_penanggung_jawab`. Jika daftar DATA USER Excel hanya berupa nama bagian, impor ke `DIVISI_PEMINTAS`. Jika nantinya perlu menyimpan karyawan individual, dapat ditambah tabel `KARYAWANS` atau menggunakan entitas penerima terpisah; jangan menjadikan setiap nama bagian sebagai akun `USERS`.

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
| id | BIGINT PK | ID baris stok/akses unit |
| unit_bisnis_id | BIGINT FK | Unit pemilik stok/akses |
| barang_id | BIGINT FK | Barang global |
| lokasi_id | BIGINT FK NULL | Rak/lokasi penyimpanan utama pada unit; bukan bagian kunci unik |
| qty | DECIMAL(18,4) DEFAULT 0 | Saldo kuantitas saat ini pada unit |
| nilai_persediaan | DECIMAL(20,4) DEFAULT 0 | Nilai persediaan unit |
| hpp_terakhir | DECIMAL(20,6) DEFAULT 0 | HPP berjalan/terakhir unit |
| minimum_stok | DECIMAL(18,4) NULL | Batas minimum operasional unit (tidak menimpa minimum global) |
| maksimum_stok | DECIMAL(18,4) NULL | Batas maksimum opsional unit |
| is_aktif | BOOLEAN DEFAULT TRUE | Penanda akses barang pada unit: true = terdaftar/aktif; false = akses dicabut |
| created_at, updated_at | TIMESTAMP | Audit waktu dan pembaruan saldo |
| UNIQUE(unit_bisnis_id, barang_id) | UNIQUE | Satu baris stok/akses per unit-barang; rak utama disimpan pada `lokasi_id` |

> Baris `STOKS` aktif adalah satu-satunya penanda bahwa suatu barang boleh dipakai/dilihat pada daftar stok dan ringkasan unit bisnis tersebut. Pencabutan akses mengubah `is_aktif` menjadi `false` hanya bila `qty = 0` dan tidak ada riwayat transaksi barang pada unit itu; baris tidak dihapus agar riwayat tetap utuh. Penambahan akses kembali mengaktifkan baris yang sama. Kombinasi unik tidak menyertakan `lokasi_id` karena `lokasi_id` adalah rak utama, bukan pemisah saldo.

### `MUTASI_STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID ledger |
| unit_bisnis_id | BIGINT FK | Unit yang stoknya bergerak |
| barang_id | BIGINT FK | Barang |
| lokasi_penyimpanan_id | BIGINT FK NULL | Lokasi |
| tanggal_transaksi | DATETIME | Waktu efektif |
| jenis_mutasi | ENUM('saldo_awal','penerimaan','pengeluaran','pengembalian','retur_pembelian','penyesuaian_opname') | Jenis |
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
Satu record menyimpan hasil kalkulasi **per unit bisnis, barang, lokasi, dan tanggal**. Tabel ini bukan histori HPP per mutasi individual.

| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID histori kalkulasi |
| unit_bisnis_id | BIGINT FK | Unit |
| barang_id | BIGINT FK | Barang |
| lokasi_penyimpanan_id | BIGINT FK NULL | Lokasi stok |
| tanggal_efektif | DATE | Tanggal kalkulasi harian |
| qty_awal | DECIMAL(18,4) | Qty awal hari |
| hpp_awal | DECIMAL(20,6) | HPP awal hari |
| nilai_awal | DECIMAL(20,4) | Nilai awal hari |
| qty_masuk | DECIMAL(18,4) | Total Qty Real pada hari itu |
| cost_vlookup | DECIMAL(20,6) NULL | Cost dari detail penerimaan pertama yang cocok |
| cost_source_detail_id | BIGINT FK NULL | Detail penerimaan sumber Cost VLOOKUP |
| nilai_masuk_excel | DECIMAL(20,4) | Qty masuk × Cost VLOOKUP sesuai formula workbook |
| qty_tersedia | DECIMAL(18,4) | Qty awal + qty masuk |
| nilai_tersedia | DECIMAL(20,4) | Nilai awal + nilai masuk Excel |
| hpp_harian | DECIMAL(20,6) | HPP harian yang digunakan seluruh pengeluaran tanggal itu |
| qty_keluar | DECIMAL(18,4) | Total qty keluar tanggal itu |
| nilai_keluar | DECIMAL(20,4) | Qty keluar × HPP harian |
| qty_akhir | DECIMAL(18,4) | Qty akhir hari |
| hpp_akhir | DECIMAL(20,6) | HPP akhir hari (sama dengan HPP harian menurut worksheet) |
| nilai_akhir | DECIMAL(20,4) | Nilai akhir hari |
| recalculation_version | INT DEFAULT 1 | Versi kalkulasi ulang untuk tanggal/item |
| calculated_at | DATETIME | Waktu kalkulasi |
| calculated_by | BIGINT FK NULL | User pemicu kalkulasi bila manual |
| UNIQUE(unit_bisnis_id, barang_id, lokasi_penyimpanan_id, tanggal_efektif, recalculation_version) | UNIQUE LOGICAL KEY | Identitas satu versi kalkulasi per barang/lokasi/tanggal; strategi NULL lokasi harus ditangani konsisten di MySQL |

## 8.4 Rekomendasi kebutuhan pengadaan

WMS tidak memiliki tabel PR/PO internal. Data berikut adalah daftar kebutuhan yang dihitung/dikompilasi AdminGU untuk menghasilkan laporan yang diajukan melalui sistem perusahaan. Data ini bukan order dan tidak mengubah stok.

### `REKOMENDASI_PENGADAANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_rekomendasi | VARCHAR(60) UNIQUE | ID laporan internal WMS |
| unit_bisnis_id | BIGINT FK | Unit yang membutuhkan; GU |
| tanggal_laporan | DATE | Tanggal laporan |
| periode_awal | DATE NULL | Awal periode analisis |
| periode_akhir | DATE NULL | Akhir periode analisis |
| status | ENUM('draft','final') | Status laporan internal, bukan status approval |
| catatan | TEXT NULL | Catatan AdminGU |
| nomor_pr_eksternal | VARCHAR(80) NULL | Referensi PR dari sistem perusahaan |
| nomor_po_eksternal | VARCHAR(80) NULL | Referensi PO dari sistem perusahaan |
| dibuat_oleh | BIGINT FK | AdminGU |
| finalized_at | DATETIME NULL | Waktu laporan difinalisasi |
| created_at, updated_at | TIMESTAMP | Audit |

### `DETAIL_REKOMENDASI_PENGADAANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID detail |
| rekomendasi_id | BIGINT FK | Header laporan |
| barang_id | BIGINT FK | Barang |
| qty_stok_saat_laporan | DECIMAL(18,4) | Stok tersedia saat laporan dibuat |
| minimum_stok | DECIMAL(18,4) NULL | Batas minimum |
| qty_pemakaian_periode | DECIMAL(18,4) NULL | Pemakaian historis dalam periode analisis |
| qty_rekomendasi | DECIMAL(18,4) | Jumlah rekomendasi yang ditetapkan AdminGU; bukan qty order |
| alasan | TEXT NULL | Alasan kebutuhan |
| catatan | TEXT NULL | Catatan |

Laporan dapat diekspor ke PDF/Excel. Finalisasi hanya mengunci isi laporan dan mencatat audit; tidak mengurangi stok, tidak mengirim PR otomatis, dan tidak menyatakan PR/PO telah disetujui. Nomor PR/PO eksternal hanyalah referensi.


## 8.5 Penerimaan

### `PENERIMAANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID penerimaan |
| nomor_penerimaan | VARCHAR(60) | Receive Number Excel / nomor penerimaan internal |
| unit_bisnis_id | BIGINT FK | Unit penerima |
| rekomendasi_id | BIGINT FK NULL | Laporan kebutuhan WMS terkait, bila ada |
| pengeluaran_store_id | BIGINT FK NULL | Referensi dokumen pengeluaran Store jika barang berasal dari Store |
| sumber_penerimaan | ENUM('supplier','store','lainnya') | Sumber barang masuk |
| nomor_pr_eksternal | VARCHAR(80) NULL | Referensi PR perusahaan, bukan status WMS |
| nomor_po_eksternal | VARCHAR(80) NULL | Referensi PO perusahaan, bukan status WMS |
| supplier_id | BIGINT FK NULL | Supplier aktual untuk sumber supplier |
| tanggal_penerimaan | DATE | Tanggal aktual barang diterima; menjadi dasar pengelompokan HPP harian GU |
| status | ENUM('draft','posted','reversed') | Draft tidak mengubah stok; posted membuat mutasi masuk |
| catatan | TEXT NULL | Catatan penerimaan/selisih |
| pelaksana_fisik_id | BIGINT FK NULL | Petugas fisik penerima (RecordingGU untuk GU atau AdminStore untuk Store bila diketahui) |
| dicatat_oleh | BIGINT FK | Pencatat sistem; AdminGU untuk GU, AdminStore untuk Store |
| posted_by | BIGINT FK NULL | User yang melakukan posting |
| posted_at | DATETIME NULL | Waktu posting |
| file_bukti_path | VARCHAR(255) NULL | Lampiran dokumen sumber bila ada |
| UNIQUE(unit_bisnis_id, nomor_penerimaan) | UNIQUE | Nomor penerimaan unik dalam unit bisnis |
| created_at, updated_at | TIMESTAMP | Audit waktu record |

### `DETAIL_PENERIMAANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID detail |
| penerimaan_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang / Part Number |
| deskripsi_barang | VARCHAR(255) NULL | Description1 |
| qty_receipt | DECIMAL(18,4) NULL | Qty Receipt pada dokumen |
| qty_real | DECIMAL(18,4) | Qty Real aktual |
| qty_return | DECIMAL(18,4) DEFAULT 0 | Qty Return sesuai kolom sumber Excel; disimpan untuk audit, tidak dikurangkan lagi dari Qty Real pada rumus stok |
| satuan_id | BIGINT FK | UM |
| cost | DECIMAL(20,6) | Cost/harga aktual per unit |
| total_netto | DECIMAL(20,4) | Total Netto dari sumber Excel; simpan nilai sumber dan validasi terhadap qty/cost |
| user_create_text | VARCHAR(150) NULL | User Create dari sumber impor |
| date_create_source | DATETIME NULL | Date Create dari sumber impor |
| catatan | TEXT NULL | Catatan selisih |
| urutan_sumber | INT NULL | Urutan baris Excel/input untuk mereplikasi VLOOKUP baris pertama secara deterministik |
| source_sheet | VARCHAR(40) NULL | Nama worksheet asal saat impor, jika ada |
| source_row_number | INT NULL | Nomor baris worksheet asal saat impor, jika ada |

## 8.6 Pengeluaran

### `PENGELUARANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_pengeluaran | VARCHAR(60) UNIQUE | Nomor dokumen internal |
| unit_bisnis_id | BIGINT FK | Unit pengeluar |
| jenis_penerima | ENUM('divisi','karyawan','unit_bisnis') | Jenis penerima |
| unit_tujuan_id | BIGINT FK NULL | Unit tujuan jika pengeluaran antarunit, misalnya GU |
| hpp_unit_snapshot | DECIMAL(20,6) NULL | HPP Store saat pengeluaran diposting |
| tanggal_pengeluaran | DATE | Tanggal efektif barang keluar; menjadi dasar pengelompokan HPP harian GU |
| sumber_pencatatan | ENUM('bukti_kertas','dokumen_internal','impor_excel') | Sumber bukti yang dicatat AdminGU |
| nomor_bukti_asal | VARCHAR(80) NULL | Nomor bukti asal; wajib bila dokumen memiliki nomor |
| tanggal_bukti_asal | DATE NULL | Tanggal pada bukti sumber |
| pelaksana_fisik_id | BIGINT FK NULL | Petugas yang benar-benar menyerahkan barang secara fisik |
| file_bukti_path | VARCHAR(255) NULL | Lokasi lampiran bukti |
| status | ENUM('draft','posted','reversed') | Status transaksi |
| dicatat_oleh | BIGINT FK | AdminGU untuk GU; AdminStore untuk Store |
| posted_by | BIGINT FK NULL | User yang mem-posting |
| posted_at | DATETIME NULL | Waktu posting |

### `DETAIL_PENGELUARANS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| pengeluaran_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Kode barang |
| qty | DECIMAL(18,4) | Qty pengeluaran |
| hpp_unit_snapshot | DECIMAL(20,6) NULL | Snapshot HPP Store untuk pengeluaran antarunit |
| satuan_id | BIGINT FK | Satuan |
| divisi_peminta_id | BIGINT FK NULL | Bagian/area/penerima pada baris pengeluaran ini |
| keterangan_detail | TEXT NULL | Keterangan pengeluaran seperti kolom KETERANGAN Excel |
| kategori_penggunaan | ENUM('produksi','teknisi','operasional','lainnya','belum_diklasifikasikan') DEFAULT 'belum_diklasifikasikan' | Field aplikasi tambahan; berbeda dari jenis_barang dan harus berdasarkan bukti |
| hpp_unit_saat_transaksi | DECIMAL(20,6) NULL | Snapshot HPP harian saat barang keluar |
| nilai_pengeluaran | DECIMAL(20,4) NULL | Qty × HPP |

> Data nama barang, jenis barang, dan satuan ditampilkan dari master. HPP disimpan sebagai snapshot dari kalkulasi harian. `divisi_peminta_id` berada pada detail agar satu dokumen dapat memuat beberapa penerima. `kategori_penggunaan` adalah field baru aplikasi untuk mendukung laporan produksi/teknisi; field ini tidak boleh disamakan dengan jenis barang dari master. `dicatat_oleh` adalah user input, sedangkan `pelaksana_fisik_id` adalah petugas lapangan. Nama tabel `DIVISI_PEMINTAS` dipertahankan demi kompatibilitas ERD awal, tetapi secara fungsi menjadi master divisi/bagian/area/penerima.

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
| diperiksa_oleh | BIGINT FK NULL | Petugas pemeriksa fisik (RecordingGU) |
| dicatat_oleh | BIGINT FK | Pencatat sistem (AdminGU) |
| status | ENUM('draft','diperiksa','posted','reversed') | Draft tidak mengubah stok; posting menunggu kebijakan retur disahkan |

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

## 8.8 Stok opname (Gudang Umum)

Berlaku khusus untuk Gudang Umum; tidak ada tabel atau alur opname untuk Store.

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
| dihitung_oleh | BIGINT FK NULL | Petugas yang melakukan hitung fisik (umumnya RecordingGU) |
| dicatat_oleh | BIGINT FK | User yang memasukkan hasil hitung ke aplikasi (AdminGU untuk GU) |
| diperiksa_oleh | BIGINT FK NULL | Pemeriksa administrasi/penyetuju sesuai permission |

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

## 8.9 Pengeluaran Store ke unit lain

Pengiriman barang dari Store ke GU tidak menggunakan tabel transfer khusus. Transaksi dicatat sebagai `PENGELUARANS` milik Tamanhati Store dengan penerima berupa unit bisnis tujuan. Penerimaan di GU dicatat terpisah pada `PENERIMAANS` dengan referensi dokumen pengeluaran Store.

Untuk mendukung relasi tersebut, `PENGELUARANS` memiliki `jenis_penerima`, `unit_tujuan_id`, dan `hpp_unit_snapshot`. Jika penerima adalah unit lain, `jenis_penerima='unit_bisnis'`, `unit_tujuan_id` wajib diisi, dan detail menyimpan barang, qty, satuan, HPP snapshot, serta nilai pengeluaran.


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
- tanggal, kode_barang, nama_barang, satuan, qty_keluar, penerima/bagian, jenis_barang (kategori dari master), sumber_pencatatan, nomor_bukti_asal, keterangan, hpp_saat_transaksi, total_nilai.
- Filter AdminGU: seluruh tanggal, barang/jenis barang, dan seluruh USER/divisi/area. RecordingGU melihat data operasional sesuai permission.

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

## 8.11 Spesifikasi form website AdminGU berdasarkan worksheet Excel

### A. Master Barang
| Field website | Sumber Excel | Perilaku |
|---|---|---|
| Jenis Barang | `JENIS BARANG` | Pilih dari kategori barang |
| Kode Barang | `KODE BARANG` | Unik secara global |
| Nama Barang | `NAMA BARANG` | Nama master |
| Satuan | `Suka` | Pilih dari master satuan |
| Jenis Barang tampilan | `JENIS BARANG2` | Turunan/lookup; tidak disimpan sebagai kategori kedua |

### B. Data USER / Bagian
| Field website | Sumber Excel | Perilaku |
|---|---|---|
| Nomor urut | `NO.` | Nomor tampilan otomatis |
| Nama USER | `USER` | Master bagian/area/penerima, bukan akun login |
| Jenis entitas | Tambahan aplikasi | Klasifikasi divisi/bagian/area/karyawan bila benar-benar diperlukan; bukan kewajiban impor awal |

### C. Pencatatan Pengeluaran Harian
| Field website | Sumber Excel | Perilaku |
|---|---|---|
| Tanggal transaksi | Tanggal worksheet | AdminGU memilih tanggal aktual |
| Kode Barang | `KODE BARANG` | Pilih dari master |
| Nama Barang, satuan, jenis barang | Lookup | Otomatis dari master |
| Qty | `QTY` | Input AdminGU |
| USER/divisi/area | `USER` | Pilih dari master penerima |
| Keterangan | `KETERANGAN` | Input sesuai bukti |
| Kategori penggunaan | Tambahan aplikasi | Pilihan produksi/teknisi/operasional/lainnya/belum diklasifikasikan; jangan disamakan dengan jenis barang |
| Harga/HPP | `HARGA` | Otomatis dari HPP harian |
| Jumlah | `JUMLAH` | Otomatis Qty × HPP |
| Nomor bukti/sumber | Tambahan aplikasi | Referensi dokumen fisik untuk audit/anti-duplikasi |
| Pelaksana fisik | Tambahan aplikasi | RecordingGU/petugas yang melakukan serah-terima, bila diketahui; bukan pencatat sistem |

### D. Pencatatan Penerimaan/Pembelian Harian
| Field website | Sumber Excel | Perilaku |
|---|---|---|
| Date | `Date` | Tanggal aktual penerimaan |
| Supplier / sumber pengeluaran Store | `Supplier` / dokumen pengeluaran Store | Pilih supplier atau dokumen pengeluaran Store |
| PO Number | `PO Number` | Referensi PO yang disetujui |
| Receive Number | `Receive Number` | Nomor penerimaan |
| Part Number | `Part Number` | Dipetakan ke kode barang master |
| Description1 | `Description1` | Deskripsi sumber |
| Qty Receipt | `Qty Receipt` | Qty pada dokumen sumber |
| Qty Real | `Qty Real` | Qty yang digunakan dalam formula stok |
| UM | `UM` | Satuan dari dokumen sumber |
| Cost | `Cost` | Cost sumber; penerimaan dari Store memakai snapshot HPP Store |
| Total Netto | `Total Netto` | Simpan nilai sumber dan validasi |
| Qty Return | `Qty Return` | Simpan sesuai sumber; tidak dikurangkan lagi dari Qty Real saat ini |
| User Create | `User Create` | Metadata sumber, bukan user login aktif |
| Date Create | `Date Create` | Metadata sumber |
| Pelaksana fisik | Tambahan aplikasi | RecordingGU untuk penerimaan GU bila diketahui |

### E. Kalkulasi Stok Harian & Fisik
| Field website | Sumber Excel | Perilaku |
|---|---|---|
| Qty Awal, HPP Awal, Nilai Awal | P, Q, R | Hari pertama input/validasi; selanjutnya carry-forward |
| Qty Beli, Harga Beli, Nilai Beli | S, T, U | Otomatis dari penerimaan sesuai formula Excel |
| Qty/Nilai Tersedia dan HPP | V, W, X | Otomatis |
| Qty/HPP/Nilai Keluar | Y, Z, AA | Otomatis dari pengeluaran dan HPP hari tersebut |
| Qty/HPP/Nilai Akhir | AB, AC, AD | Otomatis |
| Qty Fisik | AF | Input AdminGU berdasarkan hasil hitung RecordingGU |
| Selisih | AG | Otomatis: Qty Fisik − Qty Akhir |

### F. Rekap dan KWH
- Rekap Pembelian: hasil query penerimaan yang posted, filter tanggal/barang/supplier/PO.
- Rekap Pengeluaran: hasil query pengeluaran yang posted, filter tanggal/barang/divisi/area/kategori penggunaan.
- Rekap Pengeluaran per Divisi/Area: seluruh kategori pengeluaran, bukan hanya produksi.
- Rekap Produksi: filter dari transaksi yang sama; aktif setelah klasifikasi `kategori_penggunaan` disepakati.
- KWH: input tanggal, meter LWBP, selisih LWBP, meter WBP, selisih WBP, nominal LWBP/WBP, dan keterangan. Tarif/formula nominal hanya diaktifkan setelah mapping Excel diverifikasi.
- Tidak ada halaman input manual untuk mengisi rekap.

# 9. Matriks Menu, Pemilik Data, dan Tabel Sumber

| Menu/fungsi | Owner input | Tabel sumber/utama | Jenis halaman |
|---|---|---|---|
| Dashboard Global | Superadmin | Seluruh transaksi, stok, user | Read-only |
| Master Barang | Superadmin/AdminGU/AdminStore sesuai permission (`barang.create` untuk tambah/quick-add); RecordingGU read-only | `BARANGS`, `KATEGORI_BARANGS`, `SATUANS`, `STOKS` (akses unit) | CRUD master global; pilihan akses unit |
| Quick-add Barang | Superadmin/AdminGU/AdminStore dengan `barang.create` | `BARANGS`, `STOKS` | Modal cepat dari form transaksi/stok awal; gate terpusat |
| Stok Awal & Impor Stok Unit | AdminStore (Store), AdminGU (GU) | `STOKS`, `MUTASI_STOKS`, `BARANGS` (baca/reuse) | Input/impor saldo unit; tidak menimpa master global |
| Divisi/Area/Penerima | Superadmin/AdminGU; RecordingGU read-only; AdminStore tanpa default (dapat diberi Super Admin per unit) | `DIVISI_PEMINTAS` | CRUD master; cakupan unit |
| Supplier | Superadmin/AdminGU; RecordingGU read-only; AdminStore tanpa default (dapat diberi Super Admin) | `SUPPLIERS` | CRUD master global |
| Penerimaan GU | AdminGU; RecordingGU pelaksana fisik | `PENERIMAANS`, `DETAIL_PENERIMAANS` | Draft, validasi, post |
| Penerimaan Store | AdminStore | `PENERIMAANS`, `DETAIL_PENERIMAANS` | Draft, validasi, post |
| Pengeluaran GU | AdminGU; RecordingGU pelaksana fisik | `PENGELUARANS`, `DETAIL_PENGELUARANS` | Draft, validasi, post |
| Pengeluaran Store | AdminStore | `PENGELUARANS`, `DETAIL_PENGELUARANS` | Draft, validasi, post |
| Pengeluaran Store ke GU | AdminStore | `PENGELUARANS`, `DETAIL_PENGELUARANS` | Pengeluaran Store dengan unit tujuan |
| Pengembalian GU | AdminGU input; RecordingGU memeriksa fisik | `PENGEMBALIANS`, `DETAIL_PENGEMBALIANS` | Draft; posting sesuai kebijakan |
| Stok Opname GU | AdminGU input; RecordingGU menghitung fisik | `STOK_OPNAMES`, `DETAIL_STOK_OPNAME` | Input hasil, review, adjustment berizin |
| Persediaan/HPP GU | Sistem dari transaksi AdminGU | `STOKS`, `MUTASI_STOKS`, `HPP_HISTORIES`, `SALDO_STOK_PERIODE` | Calculated/read-only |
| Laporan Kebutuhan/Pengadaan | AdminGU | `REKOMENDASI_PENGADAANS`, `DETAIL_REKOMENDASI_PENGADAANS` | Generate, finalisasi, ekspor |
| Referensi PR/PO eksternal | AdminGU/AdminStore sesuai unit | Field referensi pada rekomendasi/penerimaan | Metadata saja |
| Rekap Pembelian/Pengeluaran | Sistem | Query dari detail transaksi posted | Report/read-only |
| KWH | AdminGU | `KWH_RECORDS` | Input + calculated setelah formula disahkan |
| Audit & Koreksi | Role dengan permission | `ACTIVITY_LOGS`, `MUTASI_STOKS` | Reversal/correction |


# 10. Aturan Teknis dan Integritas Data

1. Semua tabel transaksi memiliki foreign key dan indeks untuk `unit_bisnis_id`, tanggal, nomor dokumen, status, dan barang.
2. Gunakan DB transaction saat posting agar header, detail, mutasi, saldo cache, dan histori HPP tersimpan atomik.
3. `MUTASI_STOKS` adalah ledger pergerakan stok; `STOKS` adalah cache saldo terkini; `SALDO_STOK_PERIODE` adalah snapshot. Tidak boleh diedit manual sebagai sumber saldo terpisah.
4. Draft tidak mengubah stok. Posting penerimaan/pengeluaran atau penyesuaian opname GU yang disetujui menghasilkan mutasi sesuai arah dan sumber.
5. Mutasi posted tidak boleh dihapus permanen. Koreksi memakai reversal dan audit trail.
6. Simpan `created_by`, `updated_by`, `dicatat_oleh`, `posted_by`, `posted_at`, `pelaksana_fisik_id` bila relevan, serta sumber bukti.
7. Query transaksi dibatasi oleh role dan cakupan unit dari `USER_ROLES.unit_bisnis_id`. Tidak digunakan tabel `USER_UNIT_BISNIS`.
8. HPP dan nilai persediaan menggunakan DECIMAL, bukan FLOAT.
9. Detail pengeluaran menyimpan snapshot HPP yang dipakai; histori kalkulasi per barang/tanggal disimpan pada `HPP_HISTORIES`.
10. Periode ditutup tidak boleh diedit; pembukaan kembali memerlukan permission khusus, alasan, dan audit log.
11. `BARANGS.kode_barang` unik secara global; transaksi hanya memilih barang aktif.
12. Kombinasi `unit_bisnis_id + barang_id + lokasi_penyimpanan_id` harus unik.
13. `DIVISI_PEMINTAS` yang aktif dapat dipilih sebagai peminta maupun penerima; tidak ada flag khusus peminta/penerima.
14. `DETAIL_PENGELUARANS.divisi_peminta_id` wajib diisi untuk pengeluaran ke bagian/area internal; pengeluaran ke unit bisnis menggunakan `unit_tujuan_id`.
15. Posting pengeluaran mengunci saldo dan memeriksa saldo setelah agregasi transaksi tanggal terkait; stok negatif ditolak.
16. Satu bukti sumber tidak boleh dicatat dua kali. Gunakan kombinasi nomor bukti, tanggal, unit, penerima/barang untuk peringatan duplikasi.
17. Pengeluaran Store ke GU menyimpan HPP Store saat pengeluaran. Mutasi keluar Store dan mutasi masuk GU terjadi pada dua transaksi berbeda, masing-masing tepat satu kali.
18. `PENERIMAANS` dengan `sumber_penerimaan='store'` wajib menautkan `pengeluaran_store_id`; `unit_tujuan_id` dokumen pengeluaran harus sama dengan unit penerima GU.
19. `PENERIMAANS` dengan `sumber_penerimaan='supplier'` wajib menyimpan supplier aktual. Nomor PR/PO eksternal bersifat metadata opsional dan tidak menjadi syarat posting WMS.
20. Penerimaan GU dari Store tidak boleh dicatat dua kali untuk kuantitas yang sama. Penerimaan parsial hanya menambah qty yang belum pernah diterima.
21. Penerimaan/pengeluaran GU hanya dapat dibuat dan diposting oleh AdminGU. Penerimaan/pengeluaran Store hanya dapat dibuat dan diposting oleh AdminStore.
22. Rekap dan Laporan Kebutuhan merupakan hasil olahan transaksi dan saldo; bukan input transaksi stok.
23. Finalisasi Laporan Kebutuhan tidak membuat PR/PO dan tidak mengubah stok.
24. HPP GU mengikuti daily bucket formula pada Bagian 6; jangan menerapkan moving average intraday.
25. Data KWH tidak boleh menghitung nominal menggunakan tarif atau formula yang belum diverifikasi terhadap workbook.


# 11. Kebutuhan Fungsional Utama

- **FR-01** Sistem menyediakan login dan pembatasan akses berbasis role serta unit bisnis.
- **FR-02** Superadmin mengelola unit bisnis, user, role, permission, konfigurasi, dan audit.
- **FR-03** Master barang global dipakai lintas unit tanpa kolom `scope`; akses unit ditandai baris `STOKS` aktif, saldo/HPP/rak utama/minimum unit tetap terpisah per unit.
- **FR-04** AdminStore mengelola penerimaan aktual, persediaan, pengeluaran termasuk pengeluaran ke GU, dan laporan Store.
- **FR-05** AdminGU menjadi satu-satunya pencatat dan poster transaksi workbook Gudang Umum.
- **FR-06** RecordingGU menjalankan aktivitas fisik, menyerahkan bukti/hasil hitung ke AdminGU, memantau stok, dan menyampaikan informasi kebutuhan.
- **FR-07** Sistem tidak menyediakan role SVP, modul PR/PO, approval pengadaan, atau status approval.
- **FR-08** AdminGU dapat menghasilkan Laporan Kebutuhan/Pengadaan dari stok, minimum stok, pemakaian, dan kebutuhan operasional.
- **FR-09** Laporan kebutuhan dapat difinalisasi dan diekspor untuk diajukan melalui sistem perusahaan; finalisasi tidak mengubah stok.
- **FR-10** WMS dapat menyimpan nomor PR/PO eksternal sebagai referensi metadata, tanpa mengelola prosesnya.
- **FR-11** Sistem membedakan pencatat sistem dengan pelaksana fisik.
- **FR-12** AdminGU dapat menginput seluruh data sumber MASTER BARANG, DATA USER, worksheet harian, dan KWH.
- **FR-13** Penerimaan posted menambah stok satu kali; pengeluaran posted mengurangi stok satu kali.
- **FR-14** Sistem menghasilkan kalkulasi stok/HPP harian sesuai formula Excel, termasuk perilaku SUMIFS/VLOOKUP baris pertama.
- **FR-15** Saldo akhir suatu tanggal menjadi saldo awal tanggal berikutnya.
- **FR-16** Koreksi tanggal lampau melakukan recalculation ke tanggal berikutnya dan mencatat audit trail.
- **FR-17** AdminGU memperoleh rekap penerimaan, pengeluaran seluruh divisi/area, persediaan, HPP, selisih fisik, laporan kebutuhan dan ekspor.
- **FR-18** Laporan produksi menggunakan filter `kategori_penggunaan` dari transaksi pengeluaran yang sama setelah kamus kategori disahkan.
- **FR-19** Sistem mendukung stok opname Gudang Umum dengan pemisahan pelaksana hitung fisik dan pencatat hasil; tidak ada stok opname untuk Store.
- **FR-20** Penyesuaian stok hasil opname GU harus mendapat permission khusus sebelum mem-posting mutasi.
- **FR-21** Sistem melarang stok negatif, termasuk ketika terdapat posting bersamaan.
- **FR-22** Sistem menyimpan bukti sumber dan memperingatkan duplikasi dokumen.
- **FR-23** Pengeluaran Store ke GU dicatat sebagai pengeluaran Store; penerimaan GU dicatat terpisah dan ditautkan ke bukti pengeluaran Store.
- **FR-24** Modul pengembalian barang sisa tersedia sebagai pencatatan draft sampai kebijakan valuasi disahkan.
- **FR-25** Modul KWH menyimpan data sumber dan mengaktifkan kalkulasi otomatis hanya setelah rumus/tarif diverifikasi.
- **FR-26** Periode dapat ditutup dan hanya dapat dibuka kembali melalui permission dan audit khusus.
- **FR-27** Kode dan nama barang unik secara global case-insensitive; aturan berlaku pada master manual, quick-add, impor master, dan impor stok awal melalui gate terpusat yang sama.
- **FR-28** Super Admin, AdminGU, dan AdminStore dapat membuat/menambah barang sesuai permission `barang.create`; RecordingGU read-only untuk master.
- **FR-29** Super Admin wajib memilih minimal satu unit bisnis aktif saat membuat/mengimpor/mengatur akses barang; pengguna unit non-Super Admin otomatis memperoleh seluruh unit bisnis aktif yang ditugaskan.
- **FR-30** Pencabutan akses unit hanya boleh bila `STOKS.qty = 0` dan tidak ada transaksi barang di unit tersebut; pencabutan menonaktifkan baris `STOKS` tanpa menghapus riwayat.
- **FR-31** Daftar stok dan ringkasan stok unit hanya memuat barang dengan baris `STOKS` aktif di unit tersebut; katalog master tetap global dan menampilkan status registrasi.
- **FR-32** Impor/input stok awal tidak boleh menimpa data master global (`harga_satuan`, `minimum_stok`); nilai unit disimpan di `STOKS`, dan barang baru hasil master/impor memiliki `minimum_stok` global 0.
- **FR-33** Quick-add barang tersedia pada form transaksi/stok awal yang relevan (termasuk stok awal Store dan GU) dan mengaktifkan akses ke unit target setelah master global dibuat/ditemukan.

## 11.1 Kriteria penerimaan / acceptance criteria

1. Tidak ada menu, endpoint, tabel, atau permission SVP/approval PR/PO di WMS.
2. RecordingGU tidak dapat create/edit/post transaksi stok GU.
3. AdminGU dapat membuat dan mem-posting transaksi GU yang menggantikan input workbook.
4. AdminGU dapat menghasilkan laporan kebutuhan dan mengekspor PDF/Excel.
5. Finalisasi laporan kebutuhan tidak mengubah saldo dan tidak membuat PR/PO.
6. Nomor PR/PO eksternal dapat disimpan sebagai referensi tanpa status approval internal WMS.
7. Draft penerimaan/pengeluaran tidak mengubah saldo; posting hanya membentuk satu mutasi per detail sumber.
8. Bukti pengeluaran yang sudah pernah diinput memberi peringatan duplikasi.
9. Stok awal hari D+1 otomatis sama dengan stok akhir hari D.
10. Seluruh pengeluaran pada tanggal yang sama memakai HPP harian sesuai formula Excel.
11. Rekap per divisi/area dan per barang berasal dari satu sumber transaksi.
12. Pengeluaran Store ke GU mengurangi stok Store sekali; penerimaan GU menambah stok GU sekali dengan referensi dokumen Store.
13. Stok negatif ditolak meskipun ada posting bersamaan.
14. Hasil opname GU tidak mengubah stok sebelum penyesuaian berizin.
15. Master barang tidak memiliki field `scope`; barang yang sama dapat memiliki akses aktif di lebih dari satu unit dengan baris `STOKS` terpisah.
16. Kode/nama barang duplikat dengan beda huruf besar/kecil ditolak pada master manual, quick-add, impor master, dan impor stok awal.
17. Barang baru dari master/quick-add/impor memiliki `minimum_stok` global 0; minimum unit tersimpan pada `STOKS.minimum_stok`.
18. Super Admin tidak dapat menyimpan master barang tanpa minimal satu unit bisnis aktif; pengguna non-Super Admin otomatis mendapat seluruh unit bisnis aktif yang ditugaskan.
19. Pencabutan akses unit ditolak bila saldo `STOKS` tidak nol atau ada transaksi; bila memenuhi syarat, `STOKS.is_aktif` menjadi false dan barang hilang dari daftar/ringkasan stok unit tersebut.
20. Daftar/ringkasan stok unit tidak menampilkan barang tanpa baris `STOKS` aktif di unit tersebut; katalog master tetap menampilkan barang belum terdaftar.
21. Impor/input stok awal Store maupun GU tidak mengubah `harga_satuan`/`minimum_stok` global master barang.


# 12. Keputusan Produk, Asumsi, dan Release Gates

## 12.1 Keputusan baseline v0.8

1. WMS hanya memiliki empat role: SUPERADMIN, ADMINSTORE, RECORDINGGU, dan ADMINGU.
2. Seluruh pencatatan workbook Gudang Umum dikerjakan di aplikasi oleh AdminGU.
3. RecordingGU adalah pelaksana aktivitas fisik dan sumber bukti/hasil hitung, bukan pencatat transaksi stok GU.
4. PR/PO dan approval pengadaan dilakukan pada sistem perusahaan, bukan WMS.
5. AdminGU menghasilkan laporan stok/kebutuhan untuk menjadi dasar pengajuan PR melalui sistem perusahaan.
6. WMS boleh menyimpan nomor PR/PO eksternal sebagai referensi, tanpa workflow status.
7. Pengeluaran Store ke GU dicatat sebagai pengeluaran Store; penerimaan GU dicatat sebagai penerimaan GU dengan referensi bukti pengeluaran Store.
8. Tidak ada tabel transfer khusus, tabel PO internal WMS, atau tabel approval SVP.
9. `DATA USER` dimodelkan sebagai master divisi/bagian/area/penerima, bukan user login.
10. `JENIS BARANG` berbeda dari kategori penggunaan seperti produksi/teknisi.
11. Stok negatif dilarang.
12. HPP GU mengikuti daily bucket dan formula `SUMIFS + VLOOKUP` workbook.
13. `Qty Real` menambah stok; `Qty Return` disimpan dan tidak dikurangkan lagi pada formula workbook saat ini.
14. Rekap pembelian dan pengeluaran adalah laporan/query dari transaksi posted.
15. Modul KWH tetap terpisah dari stok barang.

## 12.2 Release gates / keputusan yang wajib disahkan

| Gate | Topik | Rekomendasi | Status |
|---|---|---|---|
| RG-01 | Kategori penggunaan produksi/teknisi | Field terpisah dari jenis barang; klasifikasi berdasarkan bukti | Laporan khusus belum aktif sampai kamus disetujui |
| RG-02 | Retur barang sisa | Barang layak kembali memakai HPP issue asal; barang rusak/karantina tidak tersedia | Posting dikunci sampai kebijakan disahkan |
| RG-03 | Persetujuan penyesuaian opname GU | Tetapkan role yang memiliki permission `opname.adjust.approve` | Adjustment dikunci sampai approver dikonfigurasi |
| RG-04 | HPP Store | Konfirmasi metode HPP Store untuk snapshot pengeluaran ke GU | Penerimaan GU memakai nilai snapshot tervalidasi |
| RG-05 | KWH | Mapping sel, tarif, formula selisih, nominal | Kalkulasi otomatis menunggu verifikasi |
| RG-06 | Referensi dokumen pengadaan | Tentukan apakah nomor PR/PO eksternal wajib dicatat di WMS | Metadata opsional sampai diputuskan |

## 12.3 Hal yang tidak boleh diputuskan developer sendiri

- Menambahkan kembali role SVP atau workflow approval PR/PO ke WMS.
- Membuat modul PR/PO internal WMS.
- Mengubah pengeluaran Store ke GU menjadi tabel transfer terpisah tanpa keputusan bisnis baru.
- Mengalihkan input transaksi GU dari AdminGU ke RecordingGU.
- Mengubah formula HPP GU tanpa persetujuan.
- Mengurangkan `Qty Return` dari `Qty Real` tanpa keputusan bisnis.
- Membuat kategori penggunaan dengan memanfaatkan `JENIS BARANG`.
- Mem-posting retur atau penyesuaian opname GU tanpa kebijakan/permission yang disetujui.
- Menambahkan kembali pemakaian kolom `scope` pada master barang atau menjadikan unit bisnis sebagai pemilik master; semua akses unit wajib melalui baris `STOKS`.


# 13. Tahapan Implementasi yang Disarankan

**Tahap 0 — Validasi proses dan data**
- Sahkan matriks role dan alur bukti fisik→input AdminGU.
- Uji formula HPP pada sampel beberapa tanggal, termasuk barang dengan beberapa Cost pada hari yang sama.
- Sahkan kamus `kategori_penggunaan`, aturan retur, otorisasi opname GU, dan sumber HPP Store.
- Mapping sheet KWH.

**Tahap 1 — Fondasi aplikasi**
- Login, unit bisnis, users, roles, permissions, `USER_ROLES`.
- Master barang/kategori/satuan/supplier/divisi/lokasi.
- Audit log dan penomoran dokumen.

**Tahap 2 — Engine persediaan GU**
- Saldo awal, penerimaan, pengeluaran, ledger mutasi, kalkulasi harian HPP, carry-forward, kartu stok.
- Penerapan larangan stok negatif dan DB locking.

**Tahap 3 — Laporan kebutuhan dan pengeluaran Store ke GU**
- Laporan Kebutuhan/Pengadaan berbasis stok minimum dan pemakaian.
- Ekspor laporan untuk digunakan AdminGU pada sistem perusahaan.
- Penyimpanan nomor PR/PO eksternal sebagai metadata bila diperlukan.
- Pencatatan pengeluaran Store ke GU dan penerimaan GU yang merujuk bukti pengeluaran Store.

**Tahap 4 — AdminGU workbook replacement**
- Lembar Kerja Harian, stok fisik, rekap pembelian, rekap pengeluaran per barang/divisi, laporan dan ekspor.
- KWH setelah formula disahkan.

**Tahap 5 — Fitur lanjutan dan go-live**
- Pengembalian barang, otorisasi penyesuaian opname GU, rekonsiliasi, migrasi data historis, UAT, dan cutover.
- Go-live tidak dilakukan sebelum hasil perhitungan HPP website cocok dengan sampel Excel yang disepakati.

# 14. Kontrak Alur Layar agar Implementasi Tidak Ambigu

## 14.1 Lembar Kerja Harian AdminGU

Halaman ini menjadi halaman kerja utama AdminGU dan mengikuti pola satu worksheet per tanggal. AdminGU memilih tanggal kerja, lalu halaman menampilkan bagian berikut dalam satu konteks tanggal:

1. **Saldo Awal** — otomatis dari tanggal sebelumnya; pada hari pertama periode tersedia form saldo awal dan import/validasi.
2. **Penerimaan** — daftar header/detail penerimaan pada tanggal tersebut; aksi tambah/edit draft, validasi, posting.
3. **Pengeluaran** — daftar issue lines dari bukti fisik; aksi tambah/edit draft, validasi saldo, posting.
4. **Kalkulasi** — panel read-only berisi P sampai AD sesuai formula Excel.
5. **Stok Fisik** — input qty fisik oleh AdminGU berdasarkan hitungan RecordingGU; selisih dihitung otomatis.
6. **Ringkasan Harian** — qty awal, masuk, tersedia, keluar, akhir, HPP, nilai stok, selisih, dan peringatan.

Tidak boleh ada input manual untuk nilai turunan seperti nama barang lookup, HPP harian, jumlah nilai, qty tersedia, qty akhir, dan selisih.

## 14.2 Perilaku tombol dan status dokumen

| Status | Boleh edit? | Mengubah stok? | Aksi berikutnya |
|---|---|---|---|
| Draft transaksi | Ya, oleh owner transaksi | Tidak | Simpan, validasi, posting |
| Posted | Tidak; koreksi via reversal | Ya, satu kali | Lihat detail/kartu stok |
| Reversed | Tidak | Efek posting dibalik melalui mutasi reversal | Buat transaksi pengganti bila diperlukan |
| Draft rekomendasi kebutuhan | Ya, AdminGU | Tidak | Simpan atau finalisasi |
| Final rekomendasi kebutuhan | Tidak; revisi melalui salinan baru | Tidak | Ekspor dan ajukan di sistem perusahaan |
| Periode ditutup | Tidak | Tidak ada posting tanggal tersebut | Reopen berizin dan beralasan |

Nomor PR/PO eksternal yang dicatat pada WMS tidak memiliki status workflow di WMS; status resminya tetap berada di sistem perusahaan.

## 14.3 Aturan tampilan berdasarkan role

- AdminGU melihat seluruh transaksi GU, seluruh bagian/area penerima, seluruh rekap, dan laporan kebutuhan.
- RecordingGU melihat monitoring operasional GU dan tidak melihat tombol CRUD transaksi stok GU.
- AdminStore hanya mengelola data operasional Store termasuk pengeluaran Store ke GU.
- Superadmin memiliki akses konfigurasi/audit/global read sesuai permission; tidak otomatis mem-posting transaksi.

---



---

# 15. Changelog

## v0.9 — Master barang global dan akses unit melalui `STOKS`
- Menegaskan `BARANGS` sebagai master global tanpa `scope`; akses unit ditandai baris `STOKS` aktif `(unit_bisnis_id, barang_id)`, tanpa tabel baru `BARANG_UNIT_BISNIS`.
- Menambahkan aturan D1–D8: pembuat master/quick-add (Super Admin, AdminGU, AdminStore; RecordingGU read-only), definisi akses unit, pemilihan unit Super Admin, larangan pencabutan akses bersaldo/bertransaksi, uniqueness global case-insensitive, gate terpusat `resolveOrCreateFromInput`, kompatibilitas dua tahap penghapusan kolom `scope`, serta pemisahan minimum/harga global dan unit.
- Memperbarui bagian 2.1, 2.3, 4.1–4.4, 5.1, 7.1, 8.2, 8.3, 9, dan 11/11.1 sesuai keputusan master barang global dan akses via `STOKS`.
- Menegaskan `UNIQUE(unit_bisnis_id, barang_id)` pada `STOKS`; `lokasi_id` adalah rak utama, bukan bagian kunci unik. Pencabutan akses menonaktifkan `is_aktif` dan hanya boleh saat qty 0 serta tanpa riwayat transaksi.
- Menegaskan quick-add pada form stok awal/penerimaan serta impor stok awal tidak menimpa data master global.
- Revisi master kategori dan satuan: `KATEGORI_BARANGS` memakai PK `id_kategori` tanpa kolom kode; `SATUANS` memakai PK `id_satuan` tanpa kolom kode dengan `nama` VARCHAR(30) dan `nama_panjang` VARCHAR(50). Kedua nama satuan selalu berisi nama panjang kanonik hasil normalisasi alias (`bh` → `Buah`, `ltr` → `Liter`), dan keunikan nama kategori/satuan ditegakkan case-insensitive.
- Revisi master divisi dan supplier: `DIVISI_PEMINTAS` memakai PK `id_divisi_peminta` tanpa kode, `jenis_entitas`, `dapat_mengajukan`, `dapat_menerima`, dan `nama_penanggung_jawab`; nama unik per unit case-insensitive. `SUPPLIERS` memakai PK `id_supplier` tanpa kode supplier dengan kolom `nama` 180, `telepon` 40, `email` 150, `alamat` TEXT, `is_aktif`, dan soft delete. Permission default: Super Admin dan AdminGU CRUD penuh area/supplier; AdminStore tanpa akses default (dapat diberi Super Admin per unit); RecordingGU hanya `area.read` dan `supplier.read`.

**Catatan akhir v0.9:** Revisi ini menggantikan interpretasi v0.8 pada bagian master barang dan akses unit. Ketentuan lain dari v0.8 tetap berlaku. WMS difokuskan pada digitalisasi pencatatan persediaan dan administrasi GU. Proses PR/PO dan approval tetap berada di sistem perusahaan. Formula HPP harian Excel dipertahankan sebagai baseline. Item RG-01 sampai RG-06 harus disahkan sebelum fitur terkait diaktifkan.
