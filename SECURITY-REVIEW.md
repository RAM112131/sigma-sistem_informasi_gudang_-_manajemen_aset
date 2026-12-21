# Ringkasan Audit Keamanan SIGMA2

Tanggal audit: 2026-12-21

## Kesimpulan

Ditemukan satu temuan Medium dan satu temuan Low. Tidak ada bukti SQL injection pada pencarian yang diuji.

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🟡 MEDIUM | app/Http/Controllers/MasterData/DivisiPemintaController.php | 24-29, 41-50 | `unit_bisnis_id` tujuan tidak dicek terhadap unit yang boleh diakses pengguna sehingga area dapat dibuat atau dipindahkan lintas-unit. | 9/10 |
| 2 | ⚪ LOW | app/Http/Controllers/Store/PenerimaanStoreController.php | 64 | Foto bukti penerimaan disimpan ke disk publik, sehingga berkas dapat diakses langsung jika URL atau jalur penyimpanannya bocor. | 7/10 |

## Temuan 1: Akses lintas-unit pada area/peminta

Permintaan yang membuat atau memperbarui area hanya memvalidasi bahwa unit aktif ada. Pemeriksaan policy pada pembaruan mengacu pada unit lama, bukan unit tujuan yang dikirim melalui permintaan. Service kemudian menyimpan `unit_bisnis_id` pilihan pengguna.

Perbaikan:

- Validasi bahwa unit tujuan termasuk dalam unit yang ditugaskan untuk pengguna non-Super Admin.
- Terapkan pemeriksaan yang sama untuk proses update.
- Tambahkan tes 403/validasi untuk percobaan membuat atau memindahkan area lintas-unit.

## Temuan 2: Berkas bukti penerimaan pada disk publik

Foto dokumen disimpan ke disk `public`, sementara Laravel menyimpan gambar dengan nama acak. Berkas tetap memerlukan perlindungan akses tambahan bila dokumen dianggap rahasia.

Perbaikan:

- Simpan dokumen sensitif pada disk privat.
- Sajikan melalui endpoint terautentikasi dan autorizasi unit.
- Tetapkan masa berlaku URL atau batalkan akses saat dokumen dihapus.

## Pengujian SQL Injection

Pengujian lokal dilakukan pada sesi pengguna demo yang terautentikasi dengan dua payload sintaks SQL pada pencarian:

- `"x' OR '1'='1' --"`
- `"x' UNION SELECT NULL,NULL,NULL,NULL,NULL--"`

Kedua payload mengembalikan hasil pencarian normal dan tidak memunculkan SQL error atau data tambahan. Pencarian menggunakan Eloquent/query builder dengan parameter binding dan tidak menunjukkan bukti SQL injection yang dapat dieksploitasi.
