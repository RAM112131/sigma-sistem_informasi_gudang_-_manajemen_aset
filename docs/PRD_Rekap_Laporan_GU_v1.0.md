# PRD ADDENDUM — REKAP & LAPORAN GUDANG UMUM

**Versi:** 1.0  
**Tanggal:** 26 Desember 2026  
**Status:** Rancangan untuk validasi pemilik proses  
**Dokumen induk:** `PRD_WMS_Gudang_Multi_Unit_Bisnis_v0.9.md`  
**Dokumen terkait:** `PRD_Modul_Persediaan_GU_v1.0.md`  
**Sumber workbook:** `docs/10-OKTOBER.GU 26.xlsx`

> Addendum ini merinci menu, definisi angka, filter, drill-down, kontrol, dan ekspor untuk Rekap & Laporan GU. Addendum ini tidak mengubah PRD v0.9 secara otomatis. Bila disetujui, ketentuannya memperbarui bagian menu dan laporan pada addendum Persediaan GU v1.0. Aturan saldo dan valuasi persediaan tetap mengikuti dokumen Persediaan GU serta release gate yang disebut di bawah.

---

## 1. Tujuan dan prinsip umum

### 1.1 Tujuan

Rekap & Laporan menyajikan hasil transaksi dan kontrol operasional dalam bentuk yang dapat:

1. dicocokkan dengan pola kerja workbook tanpa menjadikan posisi sel sebagai struktur database;
2. ditelusuri dari total dan sel matrix sampai dokumen serta detail sumber;
3. dibatasi pada unit bisnis dan periode pengguna;
4. diekspor untuk arsip dengan filter, total, unit, dan waktu pembuatan yang jelas;
5. membedakan laporan operasional, kontrol pembanding, dan hasil resmi yang sudah diposting.

### 1.2 Aturan lintas laporan

- **Scope unit:** semua query laporan persediaan wajib memakai `unit_bisnis_id` aktif pengguna. Master barang boleh global, tetapi saldo, transaksi, kontrol dan opname tidak boleh digabung lintas unit.
- **Tanggal efektif:** dimensi tanggal laporan memakai tanggal transaksi/opname/meter yang berlaku, bukan `created_at` atau waktu ekspor.
- **Data resmi:** total resmi hanya menghitung transaksi yang sudah diposting/diterapkan. Draft hanya tampil pada mode pratinjau yang diberi label dan tidak masuk total resmi.
- **Reversal:** dokumen asal tetap dapat dilihat. Angka neto menggunakan mutasi pembalik yang tercatat; dokumen yang dibalik tidak boleh dihitung dua kali.
- **Satu sumber per angka:** laporan pengeluaran/penerimaan memakai detail dokumen dan snapshot HPP/ledger, laporan harian memakai `hpp_histories`, dan stok saat ini memakai saldo unit di `stoks`.
- **Filter sebelum agregasi:** filter diterapkan sebelum menghitung subtotal dan grand total. Pagination tidak boleh mengubah angka total.
- **Nilai bukan input ulang:** pengguna tidak mengetik total rekap. Angka kontrol eksternal, bila diperlukan, disimpan terpisah dari saldo ledger.
- **Nilai belum tersedia:** tampilkan kosong/“Belum ada data”; jangan mengisi nilai memakai harga master sebagai pengganti data historis tanpa label sumber.
- **Audit:** ekspor dan perubahan angka pembanding menyimpan aktor, waktu, unit, periode, filter, dan alasan bila berlaku.
- **Akses:** laporan persediaan tidak membuka informasi unit lain. Pusat Ekspor hanya menyediakan data yang juga boleh dibaca/diekspor oleh pengguna.

### 1.3 Bentuk periode dan tampilan

- Filter umum menggunakan satu bulan atau rentang tanggal. Laporan matrix harian menampilkan satu kolom tanggal per hari dalam rentang.
- Default periode adalah bulan berjalan. Pengguna boleh memilih tanggal/rentang lain sesuai validasi laporan.
- Desktop dapat menampilkan matrix yang dapat digeser dengan identitas barang tetap terlihat.
- Pada ponsel, tampilkan ringkasan per barang/per tanggal dan sediakan drill-down; jangan mengecilkan matrix 31 kolom hingga angka tidak terbaca.
- Nilai yang ditampilkan dibulatkan untuk presentasi saja. Kalkulasi serta penyimpanan mengikuti presisi ledger/HPP yang disahkan.

---

## 2. Peta menu

### 2.1 Administrasi

```text
ADMINISTRASI
├── Periode & Tutup Buku
├── Pengguna & Hak Akses
├── Persetujuan
├── Log Aktivitas
└── Pengaturan Format Cetak/Export
```

