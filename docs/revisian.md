# Revisian SIGMA2 — Peta Status per Role & Menu (PRD WMS Gudang v0.4)

Dokumen kerja untuk menyelaraskan **SIGMA2 (Laravel 13)** dengan
`docs/PRD_WMS_Gudang_Multi_Unit_Bisnis_v0.4.md`.

Dokumen ini **peta status**, bukan janji. Sumber kebenaran tetap kode di `app/`, `routes/web.php`, `database/migrations`, dan `database/seeders`.

- Terakhir diperbarui: **2026-12-13**
- Basis snapshot: kode `main` + DB Supabase yang sedang dipakai (bukan DB lokal kosong)
- Status: `[x]` sesuai · `[~]` sebagian · `[ ]` belum ada · `[!]` butuh keputusan bisnis · `[⛔]` memblokir uji manual
- Aksi: **Keep** (pertahankan) · **Adjust** (rapikan) · **Replace** (ganti bertahap) · **Add** (buat baru) · **Delete** (hapus setelah aman)

---

## 0. Ringkasan 1 Menit

| Lapisan | Status | Catatan singkat |
|---|---|---|
| Database | `[~]` | Fondasi stok PRD sudah ada; tabel transaksi masih nama lama; `mutasi_stoks` belum punya unique index idempotensi |
| Migration | `[~]` | 38 migration sudah jalan (batch 1); baseline stok PRD = `2026_12_11_000001_align_stock_erd_with_prd.php`; aman `migrate:fresh`, **jangan** hapus file migration di DB shared |
| Backend | `[~]` | Engine ledger + posting GU sudah benar; masih ada **3 titik tulis stok di luar ledger**; scope unit/403 belum diaudit menyeluruh |
| Frontend | `[~]` | Halaman per role sudah ada; menu Master Data sudah dipecah; beberapa menu PRD belum ada; `_tab-current` masih duplikat |
| Hak akses | `[⛔]` | **Role operasional punya 0 permission di DB** → tidak bisa dipakai uji manual sebelum diperbaiki |

**Kesimpulan:** aplikasi tidak "rusak total", tapi **belum siap diuji manual end-to-end** karena role selain Super Admin tidak punya izin. Setelah blocker itu dibuka, urutan revisi yang benar ada di **§5**.

---

## 1. Blocker Sebelum Uji Manual (kerjakan duluan)

### B1. `[⛔]` Role operasional tidak punya permission

Bukti query DB saat ini:

| Role | Jumlah permission |
|---|---|
| Super Admin | **76** |
| Admin Gudang Store | **0** |
| Admin Gudang Umum | **0** |
| Recording Gudang Umum | **0** |

Penyebab:
- `database/seeders/RolePermissionSeeder.php` hanya memberi permission ke **Super Admin**.
- `PermissionService::synchronizeDefinitions()` hanya **membuat** permission, tidak memberikannya.

Akibat nyata:
- `adminstore`, `admingu`, `recordinggu` login → diarahkan ke `/pending-access`.
- Sidebar kosong karena `MenuService::visibleFor()` dan `@canany` tidak menemukan izin.
- Semua uji manual per role **tidak bisa jalan** sampai izin diberikan.

Pilihan perbaikan (pilih satu):
1. **Cepat (disarankan untuk dev):** beri izin lewat UI **Role & Permission** sebagai Super Admin.
2. **Bisa diulang:** buat `OperationalRolePermissionSeeder` yang idempoten, hanya untuk `local`/`testing`.
3. Manual via tinker `syncPermissions()` per role.

Rekomendasi pembagian izin minimum (sesuai PRD §4):

| Role | Permission inti |
|---|---|
| Admin Gudang Store | `store.dashboard`, `store_stok.*`, `store_penerimaan.*`, `store_pengeluaran.*`, `store_laporan.*`, `barang.read`, `kategori.read`, `satuan.read`, `supplier.read` |
| Recording Gudang Umum | `recording_gu.dashboard`, `recording_gu.stok.read`, `recording_gu.penerimaan.*`, `recording_gu.pengeluaran.*`, `recording_gu.pemindahan.receive`, `recording_gu.retur.*`, `admin_gu.stok_opname.*` (sementara, sampai opname punya izin recording sendiri) |
| Admin Gudang Umum | `admin_gu.*`, `barang.read`, `kategori.read`, `satuan.read`, `supplier.read`, `area.read` (tambah `area.create/update` bila AdminGU boleh kelola divisi) |

> Catatan struktur: PRD §4.3 menaruh **opname harian di RecordingGU**, tetapi route/permission opname sekarang milik `admin_gu.stok_opname.*`. Untuk sekarang beri izin tersebut ke RecordingGU; jangka panjang buat permission `recording_gu.stok_opname.*` dan pindahkan menu (lihat §2.3).

