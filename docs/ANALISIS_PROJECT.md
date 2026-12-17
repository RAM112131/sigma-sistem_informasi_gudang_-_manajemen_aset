# Analisis Konsep Unit Bisnis di Kode dan Perbandingan dengan PRD

## Ruang Lingkup dan Dasar Pembandingan

Analisis ini menilai konsep unit bisnis pada kode aplikasi: data unit, penempatan pengguna, pemisahan stok dan transaksi, lokasi, serta alur antarunit. Berkas test, vendor, dan node_modules tidak diperiksa, sesuai permintaan.

PRD v0.4 yang disebut dalam arahan lokal tidak ditemukan di `docs/`. Dokumen yang tersedia adalah `docs/PRD_WMS_Gudang_Multi_Unit_Bisnis_v0.8.md`, berstatus draf untuk validasi pemilik proses (baris 5). Karena itu, temuan di bawah membandingkan kode dengan draf v0.8, bukan menganggap v0.8 sebagai keputusan final.

## Kesimpulan Singkat

Kode sudah memiliki fondasi multi-unit: master `unit_bisnis`, penugasan unit pada relasi role-pengguna, dan `unit_bisnis_id` pada stok maupun banyak transaksi. Ini sejalan dengan gagasan PRD bahwa saldo dan transaksi harus terpisah per unit.

Namun, konsep tersebut belum konsisten dengan draf PRD:

- Jenis unit tidak menjadi data terstruktur; pemilihan Store atau GU ditentukan dari kata “store” pada nama unit.
- Kode barang memiliki kolom `scope` untuk memisahkan katalog Store dan unit bisnis, sedangkan PRD menetapkan master barang global.
- Saldo stok menyimpan lokasi, tetapi batas uniknya hanya unit + barang, bukan unit + barang + lokasi.
- Beberapa alur dan pemilik pencatatan transaksi GU di kode berbeda dari baseline v0.8.

**Dampak utama:** bila unit baru ditambahkan, nama unit diganti, atau satu barang disimpan di beberapa lokasi, aturan bisnis dapat memilih cakupan yang keliru atau tidak mampu mencatat saldo yang dipisah sesuai kebutuhan. Perbedaan alur pencatatan juga berisiko membuat petugas lapangan dan AdminGU memakai proses yang tidak sama dengan proses yang disetujui.

## Temuan Perbandingan

### 1. Data master unit bisnis

**🔧 UBAH — sebagian sesuai.** Kode menyimpan kode, nama, keterangan, status aktif, dan penghapusan lunak pada `unit_bisnis`. Model juga menghubungkan unit ke pengguna, divisi, lokasi, stok, dan transaksi. Fondasi ini sesuai dengan PRD yang menjadikan unit bisnis pemilik data operasional.

PRD v0.8 juga mencantumkan jenis unit dan alamat. Keduanya tidak ada pada skema maupun daftar atribut yang dapat disimpan model. Seeder master mencoba mengirim `jenis` dan `alamat`, tetapi tabel/model tidak menyediakan kolom tersebut. Akibatnya, jenis unit tidak dapat dipakai sebagai sumber klasifikasi yang persisten.

**Kenapa penting / dampak:** data “Store” atau “Gudang Umum” seharusnya menjadi atribut unit, bukan kesimpulan dari nama. Tanpa atribut tersebut, perubahan nama dapat mengubah cara aplikasi memperlakukan unit.

**Lokasi:** `database/migrations/2026_01_01_000001_create_unit_bisnis_table.php` (baris 13–22); `app/Models/UnitBisnis.php` (baris 20–33); `app/Services/SuperAdmin/UnitBisnisService.php` (baris 53–64, 86–105); `database/seeders/UnitBisnisMasterSeeder.php` (baris 14–30). Pembanding: PRD v0.8 §8.1, baris 486–501.

### 2. Penempatan pengguna pada unit melalui role

**✅ SESUAI — pada struktur dasarnya.** Migrasi menambahkan `unit_bisnis_id` nullable pada tabel penghubung role-pengguna Spatie `model_has_roles`; model pengguna membaca nilai tersebut. Ini mengikuti maksud PRD: cakupan pengguna ditempel pada penugasan role dan tidak memakai tabel `user_unit_bisnis` terpisah.

