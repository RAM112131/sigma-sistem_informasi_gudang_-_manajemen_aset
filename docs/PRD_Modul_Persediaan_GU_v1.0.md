# PRD ADDENDUM — MODUL PERSEDIAAN GUDANG UMUM

**Versi:** 1.0  
**Status:** Rancangan produk untuk validasi pemilik proses  
**Dokumen induk:** `PRD_WMS_Gudang_Multi_Unit_Bisnis_v0.9.md`  
**Sumber proses:** `docs/10-OKTOBER.GU 26.xlsx`

**Addendum terkait:** `PRD_Rekap_Laporan_GU_v1.0.md`

> Addendum ini merinci rancangan menu, workflow, laporan, dan aturan persediaan Gudang Umum (GU). Dokumen ini tidak mengubah PRD v0.9 secara otomatis. Jika disetujui, keputusan pada addendum ini menjadi revisi terkontrol untuk bagian menu AdminGU, transaksi persediaan, formula HPP, rekap, stok opname, dan penutupan periode. Keputusan yang belum disahkan ditandai **release gate**.
>
> Rancangan lengkap navigasi dan logika Rekap & Laporan mengikuti addendum terkait. Jika ada perbedaan, addendum Rekap & Laporan menjadi acuan untuk area tersebut; aturan ledger, saldo, dan HPP pada dokumen ini tetap menjadi acuan persediaan.

---

## 1. Tujuan dan hasil produk

Modul Persediaan menggantikan pekerjaan AdminGU yang saat ini tersebar di sheet harian, rekap pengeluaran, rekap pembelian, master barang, data pemakai, dan blok kontrol Excel.

Hasil yang harus dicapai:

1. AdminGU mencatat satu kejadian fisik satu kali; stok bergerak hanya dari transaksi yang diposting.
2. Sistem menghasilkan saldo, HPP, nilai transaksi, dan seluruh rekap dari satu ledger persediaan.
3. Pengguna dapat menelusuri setiap angka rekap kembali ke dokumen dan baris transaksi asal.
4. Saldo GU terpisah dari Store; laporan tidak mencampur unit.
5. Tanggal efektif transaksi menjadi acuan; nomor tab Excel tidak menentukan tanggal.
6. Koreksi, rekalkulasi, opname, dan tutup periode meninggalkan jejak audit.

### 1.1 Prinsip desain

- **Satu sumber data:** dokumen transaksi posted dan ledger adalah sumber saldo; laporan tidak memiliki input transaksi duplikat.
- **Input vs hasil hitung:** AdminGU menginput data sumber. Qty tersedia, HPP, nilai, saldo akhir, total rekap, dan selisih dihitung sistem.
- **Tanggal eksplisit:** tanggal efektif disimpan pada dokumen; `created_at`/`posted_at` menyimpan waktu pencatatan dan posting.
- **Per unit:** persediaan unik berdasarkan `(unit_bisnis_id, barang_id)`. Master barang global tidak menggabungkan saldo unit.
- **Role:** AdminGU pemilik pencatatan sistem GU; RecordingGU pelaksana fisik/penyedia bukti dan monitoring sesuai PRD induk.
- **Tidak ada PR/PO WMS:** referensi PR/PO perusahaan boleh disimpan, tetapi tidak ada pembuatan atau workflow approval PR/PO di modul ini.
- **Keluaran nyaman dipakai:** matrix rekap tersedia untuk pencocokan dengan Excel, sementara tabel dokumen dan kartu stok tetap dapat dipakai pada layar ponsel.

---

## 2. Arsitektur menu Persediaan

Menu berikut adalah rancangan navigasi AdminGU. KWH bukan ledger persediaan, tetapi kebutuhan laporannya dicakup sebagai modul utilitas terpisah pada addendum Rekap & Laporan.

```text
ADMINISTRASI
├── Periode & Tutup Buku
├── Pengguna & Hak Akses
│   ├── Pengguna
│   └── Hak Akses
├── Persetujuan*
├── Log Aktivitas
└── Pengaturan Format Cetak/Export*

GUDANG UMUM
├── Dashboard Persediaan
├── Transaksi
│   ├── Saldo Awal
│   ├── Penerimaan Barang
│   ├── Pengeluaran Barang
│   ├── Pengembalian dari Area
│   ├── Retur ke Supplier
│   └── Koreksi & Reversal
├── Persediaan
│   ├── Stok Saat Ini
│   ├── Kartu Stok
│   ├── HPP Harian
│   ├── Stok Opname
├── Rekap & Laporan
│   ├── Rekap Pengeluaran*
│   ├── Rekap Pembelian
│   ├── Rekap Supplier/Mitra*
│   ├── Kontrol Total Persediaan*
│   ├── Kontrol Fisik/Opname*
│   ├── Rekap Persediaan & HPP Harian*
│   ├── Rekap per Area/Pemakai
│   ├── Rekap Stok Minimum
│   ├── Rekap KWH*
│   ├── Rekap Hasil Opname
│   └── Pusat Ekspor*
└── Master Data
    ├── Barang, Kategori & Satuan
    ├── Area/Pemakai
    ├── Supplier
    └── Lokasi/Rak
```

`*` Item memiliki halaman menu aktif, tetapi data, formula, atau workflow utama masih menunggu implementasi dan/atau release gate terkait. Halaman menu menjelaskan batasannya dan tidak mengalihkan pengguna ke fitur lain. Persetujuan opname yang sudah ada tetap dapat dilakukan melalui alur Stok Opname; halaman Persetujuan belum menjadi antrean gabungan. Peta menu dan status kesiapan laporan diatur di `PRD_Rekap_Laporan_GU_v1.0.md`.