### B2. `[⛔]` Password `superadmin` di DB ini bukan `password`

- `adminstore`, `admingu`, `recordinggu` = `password` (terverifikasi).
- `superadmin` = hash berbeda, **bukan** `password`.

Aksi: reset password superadmin lewat tinker/DB lokal, atau login pakai user yang diketahui. Jangan asumsikan `password` untuk superadmin saat uji manual.

### B3. `[~]` Kuirk server lokal

Di environment ini `php artisan serve` tidak memuat `.env` (muncul 500 `APP_KEY` / DB default). Workaround yang terbukti:

```bash
cd public
php -S 127.0.0.1:8123 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

Cek juga `composer run dev` sebelum menyalahkan kode.

### B4. `[~]` Seed tidak otomatis

- `composer setup` **tidak** menjalankan seeder.
- `php artisan db:seed` meminta username/password Super Admin (interaktif).
- Seeder demo (`adminstore`, `admingu`, `recordinggu`) hanya jalan di `local`/`testing`.

Aksi: siapkan urutan seed yang terdokumentasi (§6.1) sebelum uji manual.

---

## 2. Peta Menu per Role (inti revisian)

Kolom:
- **BE** = backend (route/controller/service)
- **FE** = frontend (blade/komponen/menu)
- **DB** = tabel/kolom/index pendukung

### 2.1 SUPERADMIN (PRD §4.1)

| # | Menu PRD | Halaman/route sekarang | BE | FE | DB | Status | Aksi |
|---|---|---|---|---|---|---|---|
| 1 | Dashboard Global | `admin.dashboard` | ada | ada | - | `[x]` | Keep |
| 2 | Unit Bisnis | `admin.unit-bisnis.*` | ada | ada | `unit_bisnis`, `user_unit_bisnis` | `[x]` | Keep |
| 3 | Pengguna | `admin.users.*` | ada | ada | `users` | `[x]` | Keep |
| 4 | Role & Permission | `admin.roles.*` | ada | ada | `roles`, `permissions`, pivot | `[x]` | Keep + **pakai untuk B1** |
| 5 | Master Data Global — Barang | `master.barang.*` | ada | ada | `master_barangs`, `barangs` | `[x]` | Keep |
| 5a | — Kategori | `master.kategori.*` | ada | ada | `kategori_barangs` | `[x]` | Keep |
| 5b | — Satuan | `master.satuan.*` | ada | ada | `satuans` | `[x]` | Keep |
| 5c | — Supplier | `master.supplier.*` | ada | ada | `suppliers` | `[x]` | Keep |
| 5d | — Divisi Peminta | `master.area.*` | ada | ada | `divisi_pemintas` | `[x]` | Keep |
| 6 | Activity Log | `admin.activity-log.*` | ada | ada | `audit_logs` | `[x]` | Keep |
| 7 | Pengaturan Sistem | **belum ada** | tidak | tidak | belum ada | `[ ]` | **Add** (scope minimum: identitas app, default stok/HPP, periode) |
| — | Pemulihan Database (di luar PRD) | `admin.system-recovery.*` | ada | ada | - | `[x]` | Keep |

Catatan:
- Submenu Master Data sudah 1 grup sidebar dengan 5 entri, permission tetap per entity (`barang.*`, `kategori.*`, `satuan.*`, `supplier.*`, `area.*`).
- URL lama `?tab=supplier|kategori|satuan|area` sudah dialihkan ke route submenu (kanonik).

### 2.2 ADMINSTORE (PRD §4.2)

| # | Menu PRD | Halaman/route sekarang | BE | FE | DB | Status | Aksi |
|---|---|---|---|---|---|---|---|
| 1 | Dashboard Store | `store.dashboard` | ada | ada | - | `[x]` | Keep |
| 2 | Master Data Global (sesuai izin) | `master.*` | ada | ada | master tables | `[~]` | Adjust: **izin role masih 0** (B1) |
| 3 | Supplier | `master.supplier.index` | ada | ada | `suppliers` | `[~]` | Adjust: pastikan izin `supplier.read` diberikan |
| 4 | Pembelian dari Supplier | **belum ada** | tidak | tidak | `pembelians` belum ada | `[ ]` | **Add** (PO + approval; lihat §7 keputusan) |
| 5 | Penerimaan Barang | `store.penerimaan.*` | ada, posting via ledger | ada (supplier, harga, metode bayar, multi-group) | `penerimaan_barang_stores` + `_details` | `[~]` | Adjust: `po_referensi` masih **selalu null**; belum ada tautan PO |
| 6 | Pengeluaran Barang — ke unit lain | `store.pengeluaran.*`, `store.permintaan.*` | ada | ada | `permintaan_barangs`, `transfer_barangs` | `[~]` | Adjust/Replace: status & UI |
| 6a | — ke karyawan/internal | tercampur di pemindahan (`penerima` = user) | ada sebagian | ada sebagian | `transfer_barangs` | `[~]` | Adjust: pisahkan konsep "transfer unit" vs "serah ke karyawan" |
| 7 | Transfer Antarunit (formal) | `store.pengeluaran.pemindahan.*` | ada | ada | `transfer_barangs` (1 baris per item) | `[~]` | **Replace bertahap**: `DRAFT → SENT/IN_TRANSIT → RECEIVED` + bukti |
| 8 | Stok Store | `store.stok.index` | ada | ada | `stoks`, `mutasi_stoks` | `[x]` | Keep (ledger) |
| 9 | Kartu Stok / Mutasi | `store.stok.kartu` + modal | ada | ada | `mutasi_stoks` | `[x]` | Keep |
| 10 | Stok Opname Store | **belum ada** | tidak | tidak | `stok_opnames` ada, tapi dipakai GU | `[ ]` | **Add** (snapshot qty sistem + selisih + apply) |
| 11 | Laporan Pembelian/Penerimaan/Pengeluaran/Stok | `store.laporan.*` | ada | ada | query transaksi | `[~]` | Adjust: jenis laporan terbatas; belum ada rekap periode pembelian/pengeluaran |

Catatan BE:
- Penerimaan Store dan pemindahan Store **sudah** posting lewat `StockLedgerService` — jangan diubah ke jalur lain.
- `store.permintaan.index` dan `store.katalog.index` **tidak punya entri sidebar**; hanya bisa diakses dari link dalam halaman/direct URL. Perlu keputusan: jadikan submenu atau tetap tersembunyi.

### 2.3 RECORDINGGU (PRD §4.3)

| # | Menu PRD | Halaman/route sekarang | BE | FE | DB | Status | Aksi |
|---|---|---|---|---|---|---|---|
| 1 | Dashboard Gudang Umum | `unit-bisnis.recording-gu.dashboard` | ada | ada | - | `[x]` | Keep |
| 2 | Penerimaan Barang | `unit-bisnis.recording-gu.penerimaan.*` | ada + posting ledger | ada | `penerimaan_units` + detail; `penerimaan_pemindahan_units` | `[x]` | Keep |
| 3 | Pengeluaran Barang | `unit-bisnis.recording-gu.pengeluaran.*` | ada + posting ledger | ada | `pengeluaran_units` + detail | `[x]` | Keep |
| 4 | Pengembalian Barang Sisa | `...pengeluaran.pengembalian.store`, menu "Pengembalian Sisa" | ada | ada (tergabung halaman pengeluaran) | `pengembalian_units` (per baris, **tanpa header/detail**) | `[~]` | **Adjust**: pisahkan menu/halaman retur + kondisi barang |
| 5 | Stok Opname Harian | route `unit-bisnis.admin-gu.stok-opname.*` | ada | ada | `stok_opnames` + `stok_opname_details` | `[~]` | **Adjust ownership**: PRD menaruh di RecordingGU; sekarang menu+izin milik AdminGU |
| 6 | Rekomendasi Kebutuhan Barang | **belum ada** | tidak | tidak | belum ada | `[ ]` | **Add** (dari opname/minimum stok) |
| 7 | Draft Dokumen PO | **belum ada** | tidak | tidak | `pembelians` belum ada | `[ ]` | **Add** setelah keputusan pembuat/penyetuju PO |
| 8 | Stok Saat Ini | `unit-bisnis.stok.index` (read-only `recording_gu.stok.read`) | ada | ada | `stoks` | `[x]` | Keep |
| 9 | Kartu Stok / Mutasi | `unit-bisnis.stok.kartu` + modal | ada | ada | `mutasi_stoks` | `[~]` | Adjust: belum ada entri menu khusus |
| 10 | Riwayat Transaksi | **belum ada** | tidak | tidak | - | `[ ]` | **Add** (agregasi penerimaan/pengeluaran/retur/opname) |

Catatan:
- RecordingGU **tidak boleh** mengedit stok; route edit/delete stok dijaga `admin_gu.stok.update|delete`.
- Halaman pengeluaran RecordingGU sudah punya endpoint requester/divisi dan retur; refactor harus mempertahankan route lama agar link tidak putus.

### 2.4 ADMINGU (PRD §4.4)

| # | Menu PRD | Halaman/route sekarang | BE | FE | DB | Status | Aksi |
|---|---|---|---|---|---|---|---|
| 1 | Dashboard AdminGU | `unit-bisnis.admin-gu.dashboard` | ada | ada | - | `[x]` | Keep |
| 2 | Master Data Global (sesuai izin) | `master.*` | ada | ada | master tables | `[~]` | Adjust: izin role masih 0 (B1) |
| 3 | Master Divisi & Penerima | `master.area.*` + endpoint requester di Recording | ada | ada | `divisi_pemintas` | `[~]` | Adjust: CRUD requester sekarang di route RecordingGU; beri akses/izin yang jelas |
| 4 | Data Pembelian/Penerimaan | `...rekonsiliasi-penerimaan.*` | ada | ada | `penerimaan_units` | `[~]` | Adjust: belum ada rekap pembelian; hanya rekonsiliasi |
| 5 | Pencatatan / Rekap Pengeluaran | `...rekonsiliasi-pengeluaran.*` | ada | ada | `pengeluaran_units` | `[~]` | Adjust: belum ada rekap periode |
| 6 | Perhitungan Persediaan & HPP | engine ledger ada | ada | belum ada layar periode | `hpp_histories` **0 baris**, `periode_stok` **0 baris** | `[~]` | **Add/Adjust**: layar HPP + histori HPP per transaksi |
| 7 | Rekap Pembelian | **belum ada** | tidak | tidak | butuh data PO/penerimaan | `[ ]` | **Add** |
| 8 | Rekap Pengeluaran | **belum ada** | tidak | tidak | - | `[ ]` | **Add** |
| 9 | Stok Akhir & Nilai Persediaan | stok + laporan | ada sebagian | ada sebagian | `stoks.nilai_persediaan` | `[~]` | Adjust: nilai per periode + status periode |
| 10 | Stok Fisik & Selisih | `...stok-opname.*` + PDF berita acara | ada | ada | `stok_opnames` | `[~]` | Adjust: snapshot qty sistem + approval final |
| 11 | Laporan Periode | `unit-bisnis.admin-gu.laporan.*` | ada | ada | - | `[~]` | Adjust: belum ada closing/reopen periode (PRD 10.10) |
| 12 | Rekonsiliasi & Koreksi | rekonsiliasi penerimaan/pengeluaran | ada | ada | - | `[~]` | Adjust: pastikan koreksi lewat ledger + audit log, bukan edit saldo |
| 13 | KWH (opsional) | **belum ada** | tidak | tidak | `kwh_catatans` ada | `[!]` | Keputusan: masuk WMS atau modul terpisah |

---

## 3. Status per Lapisan

### 3.1 Database (43 tabel public, ±30 tabel domain)

Sudah sesuai PRD:
- `stoks` = saldo per `(unit_bisnis_id, barang_id, lokasi_id)`.
  - Unique index: `stoks_unit_barang_lokasi_unique` + `stoks_unit_barang_nolokasi_unique` (partial).
  - Kolom uang: `nilai_persediaan numeric(20,4)`, `hpp_berjalan numeric(20,6)`.
- `mutasi_stoks` = ledger; sudah punya `arah`, `nilai_mutasi`, `saldo_nilai_setelah`, `sumber_detail_id`, `status`, `posted_at`.
- `hpp_histories`, `periode_stok`, `saldo_stok_periode` sudah ada (struktur).
- `audit_logs` ada; `causer_*` nullable.
- Master global + item: `master_barangs` (25 baris) → `barangs` (21 baris, `master_barang_id`, `scope`). Ini kompatibel dengan konsep "master global" PRD; `barangs.scope` adalah tambahan.

Belum sesuai / perlu revisi:
- `[ ]` `mutasi_stoks` **belum punya unique index** `(referensi_type, referensi_id, sumber_detail_id)` → race dobel posting masih mungkin.
- `[ ]` `stoks.hpp_terakhir numeric(15,2)` vs `hpp_berjalan numeric(20,6)` → presisi tidak seragam.
- `[ ]` Tabel transaksi masih nama lama, bukan PRD §8:
  `penerimaan_units`, `penerimaan_barang_stores`, `pengeluaran_units`, `pengembalian_units`, `transfer_barangs`, `permintaan_barangs`, `stok_opnames`.
- `[ ]` `pengembalian_units` tidak punya header/detail (satu baris = satu item) → tidak sesuai `pengembalians` + `detail_pengembalians`.
- `[ ]` `transfer_barangs` menyimpan `barang_id` di baris header (satu dokumen = satu barang) → tidak sesuai `transfer_stoks` + detail.
- `[ ]` `penerimaan_barang_stores` masih menyimpan `barang_id` di header + `embedding_search` → sisa desain lama; aman dibiarkan sampai Phase 2, tapi jangan ditiru.
- `[ ]` `hpp_histories` dan `periode_stok` **kosong** → fitur HPP/periode belum benar-benar dipakai.
- `[ ]` Index transaksi (unit, tanggal, nomor, status, barang) belum diaudit lengkap (PRD 10.1).

Isi DB saat ini (bukan data produksi):
- 4 user, 4 role, 76 permission, 3 unit bisnis.
- 21 `barangs`, 23 baris `stoks`, semuanya qty > 0.
- 23 `mutasi_stoks`, 0 `hpp_histories`, 0 `periode_stok`.
- Transaksi: 3 `penerimaan_barang_stores`, 3 `transfer_barangs`, 9 `permintaan_barangs`; penerimaan/pengeluaran/opname GU masih 0.

### 3.2 Migration

- 38 file migration, semuanya sudah tercatat di DB (batch 1).
- Baseline stok PRD: `2026_12_11_000001_align_stock_erd_with_prd.php`.
- `composer setup` menjalankan `migrate --force` **tanpa** seed.
- Aman untuk dev: `migrate:fresh` (data boleh hilang).
- **Jangan hapus file migration** selama DB shared/Supabase masih memakai history lama.
- Migration berikutnya yang dibutuhkan (belum dibuat):
  1. Unique index idempotensi `mutasi_stoks`.
  2. Index transaksi (unit/tanggal/nomor/status/barang).
  3. Kolom `posted_by`, `updated_by`, `posted_at` di tabel transaksi (PRD 10.6).
  4. Phase 2: tabel PRD (`pembelians`, `penerimaans`, `pengeluarans`, `pengembalians`, `transfer_stoks`) + migrasi data.

### 3.3 Backend

Sudah benar:
- `StockLedgerService` = satu-satunya engine saldo + mutasi + HPP moving average.
- `GuStockPostingService` = bridge posting GU idempoten (delta sync) dan dipakai 6 service GU.
- Store penerimaan/pengeluaran/pemindahan sudah memanggil ledger.
- Pemisahan izin per route (`permission:...`) dan `PermissionAccess` + `Gate::before` untuk Super Admin.
- Menu + permission dari satu sumber: `MenuService::definitions()`.

Masih bermasalah (P0):
1. `[ ]` **Tulis stok di luar ledger**
   - `app/Services/MasterData/MasterBarangService.php` (~419–444 dan 435): create/nonaktifkan `Stok` langsung; tidak cek qty.
   - `app/Services/Store/StokService.php` (~226–292): ubah `lokasi_id` baris saldo langsung, lalu buat `MutasiStok` qty 0; HPP bisa tertimpa.
   - Aksi: tambah `ensureStockSlot()`, `removeStockSlots()`, `relocateItem()` di `StockLedgerService`, lalu panggil dari sana.
2. `[ ]` **Hapus stok tanpa cek saldo**
   - `MasterBarangService` menonaktifkan stok (`is_aktif=false`) walau qty > 0 → daftar kosong, total ledger tetap.
   - Aksi: tolak nonaktif/hapus jika saldo ledger ≠ 0, atau pakai flag akses terpisah.
3. `[ ]` **Harga di form Unit menimpa HPP**
   - `resources/views/unit-bisnis/stok/edit.blade.php` mengirim `harga_satuan`; service menimpa `hpp_terakhir` tanpa `hpp_histories`.
   - Aksi: HPP hanya berubah lewat penerimaan/koreksi HPP resmi.
4. `[ ]` **Idempotensi belum tahan race**
   - Delta sync menghitung `SUM(qty_perubahan)` lalu menulis; tanpa unique index + `lockForUpdate`, dua verifikasi bersamaan bisa dobel.
5. `[ ]` **Kebijakan stok negatif tersebar**
   - `allowNegative` dikirim per pemanggilan; perlu satu kebijakan terpusat (PRD 6.3 & §12).
6. `[ ]` **Scope unit / 403 cross-unit belum diaudit**
   - Route legacy `/transaksi/*`, `/quick-add/*`, `/api/quick-add/*` masih aktif; pastikan tidak jadi bypass.
7. `[~]` **Atomisitas posting**
   - Banyak service sudah `DB::transaction`; perlu audit final agar header + detail + mutasi + saldo + HPP selalu satu transaksi.

### 3.4 Frontend

Sudah benar:
- Komponen stok bersama: `resources/views/gudang/stok/` (6 file) dipakai wrapper Store/Unit.
- Capability split Store (tanpa HPP) vs Unit (dengan HPP) di komponen stok.
- Toolbar pencarian/filter memakai `<x-search.filter-bar>` + `liveFilter`.
- Sidebar digerakkan `MenuService` (grup: Administrasi Sistem, Master Data, Operasional Store, Admin Gudang Umum, Recording Gudang Umum).

Belum / risiko:
- `[⛔]` Sidebar role operasional kosong karena izin 0 (B1).
- `[ ]` Duplikasi `_tab-current.blade.php` Store vs Unit (jangan timpa file Unit yang sedang dimodifikasi).
- `[ ]` `resources/views/unit-bisnis/stok/realtime.blade.php` = kandidat orphan (tidak direferensikan; `realtime.css` tetap dipakai `index.blade.php`).
- `[ ]` Menu belum lengkap: Pengaturan Sistem, Riwayat Transaksi, Rekomendasi Kebutuhan, Draft PO, rekap periode, KWH.
- `[ ]` `store.permintaan` dan kartu stok belum jadi entri sidebar.
- `[ ]` Format angka/tanggal `id-ID` dan presisi decimal belum konsisten di semua tampilan nilai.
- `[ ]` Beberapa aksi POST belum punya proteksi double-submit di level UI.

---

## 4. Hapus / Jangan Hapus

> Aturan: cek referensi dulu (`rg`), ganti pemakai, smoke check, baru hapus. Jangan hapus karena "kelihatan tidak dipakai".

| Item | Kondisi | Keputusan | Prasyarat |
|---|---|---|---|
| `resources/views/unit-bisnis/stok/realtime.blade.php` | tidak direferensikan | **Delete** setelah dicek | `realtime.css` tetap dipakai `index.blade.php` — jangan hapus CSS |
| `_tab-current` Store vs Unit | duplikat | **Replace** dengan komponen bersama | tunggu file Unit stabil (user masih memodifikasi) |
| Wrapper `store/stok/_modals`, `_tab-import`, `_tab-lokasi` (+ Unit) | masih dipakai | **Keep** | sudah memanggil komponen bersama; hapus hanya jika include konsisten |
| `KategoriController::index`, `SatuanController::index` | sudah digantikan route submenu | **Sudah dihapus** | - |
| Tabel transaksi lama | masih dipakai route/service/view | **Keep** sampai Phase 2 | mapping + rewrite + migrasi data selesai |
| File migration lama | DB punya 38 baris history | **Keep** | hanya aman dihapus jika baseline PRD resmi dipakai + DB di-reset |
| `penerimaan_barang_store_details` (0 baris) | tabel ada, dipakai kode | Keep | kosong bukan berarti mati |
| `penerimaan_pemindahan_units` (0 baris) | dipakai flow transfer | Keep | - |
| `master_barangs` | master global, dipakai import & master | **Keep** | bukan duplikat `barangs`; relasinya 1→N |
| `barangs.scope` | kolom tambahan | Keep sementara | perlu keputusan Phase 2 apakah dipertahankan |
| Nama folder `admin-gudang-umum` | legacy naming | Keep/rename bertahap | rename butuh update banyak view/route |
| Permission special-case `admin.gudang` / `admin.permissions` | kompatibilitas | Keep sementara | hapus hanya jika yakin tidak ada DB lama yang memakainya |

Yang **dipastikan bukan** sisa arsitektur Gudang lama:
- Tidak ada `App\Models\Gudang`, `GudangSeeder`, `ActiveGudangResolver`, route `admin.gudang.*`.
- "Gudang" yang tersisa hanya penamaan folder/route konteks unit.

---

## 5. Urutan Mulai (disarankan)

### Tahap 0 — Buka akses uji manual `[⛔ blocker]`
Tujuan: role operasional bisa login dan melihat menu.
- Beri permission per role (§B1).
- Reset password superadmin (§B2) atau siapkan user uji.
- Pastikan 3 unit + assignment user benar.
- **Selesai bila:** `adminstore`, `admingu`, `recordinggu` tidak lagi diarahkan ke `/pending-access` dan sidebar masing-masing muncul.

### Tahap 1 — Integritas ledger (P0)
Tujuan: tidak ada lagi tulis stok di luar engine.
- `StockLedgerService`: `ensureStockSlot()`, `removeStockSlots()`, `relocateItem()`.
- Refactor `MasterBarangService` (create/nonaktif/delete stok) ke method ledger.
- Refactor `Store\StokService::updateUnitBarang` ke `relocateItem()`.
- Hentikan `harga_satuan` form Unit menimpa `hpp_terakhir`.
- **Selesai bila:** pindah rak menghasilkan 2 mutasi (keluar–masuk) dengan nilai benar; edit harga tidak mengubah HPP; unit tanpa saldo tidak bisa "menghilangkan" stok.

### Tahap 2 — Idempotensi & atomisitas
- Unique index `mutasi_stoks (referensi_type, referensi_id, sumber_detail_id)`.
- `lockForUpdate` per dokumen saat posting/verifikasi.
- Audit `DB::transaction` di semua posting.
- **Selesai bila:** verifikasi ganda tidak menambah mutasi; posting gagal rollback penuh.

### Tahap 3 — Scope unit & otorisasi
- Audit semua endpoint mutasi: unit aktif + `abort_unless` kepemilikan → **403**, bukan redirect.
- Cek route legacy `/transaksi/*` dan `/quick-add/*`.
- **Selesai bila:** user unit A tidak bisa membaca/mengubah data unit B (403), dan test manual lintas role aman.

### Tahap 4 — Kelengkapan menu (supaya uji manual tidak "nyasar")
- Tambah Pengaturan Sistem.
- Tambah Riwayat Transaksi (Recording GU).
- Jadikan kartu stok/permintaan sebagai entri menu yang jelas.
- Rapikan menu opname: Recording GU vs Admin GU.
- **Selesai bila:** semua menu PRD bisa ditemukan dari sidebar, tanpa direct URL.

### Tahap 5 — Fitur PRD yang belum ada (bertahap)
Prioritas berdasarkan kedekatan dengan flow yang sudah jalan:
1. Stok Opname Store (snapshot + selisih + apply).
2. Retur terpisah + kondisi barang (layak/rusak/karantina).
3. Rekap pembelian/pengeluaran + laporan periode + closing.
4. Layar HPP/persediaan periode + histori HPP.
5. Pembelian/PO + approval (butuh keputusan §7).
6. Rekomendasi kebutuhan + draft PO.
7. KWH (setelah keputusan scope).

### Tahap 6 — Phase 2: unifikasi tabel transaksi
- Mapping kolom → `pembelians/penerimaans/pengeluarans/pengembalians/transfer_stoks` + detail.
- Migrasi data → compatibility layer → cutover → hapus tabel lama.
- **Jangan mulai sebelum Tahap 1–3 selesai** dan keputusan status/HPP final.

### Tahap 7 — Bersih-bersih & QA
- Hapus orphan/duplikat yang sudah aman.
- Test otomatis (setelah user mengganti suite lama).
- Pint, build, `view:cache`/`view:clear`.

---

## 6. Skenario Uji Manual (agar lancar)

### 6.1 Persiapan sekali jalan
1. `php artisan migrate:status` → pastikan 38 migration `Ran`.
2. `php artisan db:seed` atau seed modular; siapkan user demo.
3. Beri permission role (B1).
4. Login Super Admin → cek 3 unit + assignment user.
5. Jalankan server (lihat B3).
6. `npm run build` (aset Vite).

### 6.2 Super Admin
- [ ] Login → dashboard tampil.
- [ ] Unit Bisnis: lihat 3 unit; coba tambah/edit (hati-hati data uji).
- [ ] Pengguna: lihat 4 user + role + unit.
- [ ] Role & Permission: buka tiap role; pastikan izin hasil B1 terlihat.
- [ ] Master Data: buka 5 submenu; `?tab=supplier` dialihkan ke `/master/supplier`.
- [ ] Activity Log: aksi sebelumnya tercatat.
- [ ] (Belum) Pengaturan Sistem.

### 6.3 Alur integrasi Store → Recording GU → Admin GU
Urutan ini yang paling penting untuk uji manual:

1. **Admin Store** — Stok:
   - Buka `store/stok`; cek qty & nilai.
   - Tambah stok awal 1 barang → cek `stoks` naik + `mutasi_stoks` masuk.
2. **Admin Store** — Penerimaan:
   - Buat penerimaan (supplier, harga, qty).
   - Cek: stok naik, HPP berubah, kartu stok menampilkan transaksi.
3. **Admin Store** — Pengeluaran/Pemindahan:
   - Buat pemindahan ke unit Sukahati → status `dikirim`.
   - Cek: stok Store turun, nilai keluar sesuai HPP.
4. **Recording GU** — Konfirmasi Transfer:
   - Terima transfer → cek stok Sukahati naik.
5. **Recording GU** — Pengeluaran:
   - Catat pengeluaran ke divisi/pemakai → cek stok turun + mutasi keluar.
6. **Recording GU** — Pengembalian:
   - Catat retur sisa → cek stok naik kembali.
7. **Admin GU** — Rekonsiliasi:
   - Verifikasi penerimaan & pengeluaran; cek status berubah.
   - Coba verifikasi dua kali → **tidak boleh** menambah mutasi (setelah Tahap 2).
8. **Admin GU** — Opname:
   - Simpan draft, reset, terapkan; cek selisih & mutasi koreksi.
9. **Admin GU** — Laporan:
   - Buka laporan unit, export Excel/PDF; cek angka sama dengan stok.

### 6.4 Checklist angka (jalankan di DB setelah uji)
```sql
-- 1) Saldo cache vs ledger (harus kosong/tidak ada selisih)
with ledger as (
  select unit_bisnis_id, barang_id, sum(qty_perubahan) as qty
  from mutasi_stoks
  group by 1,2
)
select s.unit_bisnis_id, s.barang_id,
       sum(s.qty) as saldo_cache,
       coalesce(l.qty,0) as saldo_ledger
from stoks s
left join ledger l on l.unit_bisnis_id = s.unit_bisnis_id and l.barang_id = s.barang_id
group by 1,2,l.qty
having sum(s.qty) <> coalesce(l.qty,0);
```
```sql
-- 2) Stok nonaktif tapi masih bersaldo (bug B: syncUnitBisnisAccess)
select * from stoks where is_aktif = false and qty <> 0;
```
```sql
-- 3) Duplikasi posting (bug idempotensi)
select referensi_type, referensi_id, sumber_detail_id, count(*)
from mutasi_stoks
group by 1,2,3
having count(*) > 1;
```
```sql
-- 4) Nilai persediaan negatif / anomali
select * from stoks where qty < 0 or nilai_persediaan < 0;
```
```sql
-- 5) Cek HPP tercatat
select count(*) from hpp_histories;
```

### 6.5 Checklist frontend
- [ ] Sidebar tiap role hanya menampilkan menu yang diizinkan.
- [ ] Tidak ada error console saat pindah halaman (Turbo).
- [ ] Modal stok (tambah/edit/kartu/lokasi) terbuka & menutup bersih.
- [ ] Filter/pencarian berjalan tanpa reload penuh.
- [ ] Angka nilai memakai format `id-ID` dan tidak kehilangan presisi.

---

## 7. Keputusan Bisnis yang Masih Menunggu (PRD §12)

| # | Pertanyaan | Dampak |
|---|---|---|
| 1 | Stok negatif dilarang total atau boleh untuk kondisi tertentu? | `allowNegative` di ledger, validasi pengeluaran |
| 2 | Nilai retur memakai HPP saat keluar? | `pengembalians`, HPP |
| 3 | Nilai transfer Store → Unit ikut HPP Store? | posting transfer, laporan |
| 4 | AdminGU hanya rekonsiliasi atau boleh input transaksi? | izin, pencegahan duplikasi |
| 5 | Siapa pembuat & penyetuju PO? | modul pembelian/PO |
| 6 | Qty real neto setelah retur atau retur dipisah? | struktur penerimaan |
| 7 | KWH masuk WMS atau modul terpisah? | scope, menu, tabel |
| 8 | HPP dihitung per transaksi atau per hari? | `hpp_histories`, periode |

Jawaban ini **memblokir** Tahap 5–6. Tahap 0–4 bisa jalan tanpa menunggu.

---

## 8. Log Perubahan

### 2026-12-13 — Reorganisasi dokumen per role & menu
- Dokumen ditulis ulang mengikuti struktur role PRD §4 (Super Admin, Admin Store, Recording GU, Admin GU).
- Ditambahkan status per lapisan (DB, migration, backend, frontend), blocker uji manual, daftar hapus/jangan hapus, urutan mulai, dan skenario uji manual.
- Ditemukan blocker baru: **role operasional 0 permission** di DB (hanya Super Admin 76), sehingga uji manual per role belum bisa jalan.

### 2026-12-12 — Submenu Master Data per entity
- `MenuService` dipecah dari 1 entri menjadi 5 entri grup "Master Data": Master Barang, Kategori Barang, Satuan Barang, Supplier, Divisi Peminta. Nama permission tidak berubah.
- Route baru: `master.kategori.index`, `master.satuan.index`, `master.supplier.index`, `master.area.index`.
- `MasterBarangController` mendapat `kategori/satuan/supplier/area` + `renderPage()`; `index()` mengalihkan `?tab=...` ke route submenu.
- Redirect CRUD dipindahkan ke route submenu; `KategoriController::index` & `SatuanController::index` dihapus.
- Smoke test runtime: 5 halaman 200, `?tab=supplier` → 302 `/master/supplier`, tanpa error log baru.