| Item konseptual | Status navigasi | Tujuan dan batas |
|---|---|---|
| Periode & Tutup Buku | Aktif | Mengarah ke pengelolaan periode GU yang sudah ada. Cek sebelum tutup mencakup draft/transaksi tertunda, saldo/rekalkulasi, dan sesi opname sesuai PRD Persediaan GU. |
| Pengguna & Hak Akses | Aktif | Diimplementasikan sebagai dua halaman berizin terpisah: `Pengguna` → route pengguna dan `Hak Akses` → route role/permission. Pemisahan menghindari menu yang bisa terlihat tetapi ditolak oleh middleware route. Pengelolaan user/unit tetap mengikuti aturan akses yang berlaku. |
| Persetujuan | Aktif — halaman menu | Memiliki halaman menu khusus untuk konsep antrean opname, koreksi, dan pengembalian. Antrean gabungan dan workflow persetujuan koreksi/retur belum tersedia; persetujuan yang sudah ada tetap memakai alur sumbernya. |
| Log Aktivitas | Aktif | Mengarah ke log aktivitas yang tersedia dan dibatasi oleh permission administrasi. |
| Pengaturan Format Cetak/Export | Aktif — halaman menu | Memiliki halaman menu khusus untuk pengaturan profil template. Pengaturan belum diterapkan ke generator; tombol ekspor yang ada tetap digunakan. |

Navigasi juga mempertahankan halaman fondasi administrasi sistem yang telah ada, seperti Dashboard Super Admin dan Unit Bisnis. Daftar menu dan akses aktual mengikuti permission masing-masing; item dalam satu kelompok tidak otomatis memberi akses ke item lainnya.

#### Aturan administrasi yang direncanakan

- **Periode:** satu periode per unit bisnis tidak boleh tumpang tindih. Periksa transaksi belum diposting, draft, saldo/rekalkulasi bermasalah, serta sesi opname terbuka sebelum tutup. Periode tertutup menolak transaksi bertanggal di dalamnya. Reopen memerlukan permission, alasan, dan audit. Detail ledger/snapshot tetap mengikuti bagian periode di PRD Persediaan GU.
- **Pengguna & Hak Akses:** halaman Pengguna dan Hak Akses memakai permission serta route middleware masing-masing. Perubahan akses unit mengikuti `users.unit_bisnis_ids` dan aturan role yang berlaku; penugasan role tidak boleh dianggap otomatis memberi akses unit.
- **Persetujuan:** bila antrean gabungan disetujui, setiap item membawa tipe dokumen, unit, pemohon, tanggal, dampak qty/nilai, status, dan tautan sumber. Status minimal diajukan → disetujui/ditolak; penolakan wajib beralasan. Approval harus idempotent, tercatat aktor/waktunya, dan hanya mengizinkan posting melalui layanan sumber. Reviewer tidak mengedit isi dokumen yang sudah diposting.
- **Format cetak/export:** pengaturan hanya mengubah presentasi; angka, filter, formula, dan isi sumber tetap read-only. Perubahan template wajib dapat diaudit dan dipreview.

### 2.2 Rekap & Laporan

```text
REKAP & LAPORAN
├── Rekap Pengeluaran
├── Rekap Pembelian
├── Rekap Supplier / Mitra
├── Kontrol Total Persediaan
├── Kontrol Fisik / Opname
├── Rekap Persediaan & HPP Harian
├── Rekap per Area / Pemakai
├── Rekap Stok Minimum
├── Rekap KWH
├── Rekap Hasil Opname
└── Pusat Ekspor
```

Status menu Rekap & Laporan pada navigasi adalah status kesiapan halaman, bukan status data:

| Menu | Status navigasi | Tujuan saat ini / alasan |
|---|---|---|
| Rekap Pengeluaran | Aktif — halaman menu | Memiliki halaman menu khusus. Matrix barang × tanggal lengkap belum tersedia; tab lama tetap dapat dibuka, tetapi lebih menyerupai matrix pemakaian per divisi. |
| Rekap Pembelian | Aktif — cakupan awal | Mengarah ke tab penerimaan/dokumen pembelian yang sudah ada. Matrix barang × tanggal dan total per tanggal masih menjadi target PRD ini. |
| Rekap Supplier / Mitra | Aktif — halaman menu | Memiliki halaman menu khusus. Arti angka pembanding di workbook belum disahkan; tidak diarahkan ke laporan pembelian biasa. |
| Kontrol Total Persediaan | Aktif — halaman menu | Memiliki halaman menu khusus; control record dan riwayat pembanding belum tersedia. |
| Kontrol Fisik / Opname | Aktif — halaman menu | Memiliki halaman menu khusus. Report terpisah untuk daftar hitung dan tindak lanjut belum tersedia; operasi sesi opname tetap ada di menu Persediaan & Kontrol. |
| Rekap Persediaan & HPP Harian | Aktif — halaman menu | Memiliki halaman menu khusus. Halaman HPP Harian saat ini menampilkan satu tanggal; rekap multi-hari/periode belum tersedia. |
| Rekap per Area / Pemakai | Aktif — cakupan awal | Mengarah ke tab matrix pemakaian per divisi/area yang sudah ada. Pemetaan pemakai dan detail biaya perlu diselaraskan dengan aturan di bawah. |
| Rekap Stok Minimum | Aktif — filter saat ini | Mengarah ke daftar stok unit dengan filter kritis (`qty <= minimum_stok`). Rekomendasi pembelian tidak termasuk. |
| Rekap KWH | Aktif — halaman menu | Memiliki halaman menu khusus. Workbook memiliki sheet KWH, tetapi aplikasi belum memiliki data meter dan laporan KWH. |
| Rekap Hasil Opname | Aktif — cakupan awal | Mengarah ke tab selisih/opname yang sudah ada. Hasil final harus dibedakan dari sesi hitung yang belum selesai. |
| Pusat Ekspor | Aktif — halaman menu | Memiliki halaman menu khusus. Tombol ekspor per laporan tetap tersedia; pusat pemilihan laporan dan format belum menggabungkannya. |