### 2.1 Definisi halaman dan tindakan

| Menu | Tujuan dan isi | Tindakan utama | Sumber Excel |
|---|---|---|---|
| Periode & Tutup Buku | Periode aktif, kelengkapan transaksi, masalah saldo/rekalkulasi, opname terbuka, dan snapshot penutupan per unit | Buka, validasi, tutup, atau reopen dengan alasan | Carry-forward antar-sheet dan kontrol saldo |
| Pengguna | Akun, status, role, dan penugasan unit sesuai permission | Buat/perbarui akun dan akses unit | `DATA USER` hanya sumber referensi pemakai; bukan akun login |
| Hak Akses | Role dan permission yang dapat diberikan melalui halaman administrasi | Kelola permission sesuai invariant Super Admin | Tidak ada |
| Persetujuan* | Halaman menu untuk antrean gabungan opname, koreksi, dan retur; setiap item menampilkan unit, pemohon, dampak, status, dan sumber | Setujui/tolak dengan alasan setelah workflow serta permission disahkan | Kolom `FISIK`/`Selisih` dan transaksi terkait |
| Log Aktivitas | Riwayat perubahan/akses yang tersedia untuk akun berpermission | Cari, filter, dan buka konteks aktivitas | Audit digital |
| Pengaturan Format Cetak/Export* | Halaman menu untuk profil presentasi PDF/Excel yang terversi; tidak mengubah data laporan | Preview, aktifkan, atau nonaktifkan profil setelah permission disahkan | Struktur arsip workbook |
| Dashboard Persediaan | Ringkasan stok, nilai persediaan, penerimaan/pengeluaran hari ini, stok di bawah minimum, draft yang belum diposting, serta periode yang perlu ditutup | Buka tugas, telusuri angka ke transaksi | Ringkasan sheet harian dan rekap |
| Saldo Awal | Memulai saldo GU untuk tanggal cutover/periode; per barang qty, HPP/nilai, sumber dan bukti | Input, impor melalui staging, validasi, posting satu kali | Blok `STOCK AWAL` |
| Penerimaan Barang | Daftar dan detail penerimaan supplier, Store, atau sumber lain; qty dokumen, qty aktual/diterima, biaya, referensi dan selisih | Buat/edit draft, validasi, posting, lihat dokumen | Blok `PEMBELIAN` dan metadata penerimaan |
| Pengeluaran Barang | Pengeluaran ke area/pemakai; satu dokumen dapat memiliki banyak barang | Buat/edit draft, validasi saldo, posting, cetak bukti | Blok `PENGELUARAN HARIAN BARANG GUDANG UMUM` |
| Pengembalian dari Area | Barang sisa yang secara fisik kembali dari penerima, dengan kondisi dan referensi pengeluaran asal | Buat draft, periksa, posting sesuai kebijakan | Data pengembalian belum memiliki tabel/formula lengkap di workbook |
| Retur ke Supplier | Barang yang sudah diterima GU tetapi kemudian dikembalikan kepada supplier | Buat dari penerimaan asal, validasi qty, posting sesuai kebijakan | Kolom `Qty Return`; definisi dan pemakaiannya belum terverifikasi |
| Koreksi & Reversal | Koreksi dokumen posted melalui pembalikan dan dokumen pengganti; menyertakan alasan | Ajukan/eksekusi sesuai permission, lihat riwayat | Kebutuhan audit digital |
| Stok Saat Ini | Qty, HPP, nilai, minimum, status dan lokasi/rak utama per barang GU | Cari/filter/ekspor; tidak mengedit saldo langsung | Saldo akhir harian |
| Kartu Stok | Riwayat saldo awal, masuk, keluar, retur/adjustment, saldo setelah mutasi dan referensi sumber | Filter tanggal, buka dokumen sumber, ekspor | Jejak lintas sheet harian |
| HPP Harian | HPP per barang/tanggal beserta komponen pembentuknya dan versi kalkulasi | Lihat rincian, tandai anomali, jalankan ulang dengan permission | Blok `HARGA RATAAN` |
| Stok Opname | Header opname, snapshot saldo buku, qty fisik, selisih, petugas hitung, pencatat, pemeriksa dan keputusan adjustment | Buat, catat hasil, review, setujui/tolak, posting adjustment | Kolom `FISIK` dan `Selisih` |
| Rekap Pengeluaran* | Matrix barang × tanggal berisi qty, HPP/harga dan nilai; total per barang dan tanggal | Filter, drill-down ke pengeluaran, ekspor | Sheet `REKAP PENGELUARAN` |
| Rekap Pembelian | Matrix barang × tanggal berisi qty diterima, biaya representatif, nilai penerimaan; rincian supplier/sumber tersedia | Filter, drill-down ke penerimaan, ekspor | Sheet `REKAP PEMBELIAN` |
| Rekap Persediaan & HPP Harian* | Qty/nilai awal, masuk, tersedia, keluar, akhir, HPP dan hasil fisik per barang/tanggal; satu laporan rentang tanggal | Filter dan buka rincian kalkulasi/versi HPP | Blok stok harian `P:AD` atau padanan kolom pada sheet |
| Rekap per Area / Pemakai | Qty/nilai pengeluaran menurut area, barang, tanggal, dan kategori penggunaan bila sudah disetujui | Filter, drill-down, ekspor | Kolom `USER`, `KETERANGAN`, rekap pengeluaran |
| Rekap Hasil Opname | Daftar selisih fisik vs buku, nilai selisih, status review dan adjustment | Filter status, buka dokumen opname | Kolom `FISIK`, `Selisih` |
| Kontrol Total Persediaan* | Kontrol total sistem terhadap saldo/nilai pembanding yang dimasukkan sebagai data kontrol terpisah | Catat angka pembanding, jelaskan varians, tandai selesai | Baris total/kontrol di sheet harian |
| Kontrol Fisik / Opname* | Monitor sesi hitung, SKU belum dihitung, selisih belum direview dan tindak lanjut | Filter sesi/status, buka bukti dan tindak lanjut | Kolom `FISIK`, `Selisih` |
| Rekap Supplier / Mitra* | Tabel nilai tercatat, nilai pembanding dan selisih per entitas, hanya setelah definisi bisnis tervalidasi | Rekonsiliasi, beri status dan alasan varians | Blok `CU607:DY614` dan blok tambahan |
| Rekap Stok Minimum | Barang di bawah minimum, stok, dan gap indikatif per unit; bukan rekomendasi pengadaan final | Filter, telusuri stok, ekspor | Minimum unit dan saldo aktif |
| Rekap KWH* | Rekap pembacaan LWBP/WBP, pemakaian, tarif dan komponen tagihan setelah rule utilitas disahkan | Verifikasi bacaan, filter meter/periode, ekspor | Sheet `KWH ` |
| Pusat Ekspor* | Pilihan laporan/format terpusat dengan parameter dan provenance | Pratinjau, buat, dan unduh file | Struktur arsip workbook |
| Master Data | Barang global, kategori, satuan, supplier, area/pemakai, lokasi/rak; akses stok GU dikelola sesuai permission | CRUD sesuai permission, aktivasi akses unit | `MASTER BARANG`, `DATA USER`, metadata supplier |

