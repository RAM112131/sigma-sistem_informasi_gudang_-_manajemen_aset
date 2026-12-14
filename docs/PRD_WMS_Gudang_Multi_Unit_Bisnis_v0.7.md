# PRODUCT REQUIREMENTS DOCUMENT (PRD)
## Multi-Business Unit Warehouse Management System (WMS)

**Versi:** 0.7 — Penegasan ownership transaksi, alur PO, posting stok, dan kalkulasi harian  
**Status:** Draft product baseline untuk validasi pemilik proses sebelum development  
**Basis:** konsep role dan keputusan bisnis pengguna, ERD dasar pengguna, dan workbook `10-OKTOBER.GU 26.xlsx`.

> Dokumen ini mempertahankan keputusan struktur inti dari versi 0.6, tetapi memperjelas siapa yang melakukan aktivitas fisik, siapa yang menginput data, kapan stok berubah, dan bagaimana status dokumen bergerak. Lima role aplikasi adalah SUPERADMIN, SVP, ADMINSTORE, RECORDINGGU, dan ADMINGU. Nama kolom dan tipe data merupakan rancangan database; penambahan field aplikasi yang tidak ada di Excel diberi penanda.

---

# 1. Ringkasan Produk

WMS adalah aplikasi terpusat untuk mengelola persediaan Tamanhati Store dan Gudang Umum Sukahati. Satu aplikasi dan database digunakan bersama, tetapi saldo, transaksi, lokasi penyimpanan, dan kewenangan dipisahkan berdasarkan unit bisnis.

**Unit bisnis awal**
- **Tamanhati Store** — proses persediaan dikelola oleh `ADMINSTORE`.
- **Sukahati / Gudang Umum (GU)** — aktivitas fisik dijalankan oleh `RECORDINGGU`, sedangkan seluruh pencatatan workbook Excel GU dilakukan oleh `ADMINGU`.

**Role aplikasi:** `SUPERADMIN`, `SVP`, `ADMINSTORE`, `RECORDINGGU`, dan `ADMINGU`.

**Tujuan produk**
1. Menggantikan workbook `10-OKTOBER.GU 26.xlsx` dengan halaman input terstruktur dan laporan otomatis.
2. Menjamin satu kejadian barang masuk/keluar hanya menghasilkan satu pencatatan dan satu mutasi stok.
3. Memisahkan peran pelaksana fisik, pencatat administrasi, pembuat PO, dan penyetuju PO.
4. Mempertahankan perhitungan stok/HPP harian yang ada di workbook GU sampai pemilik proses menyetujui perubahan rumus.
5. Menyediakan saldo per unit dan lokasi, kartu stok, histori HPP, stok opname, serta audit trail.

**Prinsip produk yang tidak boleh ditafsirkan berbeda oleh developer**
- `ADMINGU` adalah **single system-entry owner** untuk seluruh data GU yang sekarang diinput dalam workbook: master barang, DATA USER, penerimaan/pembelian, pengeluaran, perhitungan saldo/HPP, stok fisik, rekap, dan KWH.
- `RECORDINGGU` adalah **physical-operation owner** untuk GU. RecordingGU menyerahkan bukti/hasil pemeriksaan fisik kepada AdminGU dan tidak membuat transaksi penerimaan/pengeluaran/opname kedua di aplikasi.
- `ADMINSTORE` menginput dan mem-posting transaksi persediaan Store. Aturan kepemilikan input AdminGU tidak berlaku untuk workbook/administrasi Store.
- `SVP` menyetujui atau menolak PO Gudang Umum yang dibuat AdminGU atau RecordingGU. `SUPERADMIN` bukan penyetuju PO secara otomatis.
- Saldo stok hanya berubah dari transaksi berstatus `posted` atau penyesuaian opname yang telah disetujui. Menyimpan draft tidak mengubah stok.
- Tidak digunakan tabel `USER_UNIT_BISNIS` dan `BARANG_UNIT_BISNIS` pada rancangan inti.

**Dalam ruang lingkup**: master, PO GU, penerimaan, pengeluaran, transfer Store→GU, pengembalian sisa (setelah kebijakan disahkan), stok/HPP, opname, laporan, KWH, audit dan ekspor.

**Di luar asumsi otomatis**: persetujuan pembelian Store oleh SVP, metode valuasi Store selain nilai HPP Store yang sudah berlaku, dan aturan retur barang yang belum ditetapkan. Bagian tersebut tidak boleh ditebak oleh developer.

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
| `SUPERADMIN` | Global | Mengelola pengguna, role, permission, unit bisnis, master global, konfigurasi, periode, audit, dan laporan global sesuai permission | Tidak otomatis menyetujui PO; tidak menjadi operator transaksi rutin GU/Store |
| `SVP` | PO Gudang Umum | Melihat detail PO GU, menyetujui/menolak, memberi catatan keputusan, melihat riwayat persetujuan | Tidak menginput penerimaan/pengeluaran dan tidak mengubah saldo stok |
| `ADMINSTORE` | Tamanhati Store | Mengelola pembelian Store dari supplier, penerimaan Store, stok Store, pengeluaran Store, transfer/pengiriman ke GU, opname Store, laporan Store | Tidak menginput workbook GU atau mengubah stok GU secara langsung |
| `RECORDINGGU` | Operasional fisik GU | Melaksanakan/melakukan penerimaan/pengeluaran fisik, menghitung fisik, memeriksa pengembalian, menyerahkan bukti ke AdminGU, melihat stok/status, membuat PO GU **hanya ke Tamanhati Store** | Tidak membuat/mengedit/mem-posting transaksi stok GU di aplikasi; tidak membuat PO GU ke supplier luar; tidak menginput ulang data workbook |
| `ADMINGU` | Administrasi GU | Menginput dan mem-posting seluruh catatan workbook GU; mengelola master barang dan USER/divisi/area GU; membuat PO GU ke Store maupun supplier luar; memeriksa dokumen, menghitung HPP, merekap, mencatat hasil fisik, KWH, koreksi terkontrol, dan laporan GU | Tidak mem-posting transaksi fisik Store atau menyetujui PO miliknya sendiri |

## 3.1 Aturan pemisahan pelaksana fisik dan pencatat sistem

1. **Untuk Gudang Umum, AdminGU adalah satu-satunya role yang membuat dan mem-posting transaksi penerimaan, pengeluaran, hasil opname, dan pengembalian yang berasal dari workbook.**
2. RecordingGU tetap bertanggung jawab terhadap aktivitas fisik: menerima/memeriksa barang, menyerahkan barang ke bagian peminta, menghitung stok fisik, serta memeriksa kondisi barang sisa. Hasilnya disampaikan kepada AdminGU melalui dokumen/bukti atau informasi operasional yang dapat ditelusuri.
3. AdminGU memasukkan data dari bukti tersebut satu kali ke aplikasi. Sistem menyimpan `dicatat_oleh` sebagai AdminGU dan, bila diketahui, `pelaksana_fisik_id` sebagai petugas yang melaksanakan kegiatan fisik. Kedua identitas tersebut memiliki arti berbeda.
4. RecordingGU tidak diberi tombol `Buat Penerimaan`, `Buat Pengeluaran`, `Posting`, atau `Sesuaikan Stok` untuk transaksi GU pada baseline ini. Menu RecordingGU untuk stok bersifat monitoring/read-only.
5. Pengecualian hanya dapat dibuat melalui perubahan PRD dan permission resmi. Developer tidak boleh membuat akses transaksi RecordingGU karena menganggap aktivitas fisik berarti hak input sistem.
6. Penerimaan/pengeluaran Store dicatat oleh AdminStore. Pemisahan ini tidak boleh dicampur dengan proses input AdminGU.