Item yang memiliki halaman menu khusus dapat dibuka dari navigasi, tetapi halaman menu tidak dianggap sebagai implementasi laporan. Data, formula, dan aksi yang belum tersedia dinyatakan secara eksplisit; menu tidak dialihkan ke laporan lain. Jika ada item baru yang belum memiliki halaman sendiri, item tersebut tetap nonaktif berlabel **Rancangan** sampai halaman tersedia.

---

## 3. Rekap Pengeluaran

### 3.1 Tujuan

Menghasilkan matrix arsip **Barang × Tanggal** untuk barang yang keluar dari GU, disertai total per barang dan per tanggal. Rekap ini berbeda dari laporan pemakaian per area/pemakai.

### 3.2 Struktur data tampilan

**Kolom tetap:** kode barang, nama, kategori, satuan.  
**Setiap kolom tanggal:** qty keluar neto, HPP yang dipakai, dan nilai keluar.  
**Kolom total:** jumlah qty dan jumlah nilai per barang.  
**Baris total:** jumlah qty dan nilai semua barang pada setiap tanggal serta grand total periode.

Jika HPP sama untuk seluruh dokumen barang/tanggal, HPP ditampilkan satu kali pada cell tanggal. Jika terdapat metode atau komponen valuasi berbeda, tampilkan rincian yang membuat cell tersebut dapat diaudit; jangan merata-ratakan HPP berbeda tanpa dasar.

### 3.3 Definisi angka

- `qty_keluar` bersumber dari detail pengeluaran yang diposting.
- `hpp` bersumber dari snapshot `hpp_unit_saat_transaksi` atau hasil daily bucket yang digunakan saat posting, bukan dari `barangs.harga_satuan`.
- `nilai_keluar` memakai nilai tersimpan pada detail pengeluaran/ledger (`nilai_pengeluaran`/`nilai_mutasi`) agar laporan merekonsiliasi transaksi yang benar-benar diposting.
- Pengembalian yang sah ditampilkan sebagai baris/jenis mutasi terpisah. Bila tampilan “pemakaian neto” dipilih, qty dan nilai retur hanya mengurangi dokumen asal sesuai kebijakan retur yang disetujui.
- Total per tanggal/periode adalah jumlah nilai detail dalam filter setelah seluruh filter diterapkan.

### 3.4 Filter dan drill-down

Filter wajib: periode/rentang tanggal, barang, kategori, area/pemakai, dan status. Status draft boleh dipilih pada pratinjau nonresmi; total resmi default tetap posted/diterapkan.

Klik satu cell membuka daftar dokumen dan detail yang membentuk qty/nilai itu, minimal memuat tanggal, nomor dokumen, area/pemakai, SKU, qty, HPP, nilai, status, dan tautan dokumen. Total per barang/per tanggal juga harus membuka daftar sumber yang cocok dengan total tersebut.

### 3.5 Ekspor arsip

Excel mengikuti susunan matrix arsip yang disepakati pemilik proses. PDF memakai orientasi landscape, mengulang identitas kolom pada halaman berikutnya, dan menyertakan total. Kedua format menyimpan periode, unit, filter, status data, waktu ekspor, dan pengguna pembuat.

---

## 4. Rekap Pembelian

### 4.1 Tujuan dan struktur

Matrix **Barang × Tanggal** menampilkan pembelian/penerimaan yang benar-benar menambah saldo GU.

- Kolom tetap: kode, nama, kategori, satuan.
- Per tanggal: qty yang diterima masuk stok, harga/biaya agregat, dan nilai masuk.
- Total: qty/nilai per barang, qty/nilai per tanggal, dan grand total periode.
- Ringkasan sumber: supplier/mitra, Store, atau sumber lain; nomor dokumen dan referensi eksternal dapat dibuka dari drill-down.

### 4.2 Definisi harga dan nilai

- Qty yang dihitung adalah qty yang telah diterima dan diposting ke stok, bukan qty pada pesanan atau qty yang ditolak/retur.
- `nilai_masuk` menggunakan basis biaya penerimaan yang telah disahkan pada gate INV-03 di PRD Persediaan.
- `harga_agregat = nilai_masuk / qty_masuk` jika qty masuk lebih dari nol. Harga agregat tidak mengganti rincian biaya per baris sumber.
- Bila ada beberapa biaya untuk barang/tanggal yang sama, matrix menampilkan biaya tertimbang dan tanda “multi biaya”; drill-down memperlihatkan setiap qty, biaya, nilai, supplier, serta dokumennya.
- Biaya/harga yang tidak tersimpan tidak boleh diam-diam diganti dengan harga satuan master.