### 2.2 Pengalaman rekap

- Rekap Pengeluaran dan Rekap Pembelian wajib tersedia sebagai menu langsung, bukan hanya tautan tersembunyi dari dashboard.
- Tampilan matrix memakai kolom harian untuk rentang yang dipilih, total per barang dan tanggal, serta filter barang/kategori/area/supplier/sumber/status. Ringkasan mingguan/bulanan tambahan memerlukan keputusan desain pada addendum Rekap & Laporan.
- Klik angka membuka daftar detail transaksi penyusunnya. Nilai rekap harus sama dengan jumlah baris sumber yang tampil pada drill-down.
- Kolom identitas barang tetap terlihat saat matrix digeser. Pada ponsel, pengguna dapat memakai tampilan ringkas per barang/per tanggal; tidak diwajibkan menampilkan matrix 31 hari penuh sekaligus.
- Ekspor Excel/PDF mengikuti filter yang sedang dipakai dan menyertakan unit, rentang tanggal, waktu ekspor, serta total.
- Matrix adalah representasi laporan. Database tidak menyimpan tanggal sebagai kolom dan tidak membatasi transaksi menjadi satu baris per barang per hari.

---

## 3. Alur operasional dan status

### 3.1 Status dokumen

| Status | Dapat diubah | Dampak ke stok | Perilaku |
|---|---|---|---|
| Draft | Ya oleh pemilik transaksi | Tidak | Dapat disimpan dan dilengkapi |
| Posted | Tidak diedit langsung | Ya, satu kali | Koreksi melalui reversal/dokumen pengganti |
| Reversed | Tidak | Mutasi asal dibalik oleh mutasi reversal | Dokumen dan jejak asal tetap tersedia |
| Periode ditutup | Tidak ada transaksi efektif baru pada tanggal tertutup | Tidak | Reopen harus berizin, beralasan, dan diaudit |

Validasi dapat dijalankan pada draft tanpa mengubah status atau saldo. Posting harus idempotent: pengiriman ulang aksi tidak boleh menghasilkan mutasi kedua.

### 3.2 Saldo awal

1. Saldo awal dicatat per unit bisnis dan barang aktif di unit tersebut, pada satu tanggal efektif cutover.
2. Data mencakup qty dan salah satu dari HPP awal/nilai awal; nilai yang lain dihitung atau divalidasi agar `nilai awal = qty awal × HPP awal`.
3. Satu barang hanya dapat menerima saldo awal satu kali per unit/cutover. Koreksi saldo awal posted dilakukan melalui reversal atau adjustment, bukan input ulang.
4. Impor dilakukan melalui staging: sistem menunjukkan kode tidak dikenal, duplikat, satuan berbeda, nilai kosong, dan dampak saldo sebelum posting.
5. Impor tidak menimpa kategori, satuan, harga default global, atau minimum stok global barang.

### 3.3 Penerimaan