## 3.2 Pemisahan master penerima dan akun aplikasi

Nama pada worksheet `DATA USER` seperti Area Kotor, Area Jeroan, Area Bersih, Klasifikasi, Parman A–F, dan Boneless dimodelkan sebagai `DIVISI_PEMINTAS` / master bagian dan penerima. Nama tersebut bukan akun login dan tidak dibuat sebagai record `USERS` hanya karena muncul di workbook.

## 3.3 Pembuat PO dan pemberi persetujuan

- AdminGU dapat membuat PO Gudang Umum ke Tamanhati Store maupun supplier eksternal.
- RecordingGU dapat membuat PO Gudang Umum **hanya ke Tamanhati Store**.
- Setiap PO Gudang Umum yang dibuat kedua role tersebut wajib diajukan kepada SVP.
- Catatan keputusan wajib diisi untuk persetujuan maupun penolakan.
- Superadmin tidak menjadi approver pengganti kecuali kemudian ditetapkan secara eksplisit melalui kebijakan/permission.
- Pembelian eksternal untuk stok Store yang dikelola AdminStore merupakan proses pembelian Store tersendiri; tidak otomatis masuk antrean persetujuan PO GU.

# 4. Menu Aplikasi per Role

Menu berikut adalah kontrak navigasi minimum. Nama submenu boleh disesuaikan secara visual, tetapi fungsi, pemilik data, dan perilaku CRUD harus tetap sama.

## 4.1 SUPERADMIN
1. Dashboard Global — ringkasan user, unit, persediaan, transaksi, dan PO menunggu SVP.
2. Manajemen Unit Bisnis — tambah, ubah, aktif/nonaktif.
3. Manajemen Pengguna — akun, reset password, status, riwayat login.
4. Role & Permission — hak akses per role dan cakupan unit melalui `USER_ROLES.unit_bisnis_id`.
5. Master Data Global — pengaturan kamus/master lintas-unit, supplier, lokasi, dan tata kelola data. AdminGU tetap menjadi operator harian untuk menginput/memperbarui barang yang berasal dari workbook GU; perubahan katalog global harus tercatat dan berdampak konsisten pada seluruh unit.
6. Periode & Konfigurasi — penomoran dokumen, aturan periode, pengaturan sistem.
7. Activity Log & Audit — riwayat perubahan dan transaksi.
8. Laporan Global — baca/ekspor sesuai permission; tidak mengubah transaksi.

## 4.2 SVP
1. Dashboard Persetujuan PO — jumlah menunggu, disetujui, ditolak.
2. PO Menunggu — daftar PO GU dari AdminGU dan RecordingGU.
3. Detail PO — pemohon, unit pemilik kebutuhan, tujuan PO, supplier/Store tujuan, tanggal, alasan, barang, qty, estimasi biaya jika tersedia, dan lampiran/catatan.
4. Keputusan PO — Setujui atau Tolak dengan catatan wajib.
5. Riwayat PO — pencarian berdasarkan tanggal, pembuat, tujuan, dan status.

SVP hanya mengubah status keputusan PO. Persetujuan tidak langsung mengubah stok; stok berubah ketika penerimaan/pengiriman yang sah diposting.

## 4.3 ADMINSTORE
1. Dashboard Store.
2. Master Barang Global — lihat/pilih barang yang sudah tersedia; perubahan master mengikuti permission pemilik master.
3. Supplier Store.
4. Pembelian Supplier Store — dokumen pembelian eksternal untuk kebutuhan Store.
5. Penerimaan Supplier Store — input dokumen dan barang aktual, lalu posting stok Store.
6. PO dari Gudang Umum — daftar PO GU yang telah disetujui SVP.
7. Persiapan & Pengiriman ke GU — siapkan barang, buat dokumen transfer, catat qty dikirim dan HPP Store snapshot.
8. Pengeluaran Store — ke unit bisnis lain atau karyawan; transaksi ke unit dicatat sebagai transfer, bukan issue biasa.
9. Stok Store, Kartu Stok & Mutasi.
10. Stok Opname Store.
11. Laporan Pembelian, Penerimaan, Transfer, Pengeluaran, dan Persediaan Store.

## 4.4 RECORDINGGU
1. Dashboard Operasional GU.
2. Monitoring Stok GU — read-only.
3. Monitoring PO GU — buat PO ke Tamanhati Store; lihat status persetujuan dan pemenuhan.
4. Monitoring Penerimaan & Pengeluaran — read-only atas transaksi yang sudah dicatat AdminGU.
5. Bukti Operasional — panduan/daftar dokumen yang harus diserahkan ke AdminGU; bukan form yang membuat mutasi stok.
6. Hasil Opname Operasional — tampilan jadwal/lembar hitung; hasil disampaikan kepada AdminGU untuk dicatat pada aplikasi.
7. Pengembalian Fisik — tugas pemeriksaan kondisi barang; pencatatan sistem dilakukan AdminGU.
8. Kartu Stok & Riwayat Aktivitas — read-only sesuai cakupan unit.
9. Laporan Pengeluaran Produksi — hanya tersedia setelah `kategori_penggunaan` disepakati dan data klasifikasinya tersedia; bersumber dari transaksi pengeluaran yang sama.

## 4.5 ADMINGU
1. Dashboard AdminGU.
2. Master Barang — kode, nama, jenis/kategori barang, satuan.
3. Master USER/Divisi/Area Penerima — mengelola daftar penerima dari `DATA USER`.
4. Lembar Kerja Harian GU — pusat input harian, terdiri dari:
   - Penerimaan/Pembelian.
   - Pengeluaran Harian.
   - Perhitungan Persediaan & HPP otomatis.
   - Stok Fisik & Selisih.
   - Ringkasan Harian.
5. PO Gudang Umum — buat PO ke Store atau supplier eksternal; monitor persetujuan SVP.
6. Riwayat Penerimaan & Pengeluaran — detail dan bukti sumber.
7. Stok & Kartu Stok — saldo akhir, mutasi, HPP.
8. Rekap Pembelian — laporan, bukan input manual.
9. Rekap Pengeluaran — seluruh divisi/area/penerima, bukan input manual.
10. Rekap Pengeluaran Produksi — filter data yang sama berdasarkan klasifikasi penggunaan yang tervalidasi.
11. Stok Opname & Rekonsiliasi — input hasil hitung, selisih, alasan, dan tindak lanjut.
12. Pengembalian Barang Sisa — input administratif setelah hasil pemeriksaan fisik.
13. KWH — input pembacaan meter dan komponen yang telah dipetakan.
14. Periode & Penutupan — pemeriksaan kelengkapan dan tutup periode.
15. Laporan & Ekspor — laporan persediaan, pembelian, pengeluaran, HPP, opname, dan audit.

**Kontrak CRUD AdminGU:** Master dan dokumen sumber mempunyai form create/edit/detail sesuai status. Rekap, dashboard, kartu stok, dan laporan adalah read-only/derived; tidak boleh dibuatkan form input duplikat.

# 5. Proses Bisnis Utama dan Status Dokumen

## 5.1 Master barang dan master penerima

1. `BARANGS` adalah master global; kode barang unik dan tidak dibuat ulang per unit bisnis.
2. `KATEGORI_BARANGS` menyimpan `JENIS BARANG`; `SATUANS` menyimpan satuan. AdminGU mengelola entri barang yang berasal dari workbook GU sesuai permission; Superadmin mengelola tata kelola master global. AdminStore memilih master yang ada dan tidak membuat duplikasi barang.
3. `DIVISI_PEMINTAS` menyimpan USER/bagian/area/penerima dari workbook.
4. `STOKS` memisahkan saldo per `unit_bisnis_id + barang_id + lokasi_penyimpanan_id`. Barang yang sama dapat memiliki saldo dan HPP berbeda pada Store dan GU.
5. Nama barang, satuan, dan jenis barang pada form transaksi ditampilkan dari master. Pengguna tidak mengetik ulang nilai lookup.