Metode historis Excel (Cost baris pertama/VLOOKUP) dan metode digital weighted average tidak boleh dicampur diam-diam. Metode yang berlaku per periode harus ditampilkan pada laporan dan disetujui melalui gate INV-01/INV-03.

### 4.3 Filter dan rincian

Filter wajib: periode/rentang tanggal, supplier/mitra, sumber, barang, kategori, dan status. Drill-down cell menunjukkan detail penerimaan, termasuk jumlah diterima, jumlah ditolak/retur, biaya, nilai masuk, nomor penerimaan, serta referensi PR/PO/nota/surat jalan bila ada.

Ekspor Excel/PDF mengikuti filter dan struktur arsip; total ekspor harus sama dengan seluruh detail terpilih, tidak hanya halaman paginator.

---

## 5. Rekap Supplier / Mitra — release gate

### 5.1 Kandidat sumber dan batas interpretasi

Blok kandidat berada pada sheet `REKAP PEMBELIAN`, rentang `CU607:DY614`. Pemeriksaan sel menemukan:

| Sel/rentang | Isi workbook |
|---|---|
| `CU607` dan `CX607` | Label `MAC.ID` dan `TEH MERIS`; header/arti kolomnya belum jelas. |
| `CU608:CU613` | `Tamanhati Store`, `Sukahati ES`, `Cahaya`, `Pioner`, `Percetakan Indis`, dan `TAMANSARI`. |
| `CV608` / `CX608` / `CY608` | `260.411.750` / `260.343.250` / `68.500`; formula `CY608 = CV608 - CX608`. |
| `CV609:CV613` dan `CX609:CX613` | Pasangan nilai sama per baris; `CY609` memakai arah pengurangan terbalik (`CX609 - CV609`), sementara beberapa sel selisih berikutnya berisi nol literal. |
| `CV614` | Total `615.068.335`, formula `SUM(CV608:CV613)`. |

Tidak ditemukan isi tambahan hingga kolom `DY` pada baris tersebut. Selisih dan arah formulanya tidak konsisten, sedangkan label untuk kolom nilai `CV`, `CX`, dan `CY` tidak menjelaskan definisi bisnisnya. Karena itu belum dapat disimpulkan apakah angka merupakan pembelian, nilai target, batas, utang, saldo, atau indikator lain.

Sebelum arti kolom dan pemilik data disahkan:

- halaman menu aktif, tetapi data dan formula pembanding tidak ditampilkan sampai gate ini disahkan;
- aplikasi tidak menyebut data sebagai utang/piutang atau saldo akuntansi;
- angka pembanding tidak berasal dari tebakan atau harga barang master;
- nilai tidak mengubah stok, HPP, maupun ledger.

### 5.2 Bentuk laporan setelah gate disetujui

Satu baris per entitas dan periode berisi:

1. entitas dan tipe relasi (supplier/mitra/sumber lain);
2. nilai tercatat sistem beserta sumber pembentuknya;
3. nilai pembanding/target, sumber, tanggal, dan versi;
4. selisih otomatis `nilai_tercatat - nilai_pembanding`;
5. status `sesuai` jika selisih berada dalam toleransi yang disahkan, selain itu `perlu tindak lanjut`;
6. catatan, aktor pemeriksa, waktu pemeriksaan, dan tautan bukti.

Jika salah satu nilai belum tersedia, sistem menyatakan pembanding belum lengkap dan tidak mengarang status sesuai. Toleransi pembulatan mata uang dan cara menggabungkan beberapa dokumen harus disahkan pemilik proses.

### 5.3 Detail item pendukung

Setelah pemetaan disahkan, drill-down entitas menunjukkan baris sumber yang mendukung nilainya, qty/satuan bila relevan, biaya/nilai, dokumen asal, periode, dan status. `MAC.ID` dan `TEH MERIS` adalah label pada baris header kandidat workbook, bukan bukti bahwa keduanya merupakan SKU. Entitas supplier tidak boleh dicocokkan hanya berdasarkan kemiripan nama; pemetaan memerlukan ID master atau tabel alias yang disetujui.

---

## 6. Kontrol Total Persediaan

### 6.1 Tujuan dan sumber pembanding

Pada sheet `01`, header `R3` adalah `JUMLAH AKHIR`. `R608` menjumlahkan `R4:R607` menjadi `157.660.705,1799354`; `R609` kosong; `R610` menyimpan angka sama tanpa formula; dan `R611` menghitung `R610 - R608` menjadi `0`. Ini menunjukkan pola total dan pembanding/selisih, tetapi sumber/otoritas angka di `R610`, periode, mata uang, dan aturan pembulatannya belum tertera.

### 6.2 Total sistem

Untuk unit dan tanggal/periode yang sama, sistem menampilkan:

- qty/nilai saldo awal;
- qty/nilai pembelian/penerimaan yang masuk;
- qty/nilai persediaan tersedia;
- HPP agregat;
- qty/nilai keluar;
- qty/nilai saldo akhir.