1. AdminGU memilih tanggal efektif, sumber (`supplier`, `store`, `lainnya`), pihak sumber, referensi bukti, dan detail barang.
2. Untuk penerimaan Store, dokumen GU dapat ditautkan ke pengeluaran Store. Stok Store berkurang saat pengeluaran Store diposting; stok GU bertambah saat penerimaan GU diposting. Keduanya kejadian yang berbeda dan tidak boleh menggandakan saldo.
3. Detail menyimpan kuantitas pada dokumen sumber, kuantitas fisik, kuantitas yang diterima masuk stok, satuan sumber, biaya, nilai netto, catatan kondisi/selisih, dan bukti bila tersedia.
4. Hanya kuantitas yang disetujui masuk persediaan yang menambah ledger GU. Penerimaan parsial hanya mem-posting kuantitas yang benar-benar diterima; sisa referensi Store tidak dianggap sudah diterima.
5. Penerimaan supplier memerlukan identitas supplier aktual. Nomor PR/PO bersifat referensi eksternal, bukan syarat workflow WMS.
6. Posting membuat mutasi masuk satu kali dan meminta kalkulasi ulang HPP untuk tanggal dan tanggal sesudahnya yang terdampak.
7. Sistem memperingatkan duplikasi nomor bukti pada unit dan sumber. Peringatan diperkuat dengan tanggal, barang, kuantitas, dan pihak sumber.

### 3.4 Pengeluaran

1. AdminGU membuat satu dokumen untuk bukti serah-terima yang sama; satu dokumen dapat memuat beberapa barang.
2. Detail mencatat barang, qty, area/pemakai, keterangan, dan referensi bukti. Akun AdminGU dicatat sebagai pencatat; petugas fisik disimpan terpisah bila diketahui.
3. Sistem menampilkan HPP harian hasil kalkulasi dan nilai `qty × HPP`. Pengguna tidak menginput harga/HPP manual.
4. Posting dilarang jika saldo akhir agregat pada tanggal efektif menjadi negatif, periode tertutup, barang tidak aktif pada unit, atau bukti duplikat terkonfirmasi.
5. Posting mengurangi saldo satu kali dan menyimpan snapshot HPP yang digunakan pada detail.
6. Kategori penggunaan (produksi/teknisi/operasional/lainnya) tidak disamakan dengan kategori barang dan hanya diwajibkan setelah kamusnya disahkan.

### 3.5 Pengembalian dan koreksi

- Pengembalian dari area harus merujuk dokumen pengeluaran asal, menyimpan qty dan kondisi barang (layak, rusak, karantina), serta tidak boleh melebihi sisa qty yang dapat dikembalikan.
- Retur ke supplier harus merujuk penerimaan asal dan memisahkan barang yang ditolak sebelum masuk stok dari barang yang sudah sempat diposting.
- Barang rusak/karantina tidak tersedia untuk pengeluaran normal.
- Nilai pengembalian dari area direkomendasikan memakai HPP pada pengeluaran asal. Retur ke supplier memakai nilai sumber penerimaan sesuai ketentuan akuntansi yang disahkan.
- Sampai kebijakan valuasi retur disahkan, menu dapat menampung draft/bukti tetapi posting yang mengubah nilai stok tetap dikunci.
- Dokumen posted tidak dihapus dan tidak diedit langsung. Reversal mencatat siapa, kapan, alasan, dokumen asal dan mutasi lawan.

---

## 4. Aturan saldo dan HPP harian

### 4.1 Dimensi dan ledger

1. Saldo operasional adalah satu baris per `(unit_bisnis_id, barang_id)` pada `STOKS`; satuan, identitas barang, dan scope unit mengikuti PRD induk.
2. Lokasi/rak pada rancangan ini adalah **lokasi utama barang**, bukan dimensi saldo terpisah. Perpindahan rak tidak mengubah qty/nilai total barang. Saldo per lokasi baru dibuat jika pemilik proses mengonfirmasi bahwa Excel dan kegiatan fisik memang membutuhkan saldo/bin terpisah.
3. `MUTASI_STOKS` adalah jejak pergerakan yang tidak dihapus; `STOKS` adalah saldo terkini untuk pembacaan cepat; `HPP_HISTORIES` adalah hasil kalkulasi per barang/unit/tanggal; `SALDO_STOK_PERIODE` adalah snapshot saat tutup periode.
4. Setiap posting menyimpan referensi ke dokumen dan detail sumber, jenis mutasi, qty bertanda, nilai, waktu efektif, user pencatat/poster, serta saldo setelah mutasi.

### 4.2 Formula Excel yang ditemukan

Workbook memakai kalkulasi per barang per tanggal (daily bucket). Bentuk dasarnya:

```text
nilai_awal          = qty_awal × hpp_awal
qty_masuk           = jumlah Qty Real yang cocok pada hari itu
cost_excel          = Cost dari kecocokan pertama VLOOKUP pada kode barang
nilai_masuk_excel   = qty_masuk × cost_excel
qty_tersedia        = qty_awal + qty_masuk
nilai_tersedia      = nilai_awal + nilai_masuk_excel
hpp_harian          = IFERROR(nilai_tersedia / qty_tersedia, 0)
qty_keluar          = jumlah pengeluaran barang pada tanggal itu
nilai_keluar        = qty_keluar × hpp_harian
qty_akhir           = qty_tersedia − qty_keluar
hpp_akhir           = hpp_harian
nilai_akhir         = qty_akhir × hpp_akhir
selisih_opname      = qty_fisik − qty_akhir
```

Seluruh pengeluaran untuk barang yang sama pada tanggal yang sama memakai HPP harian yang sama; urutan jam input tidak mengubah HPP. Saldo akhir tanggal D menjadi saldo awal tanggal D+1.

### 4.3 Keputusan produk yang diusulkan untuk valuasi digital