## 5.2 Pembuatan dan persetujuan PO Gudang Umum

**Aturan pembuat**
- AdminGU: boleh membuat PO ke `internal_store` atau `external_supplier`.
- RecordingGU: boleh membuat PO ke `internal_store` saja.
- Semua PO GU wajib disetujui SVP sebelum diproses. Superadmin bukan approver default.

**Alur status**

`DRAFT → DIAJUKAN → DISETUJUI / DITOLAK`

- `DRAFT`: pembuat mengisi tujuan, tanggal, alasan, barang, qty, dan catatan. Belum mengubah stok.
- `DIAJUKAN`: PO dikunci dari perubahan pembuat dan masuk antrean SVP.
- `DISETUJUI`: SVP mengisi catatan keputusan; PO dapat diproses oleh pihak tujuan.
- `DITOLAK`: SVP wajib mengisi alasan/catatan. PO yang ditolak menjadi record final dan tidak dapat dipenuhi atau diedit. Pembuat menggunakan aksi `Buat Revisi` untuk menghasilkan PO draft baru yang menautkan `revisi_dari_id` ke PO lama; riwayat keputusan lama tetap utuh.

**Pemenuhan setelah persetujuan**
- Jika tujuan `internal_store`, PO muncul di AdminStore untuk persiapan dan pengiriman.
- Jika tujuan `external_supplier`, AdminGU melanjutkan pengadaan sesuai PO dan mencatat penerimaan saat barang benar-benar datang.
- PO yang disetujui tidak otomatis menambah atau mengurangi stok.
- PO tidak boleh mengubah tujuan supplier/Store setelah disetujui. Perubahan material dilakukan melalui pembatalan/revisi dan persetujuan ulang.

## 5.3 Pembelian supplier eksternal untuk Gudang Umum

1. AdminGU membuat PO dengan tujuan supplier eksternal.
2. PO diajukan dan disetujui SVP.
3. Barang datang ke Gudang Umum; RecordingGU memeriksa kondisi dan kuantitas fisik serta menyerahkan bukti penerimaan.
4. AdminGU memasukkan data penerimaan ke aplikasi berdasarkan dokumen/bukti, termasuk seluruh kolom sumber Excel.
5. AdminGU memeriksa kesesuaian PO, supplier, receive number, Part Number/kode barang, Qty Receipt, Qty Real, UM, Cost, Total Netto, dan Qty Return.
6. Dokumen disimpan sebagai draft untuk pemeriksaan; setelah valid, AdminGU melakukan `Posting`.
7. Hanya saat posting sistem membuat mutasi stok masuk GU dan menghitung ulang HPP harian.
8. PO menjadi `SEBAGIAN_DITERIMA` atau `SELESAI` sesuai total qty yang telah diterima dibanding qty pesanan.

Penerimaan tanpa PO bukan alur normal. Bila bisnis mengizinkannya untuk kondisi khusus, AdminGU wajib memiliki permission khusus dan mengisi alasan; default sistem menolak penerimaan tanpa PO.

## 5.4 PO Gudang Umum ke Tamanhati Store dan transfer fisik

1. AdminGU atau RecordingGU membuat PO internal ke Tamanhati Store. RecordingGU hanya dapat memilih tujuan ini.
2. SVP memeriksa dan menyetujui/menolak PO dengan catatan.
3. Setelah disetujui, PO tampil pada AdminStore.
4. AdminStore menyiapkan barang dan membuat dokumen `TRANSFER_STOKS` yang merujuk PO; status `draft` berubah menjadi `disiapkan` setelah persiapan selesai.
5. Saat barang benar-benar dikirim, AdminStore mem-posting pengiriman pada `TRANSFER_STOKS`; status menjadi `dikirim`; stok Store berkurang satu kali dan sistem menyimpan `hpp_asal_snapshot` per detail sesuai HPP Store pada waktu kirim.
6. RecordingGU menerima dan memeriksa barang secara fisik di GU. RecordingGU menyerahkan bukti jumlah diterima/selisih kepada AdminGU.
7. AdminGU membuat/melengkapi penerimaan GU yang tertaut pada dokumen transfer tersebut, menggunakan HPP Store snapshot sebagai `Cost`/nilai masuk sesuai aturan transfer.
8. Setelah AdminGU mem-posting penerimaan yang tertaut `transfer_id`, stok GU bertambah satu kali dan qty diterima diperbarui pada detail transfer. `TRANSFER_STOKS` berubah menjadi `diterima_sebagian` atau `diterima` berdasarkan total qty diterima dibanding qty dikirim. Status PO GU berubah menjadi `sebagian_diterima` atau `selesai` berdasarkan total qty yang diterima dibanding qty pesanan. Transfer tidak boleh membuat mutasi masuk GU secara langsung; satu-satunya mutasi masuk GU berasal dari posting `PENERIMAANS`.
9. Qty selisih antara dikirim dan diterima harus dicatat dan diselesaikan melalui penyesuaian/dokumen yang dapat diaudit; jangan mengubah qty dikirim agar tampak sama dengan qty diterima. Status transfer mengikuti `draft → disiapkan → dikirim → diterima_sebagian → diterima` (atau `batal` sebelum dikirim). `diterima_sebagian` dipakai bila jumlah terakumulasi yang diterima masih lebih kecil daripada qty dikirim.

**Prinsip nilai transfer:** HPP barang yang masuk ke GU mengikuti HPP Store yang disimpan pada saat barang dikirim. HPP GU setelah masuk tetap dihitung mengikuti formula harian GU pada Bagian 6.

## 5.5 Pencatatan penerimaan Gudang Umum di Lembar Kerja Harian

Pencatatan administrasi seluruh penerimaan GU dilakukan AdminGU. Header penerimaan menyimpan `Date`, `Supplier`/sumber transfer, `PO Number`, dan `Receive Number`. Detail penerimaan menyimpan `Part Number`, `Description1`, `Qty Receipt`, `Qty Real`, `UM`, `Cost`, `Total Netto`, `Qty Return`, `User Create`, dan `Date Create` bila tersedia pada dokumen sumber.

- Tanggal transaksi menggunakan tanggal aktual penerimaan, bukan nomor worksheet atau tanggal file.
- `Qty Real` adalah kuantitas yang digunakan formula Excel untuk menambah stok.
- `Qty Return` pada baris penerimaan adalah field sumber dari dokumen pembelian/penerimaan. Field ini tidak dikurangkan lagi dari `Qty Real` dalam rumus stok workbook saat ini. Field tersebut **berbeda** dari pengembalian barang sisa dari divisi/area ke GU yang dicatat pada modul `PENGEMBALIANS`.
- Data `User Create` dan `Date Create` adalah metadata sumber, bukan user aplikasi yang sedang login.
- Draft penerimaan tidak menambah stok. Posting adalah satu-satunya pemicu mutasi masuk.

## 5.6 Pengeluaran harian Gudang Umum