Qty dan nilai dijumlahkan per barang sesuai daily history/ledger. **HPP bukan angka yang dijumlahkan**: HPP total/indikatif dihitung tertimbang sebagai `total_nilai_tersedia / total_qty_tersedia` jika qty tersedia lebih dari nol. HPP per barang tetap tersedia sebagai rincian. Laporan tidak mencampur `barangs.harga_satuan` global dengan HPP harian.

### 6.3 Rekonsiliasi dan riwayat

Satu control record berisi unit, periode/tanggal, metric, angka pembanding, sumber (sheet/sel/dokumen), catatan, input oleh, dan waktu input. Sistem mengambil angka sistem pada scope yang sama, lalu menghitung:

```text
selisih = nilai_pembanding - nilai_sistem
```

Riwayat bersifat append-only untuk perubahan pembanding/status. Setiap baris menyimpan nilai sebelumnya, nilai baru, alasan, aktor, dan waktu.

Status tindak lanjut: baru → diperiksa → dijelaskan → selesai. Status selesai tidak mengubah ledger. Koreksi saldo hanya dapat dilakukan melalui dokumen adjustment/opname/reversal resmi dengan otorisasi dan audit terpisah.

---

## 7. Kontrol Fisik / Opname

### 7.1 Tujuan

Laporan kontrol mengawasi sesi hitung fisik pada periode berjalan, termasuk sesi terbuka, SKU yang belum dihitung, selisih yang belum direview, dan tindak lanjut. Menu ini tidak menggantikan sesi operasional Stok Opname di menu Persediaan & Kontrol.

### 7.2 Sumber dan hitungan

- Sumber operasional adalah sesi serta detail `stok_opnames`/`detail_stok_opname`, bukan input rekap manual.
- `qty_buku` memakai snapshot saldo pada cutoff yang tersimpan di detail opname.
- `qty_fisik` memakai hasil hitung yang dicatat petugas dan tetap dapat dibedakan dari nilai kosong.
- `selisih_qty = qty_fisik - qty_buku`.
- `selisih_nilai_indikatif = selisih_qty × HPP_cutoff`; ini indikatif hingga adjustment disetujui.
- Sesi dengan transaksi setelah cutoff harus mengikuti mekanisme cutoff/reconciliation pada PRD Persediaan.

Baris 645 di sheet `20` dan `25` hanya dipakai sebagai sampel investigasi: sheet `20` menampilkan `V645 = 143` (`93+50`) dan `W645 = -143` (`U645-V645`) dengan `U645` kosong; sheet `25` menampilkan `U645 = 194` (`94+100`), `V645 = 143` (`93+50`), dan `W645 = 51` (`U645-V645`). Nilai/formula ini belum dapat ditafsirkan sebagai qty fisik, saldo, atau nilai tanpa penjelasan pemilik workbook. Bukan sumber final qty fisik untuk transaksi baru.

### 7.3 Status dan tindak lanjut

Filter minimal: periode, sesi, kategori/barang, petugas, dan status (belum dihitung, menunggu review, disetujui, ditolak, adjustment diterapkan). Setiap selisih membuka bukti, alasan, waktu hitung, pencatat, reviewer, dan aksi berikutnya.

Laporan kontrol tidak mem-posting adjustment. Hanya alur opname berizin yang dapat menghasilkan adjustment ledger.

---

## 8. Rekap Persediaan & HPP Harian

### 8.1 Tujuan dan sumber

Menyajikan beberapa tanggal dalam satu periode dari `hpp_histories`, satu baris per barang dan satu bucket per tanggal. Ini berbeda dari halaman HPP Harian pada menu Persediaan yang menampilkan satu tanggal terpilih.

### 8.2 Kolom wajib

Per barang/tanggal:

- qty awal, nilai awal;
- qty beli/masuk, nilai beli/masuk;
- qty tersedia, nilai tersedia;
- HPP harian;
- qty keluar, nilai keluar;
- qty akhir, nilai akhir.

Qty/nilai koreksi dan retur boleh disediakan sebagai kolom terpisah agar persamaan rekonsiliasi jelas. Jangan menyembunyikan adjustment di dalam “pembelian”.

### 8.3 Aturan hitung dan total

Rumus daily bucket serta metode valuasi mengikuti bagian 4 PRD Persediaan dan gate yang berlaku. Rekap ini membaca hasil kalkulasi tersimpan; ia tidak menjalankan kalkulasi ulang dari Blade atau menulis saldo.

- Saldo awal tanggal D harus cocok dengan saldo akhir tanggal sebelumnya/cutover.
- Total qty/nilai per tanggal berasal dari baris bucket yang terpilih.
- HPP agregat periode dihitung sebagai rasio nilai terhadap qty yang tepat untuk metric yang disetujui; HPP harian per SKU tidak dijumlahkan.
- Hari tanpa history ditampilkan sebagai tidak ada hasil kalkulasi, bukan diisi nol secara palsu.
- Drill-down menampilkan metode, versi kalkulasi, sumber biaya, detail penerimaan/pengeluaran, dan anomali multi-cost.

Filter: unit, tanggal/periode, barang, kategori, status kalkulasi, metode valuasi, serta peringatan. Ekspor memuat versi HPP dan timestamp kalkulasi.

---

## 9. Rekap per Area / Pemakai