Formula `VLOOKUP` pertama Excel bukan weighted average yang benar bila ada beberapa Cost pada hari yang sama. Rekomendasi PM untuk transaksi digital baru adalah:

```text
nilai_masuk = jumlah seluruh (qty_diterima_masuk_stok × biaya_unit_valid)
```

Jika `Total Netto` sumber tersedia, sistem menyimpan dan membandingkannya dengan `qty × biaya`; penggunaan `Total Netto` sebagai nilai masuk harus mengikuti kebijakan biaya yang disahkan (misalnya pajak/ongkos masuk relevan atau tidak). Jangan mencampur total invoice, pajak, biaya kirim, barang ditolak, dan nilai persediaan tanpa aturan eksplisit.

Setelah sumber nilai masuk disetujui:

```text
qty_tersedia   = qty_awal + qty_masuk
nilai_tersedia = nilai_awal + nilai_masuk
hpp_harian     = nilai_tersedia / qty_tersedia, jika qty_tersedia > 0; selain itu 0
nilai_keluar   = qty_keluar × hpp_harian
qty_akhir      = qty_tersedia − qty_keluar
nilai_akhir    = qty_akhir × hpp_harian
```

Nilai dihitung dengan presisi desimal dan pembulatan hanya dilakukan pada presisi yang disepakati. Rekomendasi penyimpanan: qty 4 desimal, HPP 6 desimal, nilai 4 desimal; laporan membulatkan hanya untuk tampilan.

**Kompatibilitas historis:** untuk data Excel yang sudah ada, sistem harus menyimpan formula/source Cost yang digunakan dan menyediakan rekonsiliasi hasil Excel vs metode digital. Formula historis tidak diubah diam-diam. Bila pemilik proses memilih kesetiaan penuh terhadap Excel, metode `Qty Real × Cost baris pertama` tetap menjadi aturan untuk periode yang ditetapkan dan harus ditampilkan sebagai metode valuasi yang dipakai.

### 4.4 Urutan kalkulasi, saldo negatif, dan koreksi lampau

1. Ambil saldo awal dari saldo awal cutover atau snapshot hari sebelumnya.
2. Kumpulkan hanya transaksi posted yang efektif pada tanggal itu.
3. Hitung agregat penerimaan dan nilai masuk sesuai metode valuasi yang berlaku.
4. Hitung HPP harian, lalu nilai seluruh pengeluaran pada HPP tersebut.
5. Hitung saldo akhir qty/nilai; simpan histori dan snapshot HPP yang digunakan.
6. Jangan izinkan qty akhir negatif. Posting mengunci saldo/ruang lingkup kalkulasi sehingga dua posting bersamaan tidak bisa sama-sama melampaui saldo.
7. Penerimaan/pengeluaran lampau pada periode terbuka memicu rekalkulasi tanggal terkait dan seluruh tanggal selanjutnya yang terpengaruh.
8. Periode tertutup tidak dapat menerima koreksi efektif. Reopen membutuhkan permission khusus dan alasan; kalkulasi/snapshot terkait harus dibuat ulang dengan jejak versi.
9. HPP nol saat qty tersedia nol mengikuti formula Excel. Saldo HPP terakhir boleh ditampilkan terpisah sebagai informasi, tetapi bukan HPP hari itu.
10. Draft tidak memengaruhi saldo, HPP, kartu stok, maupun rekap posted.

### 4.5 Perlakuan adjustment

Adjustment opname, reversal, retur, dan koreksi bukan penerimaan rutin. Setiap jenis harus memiliki sumber, arah qty, dasar nilai/HPP dan urutan kalkulasi yang jelas. Dokumen tidak boleh menumpang pada transaksi penerimaan/pengeluaran biasa hanya untuk melewati validasi.

- Adjustment opname positif/negatif hanya diposting setelah persetujuan sesuai permission.
- Nilai adjustment menggunakan HPP yang ditetapkan dalam kebijakan opname, dengan sumber harga disimpan.
- Reversal harus membalik transaksi asal dengan nilai dan qty yang dapat direkonsiliasi.
- Retur dari area dan retur ke supplier mempunyai sumber serta aturan nilai yang berbeda.

---

## 5. Stok opname dan kontrol

### 5.1 Workflow opname GU

1. AdminGU membuat periode/sesi opname dan sistem mengambil snapshot saldo buku pada waktu cut-off.
2. Daftar mencakup barang yang memiliki akses aktif di GU; metode memasukkan barang bernilai nol dapat dipilih per sesi.
3. Hasil fisik mencatat barang, qty fisik, waktu hitung, petugas hitung, pencatat sistem dan catatan/bukti.
4. Selisih dihitung otomatis `qty_fisik − qty_buku_cutoff`; nilai indikatif selisih dihitung memakai HPP cut-off.
5. Pemegang permission review memeriksa bukti dan dapat menerima/menolak dengan alasan.
6. Hanya selisih yang disetujui menghasilkan dokumen penyesuaian dan mutasi ledger.
7. Pengguna tidak dapat menimpa qty stok langsung dari layar opname.
8. Transaksi selama hitung harus dikaitkan dengan cut-off. Produk merekomendasikan snapshot waktu dan rekonsiliasi pergerakan setelah cut-off; apabila operasional tidak dapat menjaga cut-off yang dapat diaudit, pergerakan SKU terkait dibekukan selama penghitungan.

### 5.2 Kontrol total persediaan

Workbook memiliki baris total berbagai komponen stok dan angka pembanding/selisih, misalnya `R608:R611` pada sheet `01`; sheet lain memiliki baris kontrol tambahan.