1. Barang diserahkan secara fisik oleh RecordingGU kepada divisi/area/penerima. Bukti pengeluaran dibuat sesuai praktik operasional yang berlaku.
2. AdminGU menerima bukti tersebut dan memasukkan transaksi ke satu form `Pencatatan Pengeluaran Harian`.
3. Setiap detail minimal memuat tanggal, kode barang, qty, USER/divisi/area penerima, dan keterangan. Sistem menampilkan nama barang, satuan, jenis barang, HPP, dan nilai secara otomatis.
4. Jika bukti menjelaskan tujuan penggunaan, AdminGU mengisi `kategori_penggunaan` (field aplikasi tambahan) berdasarkan bukti. Jika tidak diketahui, gunakan `belum_diklasifikasikan`; jangan menebak.
5. Nomor bukti sumber dicatat. Jika bukti tidak memiliki nomor, sistem membuat nomor registrasi internal dan menautkan tanggal/bagian/dokumen pendukung untuk pemeriksaan duplikasi.
6. AdminGU memeriksa saldo yang tersedia dan mem-posting pengeluaran.
7. Saat posting, sistem mengurangi stok satu kali, menyimpan snapshot HPP harian pada setiap detail pengeluaran, dan membuat mutasi stok keluar.
8. RecordingGU hanya melihat transaksi yang telah dicatat; RecordingGU tidak membuat transaksi kedua untuk penyerahan barang yang sama.

AdminGU menyusun rekap untuk seluruh divisi/area. RecordingGU mendapat tampilan produksi melalui filter `kategori_penggunaan=produksi` setelah field klasifikasi ini disetujui dan terisi.

## 5.7 Pengembalian barang sisa dari divisi/area

1. RecordingGU menerima dan memeriksa fisik barang sisa serta memisahkan barang layak, rusak, atau perlu karantina.
2. RecordingGU menyerahkan jumlah/kondisi dan bukti kepada AdminGU.
3. AdminGU memasukkan pengembalian dengan referensi pengeluaran asal; sistem memeriksa agar qty yang dikembalikan tidak melebihi qty yang belum dikembalikan.
4. **Aturan valuasi dan dampak stok belum dibuktikan oleh workbook.** Rekomendasi produk adalah barang layak pakai kembali dengan HPP saat pengeluaran asal; barang rusak masuk karantina dan tidak tersedia untuk issue normal.
5. Sampai pemilik proses menyetujui aturan pada poin 4, pengembalian hanya boleh disimpan sebagai draft/record pemeriksaan dan tidak boleh mem-posting mutasi stok otomatis. Feature pengembalian stok masuk menjadi release gate.

## 5.8 Stok opname harian dan selisih

1. RecordingGU melakukan penghitungan fisik sesuai jadwal operasional.
2. RecordingGU menyerahkan hasil hitung per barang/lokasi beserta waktu hitung kepada AdminGU.
3. AdminGU memasukkan `Qty Fisik` ke halaman Stok Fisik & Selisih. Sistem menyimpan snapshot `Qty Sistem` pada waktu hitung.
4. Selisih dihitung otomatis: `Qty Fisik − Qty Sistem`.
5. Hasil opname tidak langsung mengubah stok. Selisih harus diperiksa, diberi alasan, dan disetujui oleh role yang memiliki permission `opname.adjust.approve`.
6. Setelah disetujui, sistem membuat satu mutasi `penyesuaian_opname`. Tanpa penyetuju yang dikonfigurasi, penyesuaian tidak dapat diposting.
7. Rekomendasi kebutuhan/PO dapat dibuat berdasarkan stok akhir dan batas minimum, tetapi rekomendasi bukan transaksi stok.

## 5.9 Pembelian dan persediaan Tamanhati Store

1. AdminStore mengelola pembelian eksternal untuk kebutuhan Store (jalur pembelian Store tersendiri, bukan PO Gudang Umum yang harus disetujui SVP), penerimaan supplier, dan stok Store. Untuk membedakan pemilik transaksi, `PEMBELIANS.unit_bisnis_id` harus menunjuk unit yang membeli.
2. AdminStore mencatat kuantitas serta dokumen sumber, memeriksa, lalu mem-posting penerimaan. Posting menambah stok Store.
3. AdminStore mengelola pengeluaran ke karyawan dan transfer ke unit lain. Pengeluaran ke unit bisnis dicatat melalui `TRANSFER_STOKS`; bukan sebagai pengeluaran karyawan.
4. Perhitungan HPP Store harus menggunakan metode resmi Store yang berlaku. PRD ini hanya menetapkan bahwa HPP Store pada saat transfer menjadi nilai masuk GU; metode pembentukan HPP Store sendiri harus divalidasi terpisah sebelum implementasi costing Store.

## 5.10 Periode dan penutupan

- Periode stok dibuat per unit bisnis dan rentang tanggal.
- AdminGU meninjau kelengkapan penerimaan, pengeluaran, saldo harian, stok fisik, dan laporan sebelum menutup periode GU.
- Periode berstatus `ditutup` tidak dapat menerima posting atau edit tanggal mundur.
- Pembukaan kembali hanya melalui permission khusus, alasan wajib, dan audit log.
- Perubahan transaksi pada tanggal lama sebelum periode ditutup memicu perhitungan ulang saldo/HPP pada hari tersebut dan seluruh hari sesudahnya dalam urutan tanggal.

## 5.11 KWH

AdminGU memasukkan data pada modul KWH terpisah dari stok barang. Workbook menunjukkan pembacaan/tanggal, LWBP, selisih LWBP, WBP, selisih WBP, nominal, dan keterangan. Tarif dan formula selisih/nominal harus dipetakan ke sel/range Excel sebelum kalkulasi otomatis diaktifkan. Sebelum mapping disetujui, sistem hanya boleh menyimpan field sumber yang sudah jelas dan tidak boleh mengarang rumus atau tarif.


## 5.12 Diagram alur lintas-role (kontrak implementasi)

### A. PO Gudang Umum sampai barang diterima

```mermaid
flowchart TD
    A[AdminGU atau RecordingGU membuat PO GU] --> B{Tujuan PO?}
    B -->|Tamanhati Store| C[PO internal Store]
    B -->|Supplier eksternal| D[PO supplier - AdminGU saja]
    C --> E[SVP meninjau dan memberi catatan]
    D --> E
    E --> F{Keputusan SVP}
    F -->|Ditolak| G[PO ditolak dan terkunci]
    G --> H[Buat revisi sebagai PO baru bila diperlukan]
    F -->|Disetujui| I{Tujuan pemenuhan}
    I -->|Store| J[AdminStore menyiapkan dan mengirim]
    J --> K[Posting transfer: stok Store berkurang]
    K --> L[RecordingGU menerima fisik dan menyerahkan bukti]
    I -->|Supplier| M[Supplier mengirim ke GU]
    M --> N[RecordingGU memeriksa fisik dan menyerahkan bukti]
    L --> O[AdminGU membuat penerimaan draft tertaut PO/transfer]
    N --> O
    O --> P[AdminGU validasi dan posting penerimaan]
    P --> Q[Stok GU bertambah satu kali]
```

### B. Pengeluaran Gudang Umum

```mermaid
flowchart TD
    A[RecordingGU menyerahkan barang secara fisik] --> B[Bukti pengeluaran diserahkan ke AdminGU]
    B --> C[AdminGU input satu transaksi draft]
    C --> D[Sistem cek bukti duplikat, barang, penerima, qty, dan stok]
    D --> E{Valid?}
    E -->|Tidak| F[Perbaiki draft - stok belum berubah]
    F --> D
    E -->|Ya| G[AdminGU posting]
    G --> H[Satu mutasi stok keluar dan snapshot HPP harian]
    H --> I[Rekap seluruh divisi/area diperbarui]
    I --> J[RecordingGU hanya monitoring]
```

### C. Stok opname Gudang Umum

```mermaid
flowchart TD
    A[RecordingGU menghitung fisik] --> B[Serahkan hasil hitung dan waktu ke AdminGU]
    B --> C[AdminGU input qty fisik]
    C --> D[Sistem bandingkan dengan snapshot qty sistem]
    D --> E[AdminGU isi alasan selisih dan ajukan]
    E --> F[Approver dengan permission meninjau]
    F --> G{Disetujui?}
    G -->|Tidak| H[Tidak ada perubahan saldo]
    G -->|Ya| I[Sistem posting satu mutasi penyesuaian]
```