**🔧 UBAH — aturan penugasannya belum selengkap kebutuhan.** `UserService` mengharuskan tepat satu unit untuk setiap role non-Super Admin dan hanya memberi cakupan global kepada Super Admin. Validasi ini tidak memeriksa apakah role tertentu cocok dengan jenis unit yang dipilih. Formulir juga tidak dapat memasang role yang sama ke beberapa unit sekaligus.

**Kenapa penting / dampak:** akun dapat diberi role operasional pada unit yang salah; pengguna yang memang perlu memegang role sama pada lebih dari satu unit tidak dapat direpresentasikan lewat formulir saat ini. Hak akses unit harus dibaca sebagai pasangan role dan unit, bukan sekadar daftar unit milik pengguna.

**Lokasi:** `database/migrations/2026_01_01_000002_add_unit_bisnis_id_to_model_has_roles_table.php` (baris 12–20); `app/Models/User.php` (baris 55–65); `app/Services/SuperAdmin/UserService.php` (baris 247–333). Pembanding: PRD v0.8 §8.1, baris 527–544.

### 3. Cara aplikasi memilih unit aktif

**🔧 UBAH — pemilihan unit bergantung pada nama dan memiliki fallback.** `UnitBisnisContextResolver` membedakan Store dengan mencari kata “store” pada nama; unit lain dianggap cakupan GU. Jika tidak menemukan unit yang cocok, resolver dapat memilih unit aktif default. Selain itu, `requestedUnitId` yang tidak cocok dengan unit terpasang masih dapat dicari sebagai unit aktif pada jalur fallback.

Resolver juga menyediakan `userCanAccessUnit`, tetapi pemilihan konteks (`resolve`) dan pemeriksaan hak akses merupakan dua hal yang terpisah. Karena beberapa controller memanggil resolver untuk memperoleh unit konteks, pemanggil tetap harus memastikan otorisasi unit dilakukan secara tegas dan tidak mengandalkan nilai fallback sebagai bukti akses.

**Kenapa penting / dampak:** nama unit dapat berubah atau unit baru dapat ditambahkan tanpa cocok dengan aturan kata “store”. Fallback juga dapat menghasilkan konteks yang bukan unit penugasan pengguna; jika dipakai tanpa pemeriksaan akses terpisah, pengguna bisa diarahkan ke konteks operasional yang salah. Dampak akses pada setiap endpoint belum dapat dipastikan dari resolver saja.

**Lokasi:** `app/Services/Shared/UnitBisnisContextResolver.php` (baris 14–88, 91–126); contoh pemakaian `app/Http/Controllers/UnitBisnis/RecordingGudangUmum/PengeluaranController.php` (baris 26–47) dan `app/Http/Controllers/UnitBisnis/AdminGudangUmum/LembarKerjaController.php` (baris 29–44). Pembanding: PRD v0.8 §3 dan §10 butir 7.

### 4. Master barang tidak sepenuhnya global

**🔧 UBAH — berbeda dari konsep PRD.** Kode barang memiliki kolom `scope` dengan nilai seperti `store` dan `unit_bisnis`; seeder juga membagi barang ke dua kelompok itu, dan pencarian master memfilter berdasarkan scope. Kode barang memang unik global, tetapi katalog yang ditampilkan dan digunakan tidak sepenuhnya satu master lintas unit.

PRD menetapkan `barangs` sebagai master global dan memisahkan saldo melalui stok per unit/lokasi, tanpa tabel atau aktivasi barang per unit. Kolom `scope` bukan tabel `barang_unit_bisnis`, tetapi dalam penggunaan saat ini tetap berfungsi membatasi katalog menurut kelompok.

**Kenapa penting / dampak:** barang yang sama dapat terlihat sebagai dua entri atau tidak tersedia di katalog unit lain; laporan dan pencatatan lintas-unit berisiko kehilangan konsistensi master.

**Lokasi:** `database/migrations/2026_01_01_000006_create_barangs_table.php` (baris 13–28); `app/Models/Barang.php` (baris 20–24, 122–125); `app/Services/MasterData/MasterBarangService.php` (baris 302, 318); `app/Services/Shared/QuickAddService.php` (baris 37–40, 91–95); `database/seeders/BarangSeeder.php` (baris 31–51). Pembanding: PRD v0.8 §2.1, §5.1, dan §7.1.