### 9.1 Tujuan dan dimensi

Meringkas pemakaian berdasarkan area/pemakai, barang, tanggal/periode, dan kategori penggunaan bila kamusnya sudah disahkan. Area/pemakai adalah penerima pengeluaran; bukan kategori barang dan bukan otomatis identik dengan nama user login.

### 9.2 Angka dan filter

- Qty diambil dari detail pengeluaran posted dan retur yang sah dipisahkan/ditampilkan sesuai mode neto.
- Nilai memakai `nilai_pengeluaran` atau nilai ledger yang sudah diposting. HPP unit historis disertakan.
- Satu detail harus terhubung ke area/pemakai atau diberi label `belum diklasifikasikan`; sistem tidak menebak mapping.
- Total area/pemakai, barang, tanggal, dan grand total dihitung dari baris terpilih setelah filter.

Filter: periode, area/pemakai, barang, kategori barang, kategori penggunaan (bila disahkan), dan status. Drill-down membuka bukti pengeluaran dengan detail barang.

---

## 10. Rekap Stok Minimum

### 10.1 Sumber dan status

Sumber saldo adalah baris `stoks` aktif milik unit. Minimum yang dipakai adalah `stoks.minimum_stok` per unit; `barangs.minimum_stok` hanya fallback untuk data legacy yang memang belum memiliki nilai unit. HPP/nilai mengikuti data per unit, bukan harga global master sebagai pengganti.

Klasifikasi:

```text
habis   : qty <= 0
kritis  : qty > 0 dan qty <= minimum
aman    : qty > minimum
gap     : max(minimum - qty, 0)
```

Label UI boleh menggabungkan `habis` dan `kritis` menjadi “di bawah minimum”, tetapi filter dan jumlah per status tetap dapat dibedakan.

### 10.2 Isi dan batas penggunaan

Kolom minimal: SKU, nama, kategori, satuan, lokasi, qty saat ini, minimum unit, gap, status, HPP terakhir, dan nilai persediaan. Filter: unit, kategori, area/lokasi, status, dan pencarian.

`gap × HPP` hanya nilai indikatif kekurangan stok, bukan nilai kebutuhan pembelian yang disetujui. Laporan tidak membuat PO, tidak mengubah minimum, dan tidak mem-posting stok. Rekomendasi pembelian memerlukan keputusan horizon pemakaian, lead time, komitmen, dan penerimaan berjalan pada gate INV-08.

---

## 11. Rekap KWH — modul utilitas terpisah

### 11.1 Batas domain

Sheet `KWH ` berjudul `LAPORAN DATA KWH (197.000 VA)` dan periode yang ditampilkan `SEPTEMBER 2026`. Tabel harian memuat tanggal, pembacaan LWBP/WBP, selisih pembacaan, nominal LWBP/WBP, dan keterangan. Formula contoh menggunakan `selisih LWBP × 60 × 972` dan `selisih WBP × 60 × 1458`. Blok terpisah menampilkan label sambungan `197 VA`, `164 VA`, dan `164 VA (B)`, koefisien `60` atau `50`, tarif `972`/`1458`, pajak `3%`, serta `Materai = 10000`. Ini adalah pola yang ditemukan pada workbook, bukan aturan tarif universal yang telah disahkan.

KWH bukan SKU, bukan saldo persediaan, dan tidak masuk ledger barang. Navigasi dapat berada di kelompok laporan GU, tetapi sumber, permission, dan pemilik prosesnya perlu ditetapkan sebagai modul utilitas.

### 11.2 Data dan rumus rancangan

Per meter dan periode:

- identitas meter/akun layanan dan unit/lokasi;
- daya terpasang jika tersedia;
- angka meter awal/akhir, tanggal baca, sumber bukti;
- pemakaian KWH dan koreksi pembacaan;
- tarif dan tanggal efektif tarif;
- biaya energi, pajak, materai, biaya lain, nilai invoice, serta selisih terhadap hitung sistem.

Perhitungan dasar, setelah tarif disahkan:

```text
kwh_terpakai = pembacaan_akhir - pembacaan_awal
biaya_energi = agregasi(kwh_terpakai × tarif_berlaku)
total_tagihan_sistem = biaya_energi + pajak + materai + biaya_lain
selisih_tagihan = nilai_invoice - total_tagihan_sistem
```

Jika meter rollover/reset atau tarif bertingkat, pembacaan dan tarif harus dipecah menjadi segmen yang dapat diaudit. Pajak, materai, dan biaya tambahan memakai nominal/rule dari invoice atau kebijakan Finance yang disahkan; tarif pajak dan ambang materai tidak boleh di-hardcode sebelum keputusan tersebut tersedia.

### 11.3 Filter, review, dan ekspor

Filter minimal: periode, meter/lokasi, dan status verifikasi. Drill-down menunjukkan bukti baca meter dan komponen tagihan. Status review memisahkan draft, cocok, dan perlu tindak lanjut. Laporan KWH tidak boleh mempengaruhi HPP atau total persediaan barang.

---

## 12. Rekap Hasil Opname

### 12.1 Cakupan hasil final