**Kontrak efek stok:** PO dan draft penerimaan/pengeluaran tidak mengubah saldo. Pengiriman transfer hanya mengurangi stok unit asal. Penerimaan GU yang tertaut transfer menambah stok GU. Pengeluaran GU yang diposting AdminGU mengurangi stok GU. Hasil opname mengubah stok hanya setelah persetujuan penyesuaian. Tidak ada efek stok hanya karena RecordingGU melakukan aktivitas fisik.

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

    UNIT_BISNIS ||--o{ PERMINTAAN_BARANGS : melayani
    DIVISI_PEMINTAS o|--o{ PERMINTAAN_BARANGS : mengajukan
    PERMINTAAN_BARANGS ||--|{ DETAIL_PERMINTAAN : berisi
    BARANGS ||--o{ DETAIL_PERMINTAAN : diminta

    UNIT_BISNIS ||--o{ PEMBELIANS : unit_pemesan
    SUPPLIERS o|--o{ PEMBELIANS : pemasok_eksternal
    UNIT_BISNIS o|--o{ PEMBELIANS : tujuan_internal_store
    PEMBELIANS ||--|{ DETAIL_PEMBELIANS : berisi
    BARANGS ||--o{ DETAIL_PEMBELIANS : dipesan
    PEMBELIANS o|--o{ PENERIMAANS : direalisasikan
    PEMBELIANS o|--o| TRANSFER_STOKS : dipenuhi
    TRANSFER_STOKS ||--o{ PENERIMAANS : diterima_di_GU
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
    DETAIL_PENERIMAANS o|--o{ HPP_HISTORIES : sumber_cost_vlookup
    UNIT_BISNIS ||--o{ PERIODE_STOK : memiliki

    UNIT_BISNIS ||--o{ KWH_RECORDS : mencatat
```

**Catatan desain:** `MUTASI_STOKS` adalah ledger pergerakan stok yang menjadi sumber jejak perubahan. `STOKS` adalah cache saldo terkini untuk pembacaan cepat. `SALDO_STOK_PERIODE` adalah snapshot. Ketiganya memiliki fungsi berbeda dan tidak boleh diedit manual sebagai tiga sumber saldo terpisah. Pada transfer Store→GU, `TRANSFER_STOKS` mengendalikan pengiriman; penerimaan GU yang tertaut menjadi satu-satunya pemicu mutasi masuk GU.

## 7.1 Keputusan desain master barang dan stok

Rancangan inti **tidak menggunakan tabel `BARANG_UNIT_BISNIS`**. Alasannya, kebutuhan yang telah ditetapkan adalah satu master barang global yang dapat dipakai oleh semua unit bisnis. Relasi unit dengan barang operasional dilakukan langsung melalui `STOKS`.

- `BARANGS`: identitas barang global (kode, nama, kategori, satuan).
- `STOKS`: saldo per kombinasi unit bisnis, barang, dan lokasi; menyimpan qty, nilai persediaan, HPP berjalan, serta batas minimum/maksimum bila diperlukan.
- `MUTASI_STOKS`: ledger seluruh pergerakan stok.
- `SALDO_STOK_PERIODE`: snapshot saldo per periode.

Dengan desain ini, barang yang sama cukup dibuat sekali. Contoh: barang `BRG001` dapat memiliki satu saldo pada Tamanhati Store dan saldo lain pada Gudang Umum Sukahati. HPP dan kuantitasnya tidak digabung.

Tabel `BARANG_UNIT_BISNIS` tidak dibutuhkan pada versi PRD ini dan tidak boleh ditambahkan tanpa requirement bisnis baru yang disetujui.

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
| kode_role | VARCHAR(40) UNIQUE | SUPERADMIN, SVP, ADMINSTORE, RECORDINGGU, ADMINGU |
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
| hpp_berjalan | DECIMAL(20,6) DEFAULT 0 | HPP harian/terakhir hasil kalkulasi GU |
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

## 8.4 Permintaan dan pengadaan

`PERMINTAAN_BARANGS` dan `DETAIL_PERMINTAAN` dipertahankan sebagai pencatatan permintaan/rekomendasi kebutuhan bila proses tersebut memang digunakan. Keduanya bukan transaksi stok dan tidak otomatis membuat PO atau mengubah saldo. Untuk MVP, pengisian dapat ditunda; pembuatan PO tetap dapat dilakukan langsung oleh role yang berwenang. Jangan membangun menu permintaan untuk divisi eksternal sebelum alur dan aktor pengajunya ditetapkan.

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
| id | BIGINT PK | ID PO |
| nomor_po | VARCHAR(60) UNIQUE | Nomor PO |
| unit_bisnis_id | BIGINT FK | Unit pemilik kebutuhan; GU untuk PO GU |
| tujuan_pembelian | ENUM('internal_store','external_supplier') | Tujuan PO |
| unit_tujuan_id | BIGINT FK NULL | Wajib untuk internal Store; NULL untuk supplier eksternal |
| supplier_id | BIGINT FK NULL | Wajib untuk supplier eksternal; NULL untuk internal Store |
| tanggal_po | DATE | Tanggal PO |
| sumber_permintaan_id | BIGINT FK NULL | Referensi permintaan/rekomendasi kebutuhan |
| status | ENUM('draft','diajukan','disetujui','ditolak','dipesan','sebagian_diterima','selesai','batal') | Status PO/pembelian; jalur status bergantung unit pemilik |
| catatan_pemohon | TEXT NULL | Alasan/catatan dari pembuat |
| catatan_keputusan | TEXT NULL | Catatan wajib SVP saat setuju/tolak |
| dibuat_oleh | BIGINT FK | User pembuat |
| disetujui_oleh | BIGINT FK NULL | User SVP penyetuju; kosong jika belum disetujui |
| disetujui_at | DATETIME NULL | Waktu keputusan |
| submitted_at | DATETIME NULL | Waktu diajukan |
| revisi_dari_id | BIGINT FK NULL | Referensi PO sebelumnya bila PO ini dibuat sebagai revisi dari PO yang ditolak |
| created_at, updated_at | TIMESTAMP | Waktu pembuatan dan pembaruan record |

Aturan penggunaan: tabel ini dipakai untuk PO Gudang Umum dan pembelian supplier Store. Jika `unit_bisnis_id` adalah Gudang Umum, `RECORDINGGU` hanya boleh membuat PO `internal_store`, `ADMINGU` boleh membuat `internal_store` maupun `external_supplier`, dan seluruh PO GU wajib melalui SVP. Jika `unit_bisnis_id` adalah Tamanhati Store, pembelian supplier dikelola `ADMINSTORE` dan tidak masuk persetujuan PO GU oleh SVP. Status `dipesan` digunakan untuk menandai pembelian Store yang sudah diteruskan ke supplier sesuai prosedur Store; persetujuan internal Store di luar cakupan PRD ini.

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
| nomor_penerimaan | VARCHAR(60) | Receive Number Excel / nomor penerimaan internal |
| unit_bisnis_id | BIGINT FK | Unit penerima |
| pembelian_id | BIGINT FK NULL | PO sumber |
| transfer_id | BIGINT FK NULL | Transfer Store yang dipenuhi; dipakai jika sumber internal Store |
| sumber_penerimaan | ENUM('supplier','transfer_store','lainnya') | Sumber barang masuk |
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

## 8.9 Transfer antarunit

### `TRANSFER_STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| nomor_transfer | VARCHAR(60) UNIQUE | Nomor transfer |
| unit_asal_id | BIGINT FK | Umumnya Tamanhati Store |
| unit_tujuan_id | BIGINT FK | Unit penerima |
| pembelian_id | BIGINT FK NULL | PO GU yang dipenuhi, bila transfer berasal dari PO internal |
| tanggal_transfer | DATETIME | Tanggal/waktu pengiriman fisik Store |
| status | ENUM('draft','disiapkan','dikirim','diterima_sebagian','diterima','batal') | Status transfer Store→GU |
| dikirim_oleh | BIGINT FK NULL | Petugas asal |
| diterima_oleh | BIGINT FK NULL | Petugas penerima fisik; pencatatan/penerimaan resmi GU dilakukan AdminGU |
| dikirim_at | DATETIME NULL | Waktu kirim |
| diterima_at | DATETIME NULL | Waktu terima |
| catatan | TEXT NULL | Catatan |
| UNIQUE(pembelian_id) | UNIQUE NULLABLE | Satu PO GU internal hanya memiliki satu dokumen transfer utama; penerimaan parsial dapat dicatat beberapa kali pada transfer tersebut |

### `DETAIL_TRANSFER_STOKS`
| Atribut | Tipe | Keterangan |
|---|---|---|
| id | BIGINT PK | ID |
| transfer_id | BIGINT FK | Header |
| barang_id | BIGINT FK | Barang |
| qty_dikirim | DECIMAL(18,4) | Qty kirim |
| qty_diterima | DECIMAL(18,4) NULL | Qty diterima |
| satuan_id | BIGINT FK | Satuan |
| hpp_asal_snapshot | DECIMAL(20,6) NULL | HPP Store pada waktu barang dikirim; sumber nilai masuk GU |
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
| Supplier / sumber transfer | `Supplier` / dokumen transfer | Pilih supplier atau referensi transfer Store |
| PO Number | `PO Number` | Referensi PO yang disetujui |
| Receive Number | `Receive Number` | Nomor penerimaan |
| Part Number | `Part Number` | Dipetakan ke kode barang master |
| Description1 | `Description1` | Deskripsi sumber |
| Qty Receipt | `Qty Receipt` | Qty pada dokumen sumber |
| Qty Real | `Qty Real` | Qty yang digunakan dalam formula stok |
| UM | `UM` | Satuan dari dokumen sumber |
| Cost | `Cost` | Cost sumber; transfer internal memakai snapshot HPP Store |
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
| Dashboard Global | Superadmin (konfigurasi) | Seluruh transaksi, stok, user | Read-only |
| Master Barang | AdminGU/Superadmin sesuai permission | `BARANGS`, `KATEGORI_BARANGS`, `SATUANS` | CRUD master |
| USER/Divisi/Area | AdminGU | `DIVISI_PEMINTAS` | CRUD master |
| PO GU | AdminGU / RecordingGU (batas tujuan berbeda) | `PEMBELIANS`, `DETAIL_PEMBELIANS` | Create/edit draft, submit, monitor |
| Persetujuan PO GU | SVP | `PEMBELIANS`, `ACTIVITY_LOGS` | Approve/reject + note |
| PO/pembelian Store | AdminStore | `PEMBELIANS` atau dokumen pembelian Store | CRUD sesuai status |
| Penerimaan GU | AdminGU (pencatat); RecordingGU (pelaksana fisik) | `PENERIMAANS`, `DETAIL_PENERIMAANS` | Create/edit draft, post oleh AdminGU |
| Penerimaan Store | AdminStore | `PENERIMAANS`, `DETAIL_PENERIMAANS` | Create/edit draft, post |
| Pengeluaran GU | AdminGU (pencatat); RecordingGU (pelaksana fisik) | `PENGELUARANS`, `DETAIL_PENGELUARANS` | Create/edit draft, post oleh AdminGU |
| Pengeluaran Store | AdminStore | `PENGELUARANS`, `DETAIL_PENGELUARANS` | Create/edit draft, post |
| Transfer Store→GU | AdminStore untuk kirim; AdminGU untuk penerimaan GU | `TRANSFER_STOKS`, `DETAIL_TRANSFER_STOKS`, penerimaan GU tertaut | Fulfillment dua tahap |
| Pengembalian GU | AdminGU input; RecordingGU memeriksa fisik | `PENGEMBALIANS`, `DETAIL_PENGEMBALIANS` | Draft; posting dikunci sampai kebijakan disahkan |
| Stok Opname GU | AdminGU input; RecordingGU menghitung fisik | `STOK_OPNAMES`, `DETAIL_STOK_OPNAME` | Input hasil, review, approval adjustment |
| Stok Opname Store | AdminStore | `STOK_OPNAMES`, `DETAIL_STOK_OPNAME` | Input dan review Store |
| Persediaan/HPP GU | Sistem dari transaksi AdminGU | `STOKS`, `MUTASI_STOKS`, `HPP_HISTORIES`, `SALDO_STOK_PERIODE` | Calculated/read-only |
| Rekap Pembelian/Pengeluaran | Sistem | Query dari detail transaksi posted | Report/read-only |
| KWH | AdminGU | `KWH_RECORDS` | Input + calculated fields setelah formula disahkan |
| Audit & Koreksi | Role dengan permission | `ACTIVITY_LOGS`, `MUTASI_STOKS` | Reversal/correction, bukan edit saldo langsung |

# 10. Aturan Teknis dan Integritas Data

1. Semua tabel transaksi memiliki foreign key dan indeks untuk `unit_bisnis_id`, tanggal, nomor dokumen, status, dan barang.
2. Gunakan DB transaction saat posting agar header, detail, mutasi, saldo cache, dan histori HPP tersimpan atomik.
3. `MUTASI_STOKS` adalah ledger kuantitas setiap sumber transaksi; `STOKS` adalah cache saldo terkini dan tidak boleh diedit langsung dari form; `SALDO_STOK_PERIODE` adalah snapshot periode. Untuk GU, nilai/HPP harian yang menjadi dasar valuasi disimpan pada `HPP_HISTORIES`; bila transaksi tanggal lampau berubah, sistem memperbarui snapshot nilai terdampak dengan versi kalkulasi baru dan audit trail.
4. Draft tidak mengubah stok. Posting penerimaan/pengeluaran/transfer atau penyesuaian opname yang disetujui menghasilkan mutasi sesuai arah dan sumbernya.
5. Mutasi berstatus posted tidak boleh dihapus permanen. Pembatalan/koreksi memakai reversal dan membuat jejak audit.
6. Simpan `created_by`, `updated_by`, `dicatat_oleh`, `posted_by`, `posted_at`, `pelaksana_fisik_id` bila relevan, serta sumber bukti.
7. Query transaksi dibatasi oleh role dan cakupan unit dari `USER_ROLES.unit_bisnis_id`. Tidak digunakan tabel `USER_UNIT_BISNIS`.
8. HPP dan nilai persediaan menggunakan DECIMAL, bukan FLOAT.
9. Detail pengeluaran menyimpan snapshot HPP harian yang dipakai; histori perhitungan per barang/tanggal disimpan pada `HPP_HISTORIES`. `MUTASI_STOKS` tetap mencatat kuantitas keluar/masuk yang bersumber dari transaksi posted.
10. Periode ditutup tidak boleh diedit; pembukaan kembali memerlukan permission khusus, alasan, dan audit log.
11. `BARANGS.kode_barang` unik secara global; transaksi hanya memilih barang aktif.
12. Kombinasi `unit_bisnis_id + barang_id + lokasi_penyimpanan_id` harus unik. Pada MySQL, strategi unique key untuk lokasi NULL harus dirancang agar tidak membuat saldo ganda.
13. `DIVISI_PEMINTAS` dipilih sesuai flag `dapat_mengajukan` atau `dapat_menerima`.
14. `DETAIL_PENGELUARANS.divisi_peminta_id` wajib diisi jika barang dikeluarkan untuk bagian/area internal; pengecualian memerlukan alasan.
15. Posting pengeluaran mengunci saldo dan memeriksa saldo setelah agregasi transaksi tanggal terkait; stok negatif ditolak.
16. Satu bukti sumber tidak boleh dicatat dua kali. Gunakan kombinasi nomor bukti, tanggal, unit, dan penerima/barang untuk peringatan duplikasi; nomor dokumen internal wajib unik.
17. Transfer Store→GU menyimpan HPP Store pada waktu kirim dan menggunakannya sebagai nilai masuk GU. Mutasi keluar Store dan mutasi masuk GU terjadi pada tahap berbeda, masing-masing tepat satu kali.
18. Untuk PO GU, `internal_store` wajib memiliki `unit_tujuan_id` dan mengosongkan `supplier_id`; `external_supplier` wajib memiliki `supplier_id` dan mengosongkan `unit_tujuan_id`.
19. RecordingGU hanya dapat membuat PO GU ke `internal_store`; AdminGU boleh membuat kedua jenis PO.
20. SVP harus merupakan approver untuk seluruh PO GU. Catatan keputusan wajib ada untuk status disetujui maupun ditolak.
21. `PENERIMAANS` dengan `sumber_penerimaan='transfer_store'` wajib menautkan `transfer_id`; unit tujuan pada transfer harus sama dengan `PENERIMAANS.unit_bisnis_id`. `sumber_penerimaan='supplier'` wajib memiliki PO dan supplier yang sesuai. Sumber `lainnya` hanya aktif dengan permission khusus.
22. `PENERIMAANS` untuk transfer GU harus tertaut dengan `TRANSFER_STOKS`; satu transfer tidak boleh mem-posting penerimaan GU dua kali untuk qty yang sama. Penerimaan parsial hanya boleh menambah qty yang belum pernah diterima, dan akumulasi qty diterima tidak boleh melebihi qty dikirim.
23. Transfer yang merujuk PO harus memiliki `unit_asal_id` Tamanhati Store dan `unit_tujuan_id` Gudang Umum; `PEMBELIANS.unit_tujuan_id` harus sama dengan tujuan transfer.
24. Penerimaan/pengeluaran GU hanya dapat dibuat dan diposting oleh AdminGU. Penerimaan/pengeluaran Store hanya dapat dibuat dan diposting oleh AdminStore.
25. Rekap merupakan query dari transaksi posted dan tidak disimpan ulang sebagai data transaksi.
26. HPP GU mengikuti daily bucket formula pada Bagian 6; jangan menerapkan moving average intraday.
27. Data KWH tidak boleh menghitung nominal menggunakan tarif atau formula yang belum diverifikasi terhadap workbook.

# 11. Kebutuhan Fungsional Utama

- **FR-01** Sistem menyediakan login dan pembatasan akses berbasis role serta unit bisnis.
- **FR-02** Superadmin mengelola unit bisnis, user, role, permission, konfigurasi, dan audit.
- **FR-03** Master barang global dipakai lintas unit; saldo dan HPP tetap terpisah per unit/lokasi.
- **FR-04** AdminStore mengelola pembelian, penerimaan, persediaan, transfer keluar ke GU, pengeluaran, opname, dan laporan Store.
- **FR-05** AdminGU menjadi satu-satunya pencatat dan poster transaksi workbook Gudang Umum.
- **FR-06** RecordingGU menjalankan aktivitas fisik, menyerahkan bukti/hasil hitung ke AdminGU, memantau status, dan hanya dapat membuat PO GU ke Tamanhati Store.
- **FR-07** AdminGU dapat membuat PO GU ke Tamanhati Store atau supplier eksternal.
- **FR-08** Semua PO GU wajib melalui persetujuan SVP; note wajib untuk persetujuan dan penolakan.
- **FR-09** Sistem membedakan pembuat/pencatat sistem dengan pelaksana fisik.
- **FR-10** AdminGU dapat menginput seluruh data sumber pada MASTER BARANG, DATA USER, worksheet harian, dan KWH.
- **FR-11** Penerimaan posted menambah stok satu kali; pengeluaran posted mengurangi stok satu kali.
- **FR-12** Sistem menghasilkan kalkulasi stok/HPP harian sesuai formula Excel, termasuk perilaku SUMIFS/VLOOKUP baris pertama.
- **FR-13** Saldo akhir suatu tanggal menjadi saldo awal tanggal berikutnya.
- **FR-14** Koreksi tanggal lampau melakukan recalculation ke tanggal berikutnya dan mencatat audit trail.
- **FR-15** AdminGU memperoleh rekap pembelian, rekap pengeluaran seluruh divisi/area, persediaan, HPP, selisih fisik, dan ekspor.
- **FR-16** Laporan produksi menggunakan filter `kategori_penggunaan` dari transaksi pengeluaran yang sama, setelah kamus kategori disahkan.
- **FR-17** Sistem mendukung stok opname dengan pemisahan pelaksana hitung fisik dan pencatat hasil.
- **FR-18** Penyesuaian stok hasil opname harus mendapat persetujuan role dengan permission khusus sebelum mem-posting mutasi.
- **FR-19** Sistem melarang stok negatif, termasuk ketika terdapat posting bersamaan.
- **FR-20** Sistem menyimpan bukti sumber dan memperingatkan duplikasi dokumen.
- **FR-21** Transfer Store→GU menyimpan HPP Store snapshot dan mencegah double posting penerimaan.
- **FR-22** Modul pengembalian barang sisa tersedia sebagai pencatatan draft sampai kebijakan valuasi disahkan.
- **FR-23** Modul KWH menyimpan data sumber dan mengaktifkan kalkulasi otomatis hanya setelah rumus/tarif diverifikasi.
- **FR-24** Periode dapat ditutup dan hanya dapat dibuka kembali melalui permission dan audit khusus.

## 11.1 Kriteria penerimaan / acceptance criteria

1. User RecordingGU tidak melihat atau tidak dapat mengakses endpoint create/edit/post penerimaan, pengeluaran, pengembalian, atau stok opname GU.
2. User AdminGU dapat membuat dan mem-posting semua transaksi GU yang menggantikan input workbook.
3. User RecordingGU dapat membuat PO internal Store tetapi sistem menolak PO supplier eksternal dari role tersebut.
4. User AdminGU dapat membuat PO internal Store dan supplier eksternal; setiap PO masuk ke antrean SVP.
5. SVP tidak dapat menyetujui/menolak tanpa catatan keputusan.
6. Draft penerimaan/pengeluaran tidak mengubah saldo; setelah posting hanya terbentuk satu mutasi per detail sumber.
7. Bukti pengeluaran yang sudah pernah diinput memberi peringatan duplikasi saat AdminGU mencoba memasukkan ulang.
8. Stok awal hari D+1 otomatis sama dengan stok akhir hari D.
9. Seluruh pengeluaran pada tanggal yang sama memakai HPP harian yang sama sesuai formula Excel.
10. Untuk kode barang dengan lebih dari satu Cost pada satu hari, hasil website menggunakan Cost dari baris pertama sesuai urutan sumber dan menampilkan peringatan.
11. Koreksi transaksi tanggal lama dalam periode terbuka menghitung ulang seluruh tanggal setelahnya.
12. Rekap per divisi/area dan per barang berasal dari satu sumber transaksi; tidak ada tabel input rekap terpisah.
13. Pengiriman Store mengurangi stok Store sekali; posting penerimaan GU menambah stok GU sekali; tidak ada mutasi inbound ganda.
14. Stok negatif ditolak meskipun ada dua transaksi pengeluaran yang diposting bersamaan.
15. Hasil opname tidak mengubah stok sebelum ada persetujuan penyesuaian.

# 12. Keputusan Produk, Asumsi, dan Release Gates

## 12.1 Keputusan yang menjadi baseline v0.7

1. Semua pencatatan yang sekarang dilakukan pada workbook Gudang Umum dikerjakan di aplikasi oleh AdminGU.
2. RecordingGU adalah pelaksana aktivitas fisik dan sumber bukti/hasil hitung, bukan pencatat transaksi stok GU di aplikasi.
3. AdminGU dan RecordingGU sama-sama dapat membuat PO GU; RecordingGU hanya boleh memilih Tamanhati Store, sedangkan AdminGU boleh memilih Tamanhati Store atau supplier eksternal.
4. Seluruh PO GU wajib disetujui SVP dengan catatan keputusan. Superadmin bukan approver default.
5. `DATA USER` dimodelkan sebagai master divisi/bagian/area/penerima, bukan user login.
6. `JENIS BARANG` adalah kategori barang. Kategori penggunaan seperti produksi/teknisi adalah konsep terpisah dan field aplikasi tambahan.
7. Stok negatif dilarang.
8. HPP GU mengikuti daily bucket dan formula `SUMIFS + VLOOKUP` workbook, termasuk Cost dari baris pertama yang cocok.
9. `Qty Real` menambah stok; `Qty Return` disimpan dan tidak dikurangkan lagi pada formula workbook saat ini.
10. HPP transfer Store→GU memakai HPP Store pada waktu pengiriman.
11. Rekap pembelian dan pengeluaran adalah laporan/query dari transaksi posted, bukan transaksi input manual.
12. Modul KWH tetap dipertahankan terpisah dari stok barang.

## 12.2 Release gates / keputusan yang wajib ditandatangani sebelum fitur terkait aktif

| Gate | Topik | Rekomendasi produk | Status implementasi |
|---|---|---|---|
| RG-01 | Kategori penggunaan produksi/teknisi | Pakai field `kategori_penggunaan` terpisah dari `jenis_barang`; pemetaan dibuat dari bukti, bukan tebakan | Laporan produksi belum aktif sampai kamus nilai disetujui |
| RG-02 | Retur barang sisa dari divisi | Barang layak kembali dengan HPP issue asal; barang rusak/karantina tidak tersedia | Boleh input draft; stock posting dikunci sampai disetujui |
| RG-03 | Persetujuan penyesuaian opname | Tetapkan role approver yang berhak memberi permission `opname.adjust.approve` | Posting adjustment dikunci sampai approver dikonfigurasi |
| RG-04 | HPP Store | Konfirmasi formula/metode HPP Store yang menjadi sumber HPP snapshot transfer | Transfer GU boleh dikembangkan setelah HPP sumber Store tersedia dan tervalidasi |
| RG-05 | KWH | Mapping alamat sel, tarif, formula selisih, dan nominal dari sheet KWH | Simpan input yang terpetakan; kalkulasi otomatis menunggu verifikasi |
| RG-06 | Penerimaan tanpa PO | Default ditolak; bila dibutuhkan, definisikan role/izin, alasan, dan batas penggunaan | Disabled by default |

## 12.3 Hal yang tidak boleh diputuskan developer sendiri

- Mengalihkan input transaksi GU dari AdminGU ke RecordingGU.
- Mengizinkan RecordingGU membuat PO eksternal.
- Menghapus persetujuan SVP pada PO GU.
- Mengubah formula HPP GU menjadi moving average intraday atau `SUM(qty × cost)` per baris.
- Mengurangkan `Qty Return` dari `Qty Real` tanpa keputusan bisnis baru.
- Membuat kategori penggunaan dengan memanfaatkan `JENIS BARANG`.
- Mem-posting retur atau penyesuaian opname tanpa kebijakan/approver yang disetujui.
- Menganggap semua pembelian Store harus melalui SVP karena aturan SVP yang ada berlaku pada PO Gudang Umum.

# 13. Tahapan Implementasi yang Disarankan

**Tahap 0 — Validasi proses dan data**
- Sahkan matriks role dan alur bukti fisik→input AdminGU.
- Uji formula HPP pada sampel beberapa tanggal, termasuk barang dengan beberapa Cost pada hari yang sama.
- Sahkan kamus `kategori_penggunaan`, aturan retur, approver opname, dan sumber HPP Store.
- Mapping sheet KWH.

**Tahap 1 — Fondasi aplikasi**
- Login, unit bisnis, users, roles, permissions, `USER_ROLES`.
- Master barang/kategori/satuan/supplier/divisi/lokasi.
- Audit log dan penomoran dokumen.

**Tahap 2 — Engine persediaan GU**
- Saldo awal, penerimaan, pengeluaran, ledger mutasi, kalkulasi harian HPP, carry-forward, kartu stok.
- Penerapan larangan stok negatif dan DB locking.

**Tahap 3 — PO dan integrasi Store→GU**
- PO GU, persetujuan SVP, proses pemenuhan AdminStore, transfer, receipt GU.
- HPP snapshot transfer dan pencegahan double posting.

**Tahap 4 — AdminGU workbook replacement**
- Lembar Kerja Harian, stok fisik, rekap pembelian, rekap pengeluaran per barang/divisi, laporan dan ekspor.
- KWH setelah formula disahkan.

**Tahap 5 — Fitur lanjutan dan go-live**
- Pengembalian barang, persetujuan penyesuaian opname, rekonsiliasi, migrasi data historis, UAT, dan cutover.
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
| Draft | Ya, oleh owner transaksi | Tidak | Simpan, validasi, submit/post |
| Diajukan (PO) | Tidak oleh pembuat | Tidak | SVP approve/reject |
| Disetujui (PO) | Tidak untuk field utama | Tidak | Fulfillment oleh pihak tujuan |
| Ditolak (PO) | Tidak; record final | Tidak | Gunakan `Buat Revisi` untuk menghasilkan PO draft baru yang mereferensikan PO sebelumnya melalui `revisi_dari_id` |
| Posted (transaksi stok) | Tidak; koreksi via reversal | Ya, satu kali | Lihat detail/kartu stok |
| Reversed | Tidak | Efek posting dibalik melalui mutasi reversal | Buat transaksi pengganti bila diperlukan |
| Periode ditutup | Tidak | Tidak ada posting tanggal tersebut | Reopen berizin dan beralasan |

## 14.3 Aturan tampilan berdasarkan role

- AdminGU melihat seluruh transaksi GU, seluruh bagian/area penerima, dan seluruh rekap.
- RecordingGU melihat monitoring operasional GU dan status PO, tetapi tidak melihat tombol CRUD transaksi stok GU.
- AdminStore hanya mengelola data operasional Store serta PO internal GU yang harus dipenuhi.
- SVP hanya melihat PO GU dalam lingkup persetujuan dan laporan ringkas yang diizinkan.
- Superadmin memiliki akses konfigurasi/audit/global read sesuai permission; tidak otomatis dapat mem-posting atau menyetujui PO.

---

**Catatan akhir v0.7:** Revisi ini mengunci ownership data GU pada AdminGU, memisahkan pelaksana fisik RecordingGU dari pencatat sistem, menetapkan batas PO per role, memperjelas satu-satunya pemicu mutasi stok adalah posting dokumen yang sah, dan menyatukan HPP ke kalkulasi harian sesuai workbook. Item pada RG-01 sampai RG-06 adalah keputusan pemilik proses yang harus disahkan sebelum fitur terkait diaktifkan.