### 5. Saldo per lokasi belum menjadi kunci unik

**🔧 UBAH — berbeda dari rancangan saldo PRD.** Tabel `stoks` sudah menyimpan `unit_bisnis_id`, `barang_id`, dan lokasi nullable, tetapi batas uniknya hanya `(unit_bisnis_id, barang_id)`. Dengan demikian, satu barang hanya dapat memiliki satu baris saldo per unit, walaupun model bisnis membutuhkan saldo barang yang sama pada beberapa lokasi.

**Kenapa penting / dampak:** pemindahan barang antar-lokasi tidak dapat direpresentasikan sebagai dua saldo terpisah untuk barang/unit yang sama; lokasi berisiko hanya menjadi label pada satu saldo agregat.

**Lokasi:** `database/migrations/2026_01_01_000010_create_stoks_table.php` (baris 15–28); `app/Models/Stok.php` (baris 21–49). Pembanding: PRD v0.8 §8.3, baris 635–649, dan §10 butir 12.

### 6. Pergerakan antarunit memakai modul transfer terpisah

**🔧 UBAH — hanya jika baseline v0.8 disahkan.** Kode mempunyai tabel dan alur `transfer_stoks`, termasuk status pengiriman dan penerimaan; rute Store juga menyediakan aksi transfer. PRD v0.8 justru menetapkan bahwa barang Store ke GU dicatat sebagai pengeluaran Store, lalu penerimaan aktual GU dicatat terpisah dengan referensi ke dokumen Store—tanpa tabel transfer khusus.

**Kenapa penting / dampak:** bila dua pola hidup bersamaan, pengguna dapat bingung dokumen mana yang mengurangi stok Store dan menambah stok GU, serta bagaimana mencegah pencatatan ganda. Namun, PRD yang tersedia masih berstatus draf, sehingga alur kode lama tidak boleh langsung dihapus sebelum pemilik proses mengonfirmasi baseline.

**Lokasi:** `database/migrations/2026_01_01_000018_create_transfer_stoks_table.php` (baris 13–30); `routes/web.php` (baris 202–219); `app/Services/Store/TransferStokService.php` (baris 64–112, 135–178). Pembanding: PRD v0.8 §5.5, §8.9, dan §12.1 butir 8.

### 7. Pemilik input transaksi GU berbeda

**🔧 UBAH — bertentangan dengan baseline peran v0.8.** PRD menyebut AdminGU sebagai satu-satunya pencatat sistem transaksi GU dan RecordingGU sebagai pelaksana fisik/pemberi bukti. Kode menyediakan endpoint POST pengeluaran dan pengembalian pada area RecordingGU; pengeluaran diarahkan ke antrean rekonsiliasi AdminGU. Ini adalah alur pencatatan awal oleh RecordingGU, bukan sekadar monitoring read-only.

**Kenapa penting / dampak:** pemisahan tugas yang disetujui PRD tidak tercermin di aplikasi. Bisa muncul input ganda atau perbedaan tanggung jawab antara petugas fisik dan pencatat resmi.

**Lokasi:** `routes/web.php` (baris 350–368); `app/Http/Controllers/UnitBisnis/RecordingGudangUmum/PengeluaranController.php` (baris 42–70); `app/Http/Controllers/UnitBisnis/PengembalianController.php` (baris 43–55). Pembanding: PRD v0.8 §3.1, baris 140–145, dan §4.3.

## Ringkasan Status

| Area | Hasil |
|---|---|
| Unit sebagai induk stok, lokasi, divisi, dan transaksi | ✅ SESUAI secara konsep dasar |
| Penugasan unit melalui role, tanpa tabel pengguna-unit terpisah | ✅ SESUAI secara struktur |
| Data jenis unit dan penentuan Store/GU | 🔧 UBAH |
| Validasi role terhadap unit dan resolusi unit aktif | 🔧 UBAH |
| Barang global lintas unit | 🔧 UBAH |
| Saldo terpisah per lokasi | 🔧 UBAH |
| Transfer Store → GU dan pemilik input GU | 🔧 UBAH setelah versi PRD dikonfirmasi |

Analisis ini tidak mengubah kode. Pemeriksaan test, vendor, dan node_modules juga tidak dilakukan.