Rekap hasil opname menyajikan hasil yang sudah direview/disetujui, terpisah dari kontrol sesi yang masih berjalan:

- sesi/periode dan cutoff;
- SKU, qty buku pada cutoff, qty fisik, selisih qty;
- HPP cutoff dan dampak nilai indikatif;
- alasan, reviewer, keputusan, status adjustment, dan referensi mutasi.

### 12.2 Rekonsiliasi

```text
selisih_qty = qty_fisik - qty_buku_cutoff
selisih_nilai = selisih_qty × HPP_cutoff
```

Selisih nilai yang ditampilkan sebelum approval berstatus indikatif. Hanya hasil yang sudah disetujui dan adjustment yang benar-benar diposting masuk ke saldo/rekap ledger. Drill-down membedakan hasil hitung, keputusan reviewer, dan mutasi hasil adjustment agar pengguna tidak menganggap selisih sebagai transaksi stok.

Filter: unit, periode, barang/kategori, sesi, petugas, reviewer, status hasil, dan status adjustment. Ekspor memisahkan hasil final, ditolak, dan belum diterapkan.

---

## 13. Pusat Ekspor dan pengaturan format

### 13.1 Pusat Ekspor

Pusat Ekspor menyediakan alur pilih laporan → pilih periode/filter → pratinjau ringkasan → pilih Excel/PDF → buat file.

- Tipe laporan yang disediakan hanya tipe yang halaman/logikanya sudah tersedia.
- Pusat Ekspor tidak menghitung ulang angka dengan rumus berbeda dari layar laporan.
- Pusat Ekspor tidak membuat route atau file untuk tipe laporan berstatus Rancangan.
- File Excel menyertakan sheet data, parameter laporan, unit, periode, filter, waktu/aktor ekspor, serta total dan catatan status data.
- PDF memakai format arsip yang disetujui, landscape untuk matrix lebar, nomor halaman, identitas unit/periode, dan grand total.
- File besar boleh diproses async setelah batas dan masa simpan disepakati. Pengguna hanya dapat mengunduh file unit yang menjadi scope aksesnya.
- Semua export mencatat audit log tanpa menyimpan isi sensitif file di log.

Tombol ekspor per tab yang sudah ada tetap berfungsi sampai Pusat Ekspor siap. Permission minimal mengikuti `admin_gu.laporan.export`; hak baca tidak otomatis memberi hak ekspor.

### 13.2 Pengaturan Format Cetak/Export

Setelah menu Administrasi diaktifkan, pengguna yang diberi permission konfigurasi dapat mengelola **profil presentasi** laporan, bukan isi datanya:

- format angka/qty, mata uang, tanggal, nama file, nama sheet, dan urutan kolom yang diperbolehkan;
- jenis kertas, orientasi, margin, pengulangan header tabel, nomor halaman, dan area tanda tangan untuk PDF;
- identitas perusahaan/unit dan logo yang telah disetujui;
- default format per laporan dan pilihan format yang boleh digunakan saat ekspor.

Setiap profil memiliki nama, scope (global atau unit), versi, status aktif, waktu berlaku, pembuat, pengubah, dan riwayat perubahan. Preview harus tersedia sebelum aktivasi. Perubahan format tidak boleh mengubah query, filter, total, precision penyimpanan, metode HPP, atau nilai ledger. Identitas unit, periode, filter, status data, dan metadata audit wajib tetap ada meskipun profil kustom diubah.

Format lama yang sudah pernah dipakai harus tetap dapat dikenali untuk arsip. Penghapusan profil yang pernah digunakan tidak diperbolehkan; profil dinonaktifkan dan versi baru dibuat.

---

## 14. Release gates