Dalam aplikasi:

- Total qty/nilai awal, masuk, tersedia, keluar, dan akhir dihitung dari ledger/HPP.
- Angka pembanding eksternal dicatat sebagai **control record** terpisah (nilai, tanggal, sumber, catatan, input oleh); tidak pernah ditulis ke saldo stok.
- Varians = nilai pembanding − nilai sistem. Varians wajib memiliki status (baru, diperiksa, dijelaskan, selesai) dan catatan tindak lanjut.
- Angka kontrol tidak boleh digunakan sebagai adjustment tanpa dokumen opname/koreksi yang sah.
- Baris kontrol Excel yang tidak memiliki label/sumber yang jelas tidak diimpor sebagai master maupun saldo.

---

## 6. Spesifikasi rekap dan laporan

Semua rekap hanya menghitung transaksi posted, kecuali layar kerja yang secara eksplisit menyediakan filter draft. Default laporan historis adalah posted dan reversed diperlakukan melalui mutasi reversal agar saldo/laporan neto dapat diaudit.

### 6.1 Rekap Pengeluaran

Menggantikan `REKAP PENGELUARAN`.

**Kolom identitas:** kode barang, nama, kategori, satuan.  
**Per tanggal:** qty keluar, HPP yang dipakai, nilai keluar.  
**Total per barang:** total qty dan total nilai.  
**Total per tanggal:** qty dan nilai semua barang dalam filter.

Nilai tanggal/barang harus sama dengan penjumlahan detail pengeluaran posted untuk kombinasi tersebut. Jika terdapat beberapa dokumen pada tanggal yang sama, HPP pada baris matrix adalah HPP harian yang sama untuk barang tersebut dan detail dokumen tetap dapat dibuka.

Filter: tanggal, barang, kategori, area/pemakai, sumber dokumen, status dan kategori penggunaan bila disahkan.

### 6.2 Rekap Pembelian

Menggantikan `REKAP PEMBELIAN`.

**Kolom identitas:** kode barang, nama, kategori, satuan.  
**Per tanggal:** qty yang masuk stok, nilai masuk, biaya rata-rata tertimbang (`nilai masuk ÷ qty masuk`) untuk penyajian agregat.  
**Dimensi tambahan:** supplier/sumber, nomor penerimaan, PO/PR eksternal bila dicatat.

Jika ada lebih dari satu harga pada hari yang sama, matrix tidak boleh menyajikan satu harga sumber yang menyesatkan; tampilkan biaya rata-rata tertimbang untuk agregat dan sediakan drill-down ke biaya per baris penerimaan.

Filter: rentang tanggal, barang, kategori, supplier, sumber (`supplier`/`store`/`lainnya`), nomor referensi dan status.

### 6.3 Rekap Persediaan & HPP Harian

Satu baris per barang/tanggal atau tampilan matrix pilihan:

| Field | Definisi |
|---|---|
| Qty/nilai awal | Saldo carry-forward dari tanggal sebelumnya atau saldo awal |
| Qty/nilai masuk | Penerimaan dan adjustment masuk yang posted, dipisahkan menurut jenis |
| Qty/nilai tersedia | Awal + masuk sesuai kebijakan valuasi |
| HPP harian | Nilai tersedia dibagi qty tersedia sesuai metode yang berlaku |
| Qty/nilai keluar | Pengeluaran, retur/adjustment keluar sesuai jenisnya |
| Qty/nilai akhir | Saldo setelah seluruh mutasi tanggal tersebut |
| Qty fisik/selisih | Hanya bila ada hasil opname untuk cut-off terkait |
| Status kalkulasi | Versi, waktu kalkulasi, metode, dan peringatan anomali |

### 6.4 Rekap per Area/Pemakai

Meringkas pengeluaran menurut periode, pemakai/area, barang, qty dan nilai HPP. Kategori barang dan kategori penggunaan adalah dimensi berbeda. Data historis yang tidak terklasifikasi tetap dapat dilaporkan sebagai “belum diklasifikasikan”; AdminGU tidak boleh menebak kategorinya.

### 6.5 Rekap Supplier/Mitra — release gate

Pada sheet `REKAP PEMBELIAN`, baris `CU607:DY614` memuat label `MAC.ID` dan `TEH MERIS` di baris 607, lalu enam nama pada `CU608:CU613`. Baris 608 memiliki dua nilai `260.411.750` dan `260.343.250` dengan selisih `68.500`; baris-baris berikutnya menunjukkan nilai pasangan yang sama. Formula selisih juga berbeda arah antara `CY608` dan `CY609`. Total kolom `CV` pada `CV614` adalah `615.068.335`. Header dan arti kolom angka belum jelas sehingga blok tersebut belum cukup untuk menyimpulkan apakah isinya nilai pembelian, utang, target, batas, total supplier, atau rekonsiliasi lain.

Sebelum maknanya disahkan:

- Jangan menyebut blok tersebut sebagai laporan utang atau saldo supplier.
- Jangan membuat posting akuntansi atau mengubah stok darinya.
- Simpan hanya sebagai calon kebutuhan laporan; aktifkan menu setelah kamus kolom, sumber angka, periode, dan owner disetujui.

Jika disahkan, layar minimal memuat entitas, periode, nilai sistem, nilai pembanding, selisih, sumber bukti, status review dan catatan. Rincian item harus dapat ditelusuri.