| Gate | Pertanyaan yang perlu disahkan | Perlakuan sebelum disahkan |
|---|---|---|
| RPT-01 | Struktur arsip Rekap Pengeluaran: satu harga per barang/tanggal, perlakuan retur, dan status yang diekspor | Halaman menu aktif; matrix target belum menampilkan data. Tab lama tidak dihapus. |
| RPT-02 | Metode biaya penerimaan, perlakuan Total Netto, dan kesetiaan historis Excel | Ikuti INV-01/INV-03; jangan menyamakan biaya invoice dengan nilai stok tanpa keputusan. |
| RPT-03 | Arti header `MAC.ID`/`TEH MERIS`, nilai `CV`/`CX`/`CY`, perbedaan tanda formula selisih, owner, periode, dan tolerance di sheet `REKAP PEMBELIAN` `CU607:DY614` | Halaman menu aktif; tidak disebut utang/piutang atau dianggap sebagai total supplier tervalidasi. |
| RPT-04 | Asal/otoritas angka `R610`, unit, periode, dan presisi pada pola `R608:R611` sheet `01` | Halaman menu aktif; angka tidak mengubah stok. |
| RPT-05 | Makna dan mapping `U645:W645` sheet `20`/`25`, termasuk kenapa `U645` kosong pada sheet `20` | Dipakai untuk sampel rekonsiliasi saja; tidak menjadi source of truth opname. |
| RPT-06 | Definisi area, pemakai, alias, dan kategori penggunaan historis | Nilai tanpa mapping masuk `belum diklasifikasikan`. |
| RPT-07 | Berlaku/tidaknya koefisien 60/50, tarif 972/1458, pajak 3%, materai 10.000, biaya lain, rollover/reset, serta owner modul | Halaman menu aktif; angka contoh workbook tidak dianggap tarif universal atau nilai invoice. |
| RPT-08 | HPP total lintas barang/periode dan presisi pembulatan | Tampilkan HPP per barang/tanggal; total HPP hanya weighted average dengan label yang benar. |
| RPT-09 | Format Excel/PDF arsip dan batas export async/retensi | Ekspor mengikuti tombol yang ada sampai Pusat Ekspor disetujui. |
| RPT-10 | Permission per laporan/utilitas dan cakupan unit | Tidak ada akses lintas unit; KWH permission/owner disahkan sebelum data dan workflow diaktifkan. |
| ADM-01 | Apakah Pengguna & Hak Akses dikelola Super Admin saja atau perlu delegasi per unit | Halaman aktif mengikuti permission admin yang ada; delegasi unit tidak diasumsikan. |
| ADM-02 | Cakupan persetujuan, pemisahan pengusul/pemeriksa, self-approval, dan SLA antrean untuk opname, koreksi, retur | Halaman menu aktif; persetujuan tetap menggunakan alur masing-masing. |
| ADM-03 | Scope profil format (global/unit), field yang dapat dikonfigurasi, owner logo/template, dan retensi versi | Halaman menu aktif; format ekspor yang ada tidak berubah. |

---

## 15. Kriteria penerimaan

1. Navigasi memuat menu Administrasi sesuai bagian 2.1 dan sebelas menu Rekap & Laporan sesuai bagian 2.2.
2. Setiap menu yang ditampilkan memiliki route ke halamannya sendiri. Halaman menu yang belum memiliki data atau workflow harus menyatakan keterbatasannya dan tidak menampilkan angka palsu atau mengarahkan ke fitur lain.
3. Rekap Pengeluaran menyediakan matrix barang × tanggal, total per barang/tanggal, filter, drill-down, dan ekspor setelah gate RPT-01 selesai.
4. Rekap Pembelian membedakan penerimaan Store dan supplier, menampilkan matrix/total tanggal dan barang, dan menjaga biaya per detail pada drill-down.
5. Rekap Supplier/Mitra menghitung selisih otomatis dari dua nilai bersumber jelas, menampilkan pendukung item, dan tidak menampilkan angka sebelum RPT-03 disetujui.
6. Kontrol Total membandingkan metric sistem dan kontrol eksternal tanpa menulis ke ledger.
7. Kontrol Fisik memisahkan sesi/open counts dari hasil yang sudah disetujui.
8. Rekap Persediaan & HPP Harian menampilkan seluruh komponen HPP per barang/tanggal dan dapat ditelusuri ke versi kalkulasi.
9. Rekap Area/Pemakai mengikuti relasi penerima dan membedakan area dari kategori barang.
10. Rekap Stok Minimum memakai minimum unit dan tidak menampilkan gap sebagai rekomendasi pesanan yang sudah disetujui.
11. Rekap KWH memisahkan komponen energi, pajak, materai, dan biaya lain serta tidak mempengaruhi persediaan.
12. Rekap Hasil Opname membedakan qty fisik, selisih indikatif, persetujuan, dan adjustment yang diposting.
13. Ekspor menggunakan data/filter yang sama dengan layar, menyertakan provenance, dan tidak bocor lintas unit.
14. Paginator tidak mengurangi total dan setiap total yang dapat diklik membuka detail sumber yang membentuknya.
15. Tampilan ponsel tetap menyediakan filter, total, dan drill-down tanpa mewajibkan pengguna membaca matrix lebar penuh.

---

## 16. Rencana delivery

1. Sahkan RPT-01 s.d. RPT-10 dan ADM-01 s.d. ADM-03 bersama AdminGU, pemilik workbook, Finance/utilitas, dan pemilik akses.
2. Finalisasi Rekap Pengeluaran dan Rekap Pembelian sebagai matrix barang × tanggal dan total agregat.
3. Rapikan Rekap per Area/Pemakai, Rekap Hasil Opname, dan Rekap Stok Minimum terhadap sumber data unit.
4. Tambahkan model/layanan control record untuk Supplier/Mitra dan Kontrol Total setelah definisi sumber disetujui.
5. Bangun Kontrol Fisik dan Rekap Persediaan & HPP Harian sebagai report rentang tanggal, bukan menggandakan halaman input.
6. Validasi sheet KWH dan bangun modul utilitas terpisah.
7. Bangun Pusat Ekspor dari layanan report yang sama; lakukan UAT matrix Excel/PDF terhadap workbook arsip.
8. Rancang antrean Persetujuan gabungan dan Pengaturan Format Cetak/Export setelah gate administrasi disahkan.

**Definition of done:** pengguna dapat mengambil angka dari menu laporan, melihat filter/periode/unit yang membentuknya, membuka baris sumber, dan mengekspor format arsip tanpa angka laporan menjadi saldo kedua atau mengubah ledger.