### 6.6 Rekap Stok Minimum

Laporan ini bukan PO dan tidak mengubah stok. Informasi minimum:

- qty dan nilai stok saat laporan dibuat;
- minimum unit;
- gap terhadap minimum unit;
- HPP terakhir dan nilai persediaan unit jika tersedia.

Laporan ini hanya indikator stok minimum; tidak mengeluarkan rekomendasi qty pembelian. Formula kebutuhan pengadaan tetap memerlukan keputusan pemilik proses pada gate INV-08. Sistem tidak boleh mengasumsikan bahwa `minimum_stok − stok` sudah merupakan rekomendasi final bila kebutuhan pemakaian, lead time, barang sedang dipesan, atau penerimaan parsial belum masuk perhitungan.

---

## 7. Periode, snapshot, dan tutup buku

1. Periode memiliki unit, tanggal mulai/akhir, kode, status dan jejak user/waktu pembukaan/penutupan.
2. Periode untuk unit yang sama tidak boleh tumpang tindih.
3. Sebelum tutup, sistem memeriksa transaksi draft, penerimaan/pengeluaran belum diposting, peringatan HPP, saldo negatif, opname terbuka, dan rekalkulasi yang belum selesai.
4. Setelah pemeriksaan, sistem menulis satu `SALDO_STOK_PERIODE` per barang aktif GU: qty/nilai awal, masuk, keluar, qty/HPP/nilai akhir, serta referensi versi perhitungan.
5. Snapshot periode adalah hasil penutupan yang dapat direkonsiliasi dengan kartu stok; bukan sumber mutasi alternatif.
6. Periode tertutup tidak menerima posting bertanggal di periode itu. Admin berpermission khusus dapat reopen dengan alasan; aksi dicatat dan snapshot setelah koreksi dibuat ulang.
7. Cut-off tanggal transaksi harus terdefinisi konsisten: tanggal dokumen efektif menentukan bucket HPP, sedangkan waktu posting disimpan terpisah untuk audit.

---

## 8. Data dan jejak minimum

Addendum ini tidak mengharuskan tabel baru sebelum desain teknis. Secara konseptual, sistem harus mampu menyimpan:

- unit dan barang;
- dokumen header serta detail penerimaan/pengeluaran;
- tanggal efektif, nomor dokumen/referensi, pihak sumber/penerima dan bukti;
- qty dokumen, qty fisik, qty diterima masuk stok, biaya per detail dan nilai sumber;
- jenis mutasi, qty bertanda, nilai mutasi, saldo sesudah mutasi dan referensi asal;
- HPP harian, seluruh komponen hitung, metode valuasi, source detail biaya, versi kalkulasi dan actor;
- snapshot saldo periode;
- sesi opname, saldo cut-off, qty fisik, petugas/pencatat/reviewer dan status adjustment;
- record angka kontrol eksternal yang terpisah dari ledger;
- aktivitas create/update/post/reverse/reopen/export.

Angka qty dan nilai disimpan sebagai DECIMAL, bukan FLOAT. Query/reports wajib scoped ke unit aktif pengguna.

---

## 9. Pemetaan workbook ke produk dan migrasi

| Bagian workbook | Tujuan di WMS |
|---|---|
| `MASTER BARANG` | Master barang, kategori, satuan |
| `DATA USER` | Master area/pemakai; bukan akun login |
| Sheet harian blok pengeluaran | Dokumen pengeluaran dan detail |
| Sheet harian blok penerimaan | Penerimaan, biaya, referensi dan selisih |
| Sheet harian blok saldo/HPP | Hasil kalkulasi read-only dan kartu/snapshot |
| Kolom `FISIK`/`Selisih` | Sesi opname dan hasil review |
| `REKAP PENGELUARAN` | Matrix rekap pengeluaran |
| `REKAP PEMBELIAN` | Matrix rekap penerimaan/pembelian |
| Blok kontrol bagian bawah sheet | Control records/reconciliation setelah label dan arti diklarifikasi |

### 9.1 Pengamanan migrasi

- Jangan menentukan tanggal dari nama sheet `01`–`31`. Gunakan tanggal sel transaksi setelah diverifikasi.
- Tanggal dan judul beberapa tab/rekap tampak tidak konsisten; data tersebut wajib masuk staging karantina, bukan langsung menjadi ledger posted.
- Simpan metadata sumber (nama file, sheet, row/coordinate) agar setiap baris impor bisa ditelusuri.
- Preview impor menampilkan jumlah baris diterima/ditolak, duplikat, barang belum dikenal, perbedaan satuan, formula kosong/error, dan hasil HPP sebelum vs sesudah.
- Formula Excel tidak dieksekusi sebagai formula arbitrer saat impor. Sistem membaca nilai sumber/hasil kalkulasi yang disetujui serta menyimpan formula/metode relevan sebagai metadata audit.
- Migrasi historis hanya diposting setelah total qty/nilai dan sampel per barang/tanggal direkonsiliasi dengan AdminGU.
- Tidak ada batas baris tetap seperti baris 605; daftar barang dan transaksi ditentukan dari record valid, bukan posisi worksheet.

---

## 10. Kriteria penerimaan

1. Navigasi menampilkan Rekap Pengeluaran dan Rekap Pembelian sesuai status aktif/rancangan pada addendum Rekap & Laporan GU; menu tanpa halaman aktif tidak menjadi tautan ke tab laporan yang berbeda.
2. Setiap sel rekap memiliki drill-down dan hasilnya cocok dengan transaksi posted yang membentuk angka.
3. Draft tidak mengubah saldo/HPP/rekap posted; aksi post ganda tidak menggandakan ledger.
4. Penerimaan parsial hanya menambah stok sejumlah qty yang benar-benar diterima dan belum pernah diposting.
5. Pengeluaran mencatat area/pemakai; HPP/nilai dihitung sistem dan disimpan sebagai snapshot.
6. HPP untuk seluruh pengeluaran barang/tanggal konsisten dengan metode valuasi yang disetujui.
7. Saat beberapa penerimaan pada hari yang sama mempunyai Cost berbeda, aplikasi menampilkan tiap biaya; agregasi menggunakan metode yang disetujui dan tidak diam-diam memilih biaya pertama kecuali metode Excel dipilih secara eksplisit.
8. Koreksi transaksi lampau pada periode terbuka merekalkulasi tanggal terdampak dan tanggal selanjutnya; periode tertutup menolak koreksi langsung.
9. Saldo negatif ditolak termasuk pada posting bersamaan.
10. Stok opname tidak memperbarui saldo sebelum adjustment disetujui; semua pihak dan alasan tersimpan.
11. Menutup periode membuat snapshot per barang dan periode yang dapat direkonsiliasi dengan kartu stok.
12. Angka kontrol eksternal tidak pernah mengubah saldo tanpa dokumen adjustment sah.
13. Rekap Supplier/Mitra tidak aktif sampai definisi blok Excel dan sumber pembanding disetujui.
14. Layar mobile menyediakan akses tabel/list transaksi dan ringkasan tanpa menghilangkan fungsi filter/drill-down utama.
15. Semua laporan mengecualikan transaksi unit lain dan menyediakan ekspor sesuai filter aktif.

---

## 11. Release gates dan keputusan pemilik proses

| Gate | Keputusan yang diperlukan | Rekomendasi PM | Dampak bila belum diputuskan |
|---|---|---|---|
| INV-01 | Metode HPP transaksi baru: VLOOKUP Cost pertama atau weighted average semua detail | Weighted average berbasis nilai setiap penerimaan; simpan metode per periode dan rekonsiliasi historis | HPP/rekap pembelian tidak boleh dianggap final |
| INV-02 | Arti `Qty Receipt`, `Qty Real`, `Qty Return`, `Cost`, `Total Netto` | Pisahkan qty dokumen, fisik, diterima ke stok, ditolak/retur; stok hanya memakai qty diterima bersih | Posting penerimaan/retur yang ambigu dikunci |
| INV-03 | Dasar nilai masuk: qty × Cost atau Total Netto | Gunakan biaya unit tervalidasi; tetapkan perlakuan pajak/ongkir sebelum menggunakan Total Netto | Nilai inventory bisa berbeda dari invoice |
| INV-04 | Nilai pengembalian dari area dan retur supplier | Return area memakai HPP pengeluaran asal; supplier return memakai biaya penerimaan asal; perlu persetujuan Finance/owner | Dokumen retur hanya draft |
| INV-05 | Makna blok `CU607:DY614` pada sheet `REKAP PEMBELIAN` dan angka kontrol lain | Konfirmasi sumber, owner, periode, definisi nilai pembanding dan selisih | Menu Rekap Supplier/Mitra tidak diaktifkan |
| INV-06 | Saldo lokasi | Tetap satu saldo per unit-barang; lokasi hanya rak utama sampai kebutuhan bin terverifikasi | Tidak ada mutasi per rak |
| INV-07 | Approval adjustment opname dan reopen periode | Permission khusus dan alasan wajib; pemisahan pencatat/reviewer bila memungkinkan | Adjustment/reopen dikunci |
| INV-08 | Definisi minimum dan formula rekomendasi pengadaan | Tetapkan horizon pemakaian, lead time, stok terikat, penerimaan berjalan dan pembulatan satuan | Sistem hanya menyajikan indikator minimum, bukan qty rekomendasi final |
| INV-09 | Tanggal historis dan saldo cutover | Rekonsiliasi tanggal aktual dari workbook, tetapkan tanggal mulai ledger | Workbook tidak diimpor menjadi saldo resmi |

---

## 12. Rencana delivery yang disarankan

1. **Validasi proses dan angka** — putuskan gate INV-01 sampai INV-09; pilih sampel harian lintas tanggal untuk perbandingan workbook.
2. **Fondasi persediaan** — master/akses unit, saldo awal staging, ledger dan kartu stok.
3. **Transaksi inti** — penerimaan supplier/Store, pengeluaran ke area, posting dan anti-duplikasi.
4. **Engine HPP dan rekap** — kalkulasi versi, rekap pengeluaran/penerimaan, persediaan harian, kontrol total.
5. **Opname dan penutupan** — cut-off, review adjustment, snapshot periode, reopen berizin.
6. **Fitur bersyarat** — retur, rekonsiliasi supplier/entitas, rekomendasi kebutuhan sesuai hasil gate.
7. **Migrasi dan go-live** — staging Excel, rekonsiliasi sampel, UAT, persetujuan AdminGU dan pemilik proses.

**Definition of done persediaan:** satu siklus saldo awal → penerimaan → HPP → pengeluaran → opname → laporan → tutup periode dapat ditelusuri dari angka ringkasan sampai bukti sumber, tanpa input ulang rekap dan tanpa stok negatif.

