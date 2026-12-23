<?php

declare(strict_types=1);

namespace App\Services\Laporan;

use App\Models\Barang;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LaporanQueryService
{
    public function jumlahHariTersediaDalamPeriode(string $periode): int
    {
        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        $bulanIni = now()->startOfMonth();

        if ($awalBulan->greaterThan($bulanIni)) {
            return 0;
        }

        return $awalBulan->isSameMonth($bulanIni) ? now()->day : $awalBulan->daysInMonth;
    }

    public function stokPerTanggal(
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock = false,
        ?int $unitBisnisId = null,
    ): Collection {
        return $this->stokPerTanggalQuery($periode, $tanggal, $hanyaPerluRestock, $unitBisnisId)
            ->get()
            ->map(fn (Barang $barang): object => $this->formatStokHarian($barang));
    }

    public function stokPerTanggalPreview(
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock,
        int $limit,
        ?int $unitBisnisId = null,
    ): array {
        if ($limit < 1) {
            throw new InvalidArgumentException('Batas preview harus lebih besar dari nol.');
        }

        $query = $this->stokPerTanggalQuery($periode, $tanggal, $hanyaPerluRestock, $unitBisnisId);
        $jumlahData = (clone $query)->count();
        $baris = $query
            ->limit($limit)
            ->get()
            ->map(fn (Barang $barang): object => $this->formatStokHarian($barang))
            ->all();

        return ['baris' => $baris, 'jumlah_data' => $jumlahData];
    }

    public function formatStokHarian(object $row): object
    {
        $barang = $row->barang ?? $row;
        $saldo = (float) ($row->saldo ?? 0);
        $minimumStok = (float) ($row->minimum_stok ?? $barang->minimum_stok ?? 0);
        $hargaPerUnit = (float) ($row->harga_per_unit ?? 0);
        $totalHarga = isset($row->total_harga)
            ? (float) $row->total_harga
            : round($saldo * $hargaPerUnit, 2);

        $qtyMasuk = max(0.0, (float) ($row->qty_masuk ?? 0));
        $nilaiMasuk = max(0.0, (float) ($row->nilai_masuk ?? 0));
        $qtyKeluar = max(0.0, (float) ($row->qty_keluar ?? 0));
        $nilaiKeluar = max(0.0, (float) ($row->nilai_keluar ?? 0));

        $qtyAkhir = round($saldo, 4);
        $nilaiAkhir = round($totalHarga, 4);
        $qtyTersedia = round($qtyAkhir + $qtyKeluar, 4);
        $nilaiTersedia = round($nilaiAkhir + $nilaiKeluar, 4);
        $qtyAwal = round($qtyTersedia - $qtyMasuk, 4);
        $nilaiAwal = round($nilaiTersedia - $nilaiMasuk, 4);
        $hppAwal = $qtyAwal > 0 ? round($nilaiAwal / $qtyAwal, 6) : $hargaPerUnit;
        $hppRataRata = $qtyTersedia > 0 ? round($nilaiTersedia / $qtyTersedia, 6) : $hppAwal;

        return (object) [
            'barang' => $barang,
            'saldo' => $saldo,
            'minimum_stok' => $minimumStok,
            'harga_per_unit' => $hargaPerUnit,
            'total_harga' => $totalHarga,
            'di_bawah_minimum' => (bool) ($row->di_bawah_minimum ?? ($saldo <= $minimumStok)),
            'qty_masuk' => $qtyMasuk,
            'nilai_masuk' => $nilaiMasuk,
            'qty_keluar' => $qtyKeluar,
            'nilai_keluar' => $nilaiKeluar,
            'qty_awal' => $qtyAwal,
            'hpp_awal' => $hppAwal,
            'nilai_awal' => $nilaiAwal,
            'qty_tersedia' => $qtyTersedia,
            'nilai_tersedia' => $nilaiTersedia,
            'hpp_rata_rata' => $hppRataRata,
            'qty_akhir' => $qtyAkhir,
            'hpp_akhir' => $hargaPerUnit,
            'nilai_akhir' => $nilaiAkhir,
            'qty_fisik' => $row->qty_fisik ?? null,
            'selisih' => $row->selisih ?? null,
        ];
    }

    public function stokPerTanggalQuery(
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock = false,
        ?int $unitBisnisId = null,
    ): EloquentBuilder {
        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $query = Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama']);

        if ($unitBisnisId === null) {
            return $query->whereRaw('1 = 0');
        }

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $tanggalHari = $awalBulan->copy()->day($tanggal)->toDateString();
        $nextDay = $tanggalCutoff->copy()->addDay()->toDateString();

        $dayMovements = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('status', 'posted')
            ->where('tanggal', '>=', $tanggalHari)
            ->where('tanggal', '<', $nextDay)
            ->groupBy('barang_id')
            ->select('barang_id')
            ->selectRaw('SUM(CASE WHEN qty_perubahan > 0 THEN qty_perubahan ELSE 0 END) AS qty_masuk')
            ->selectRaw('SUM(CASE WHEN qty_perubahan > 0 THEN COALESCE(nilai_mutasi, 0) ELSE 0 END) AS nilai_masuk')
            ->selectRaw('SUM(CASE WHEN qty_perubahan < 0 THEN -qty_perubahan ELSE 0 END) AS qty_keluar')
            ->selectRaw('SUM(CASE WHEN qty_perubahan < 0 THEN ABS(COALESCE(nilai_mutasi, 0)) ELSE 0 END) AS nilai_keluar');

        $movements = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('status', 'posted')
            ->where('tanggal', '<', $nextDay)
            ->groupBy('barang_id')
            ->select('barang_id')
            ->selectRaw('SUM(qty_perubahan) AS saldo');

        $anyMovements = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('status', 'posted')
            ->groupBy('barang_id')
            ->select('barang_id')
            ->selectRaw('COUNT(*) AS total');

        $saldoExpr = 'CASE WHEN COALESCE(riwayat_barang.total, 0) = 0 THEN COALESCE(stoks.qty, 0) ELSE COALESCE(saldo_barang.saldo, 0) END';
        $minimumExpr = 'COALESCE(stoks.minimum_stok, barangs.minimum_stok, 0)';

        $query
            ->join('stoks', function ($join) use ($unitBisnisId): void {
                $join->on('stoks.barang_id', '=', 'barangs.id')
                    ->where('stoks.unit_bisnis_id', '=', $unitBisnisId)
                    ->where('stoks.is_aktif', '=', true);
            })
            ->leftJoinSub($movements, 'saldo_barang', 'saldo_barang.barang_id', '=', 'barangs.id')
            ->leftJoinSub($anyMovements, 'riwayat_barang', 'riwayat_barang.barang_id', '=', 'barangs.id')
            ->leftJoinSub($dayMovements, 'mutasi_hari', 'mutasi_hari.barang_id', '=', 'barangs.id')
            ->where('barangs.is_aktif', true)
            ->select([
                'barangs.id',
                'barangs.kode',
                'barangs.nama',
                'barangs.kategori_id',
                'barangs.satuan_id',
                'barangs.minimum_stok as global_minimum_stok',
                'stoks.minimum_stok as stok_minimum_stok',
                'stoks.hpp_terakhir as stok_hpp_terakhir',
            ])
            ->selectRaw("{$saldoExpr} AS saldo")
            ->selectRaw("{$minimumExpr} AS minimum_stok")
            ->selectRaw("CASE WHEN {$saldoExpr} <= {$minimumExpr} THEN 1 ELSE 0 END AS di_bawah_minimum")
            ->selectRaw('COALESCE(mutasi_hari.qty_masuk, 0) AS qty_masuk')
            ->selectRaw('COALESCE(mutasi_hari.nilai_masuk, 0) AS nilai_masuk')
            ->selectRaw('COALESCE(mutasi_hari.qty_keluar, 0) AS qty_keluar')
            ->selectRaw('COALESCE(mutasi_hari.nilai_keluar, 0) AS nilai_keluar')
            ->selectRaw(
                'COALESCE(
                    (SELECT ms.harga_satuan
                     FROM mutasi_stoks ms
                     WHERE ms.barang_id = barangs.id
                       AND ms.unit_bisnis_id = ?
                       AND ms.status = ?
                       AND ms.tanggal < ?
                       AND ms.harga_satuan > 0
                     ORDER BY ms.tanggal DESC, ms.id DESC
                     LIMIT 1),
                    CASE WHEN stoks.hpp_terakhir > 0 THEN stoks.hpp_terakhir ELSE 0 END
                ) AS harga_per_unit',
                [$unitBisnisId, 'posted', $nextDay],
            )
            ->orderBy('barangs.nama')
            ->orderBy('barangs.id');

        if ($hanyaPerluRestock) {
            $query->whereRaw("{$saldoExpr} <= {$minimumExpr}");
        }

        return $query;
    }

    public function penerimaanStore(string $periode, int $tanggal, ?int $unitBisnisId = null): QueryBuilder
    {
        [$awalHari, $akhirHari] = $this->batasHari($periode, $tanggal);
        $nextDay = $akhirHari->copy()->addDay()->toDateString();

        $query = DB::table('detail_penerimaans AS detail')
            ->join('penerimaans AS header', 'header.id', '=', 'detail.penerimaan_id')
            ->leftJoin('barangs AS barang', 'barang.id', '=', 'detail.barang_id')
            ->leftJoin('satuans AS satuan', 'satuan.id_satuan', '=', 'detail.satuan_id')
            ->leftJoin('suppliers AS sup', 'sup.id_supplier', '=', 'header.supplier_id')
            ->leftJoin('users AS pencatat', 'pencatat.id', '=', 'header.dicatat_oleh')
            ->leftJoin('users AS pelaksana', 'pelaksana.id', '=', 'header.pelaksana_fisik_id')
            ->where('header.unit_bisnis_id', $unitBisnisId ?? 0)
            ->where('header.status', 'posted')
            ->where('header.tanggal_penerimaan', '>=', $awalHari->toDateString())
            ->where('header.tanggal_penerimaan', '<', $nextDay)
            ->select([
                'detail.id',
                'header.nomor_penerimaan AS nomor_dokumen',
                'header.tanggal_penerimaan AS tanggal_diterima',
                'header.sumber_penerimaan',
                'header.nomor_pr_eksternal',
                'header.nomor_po_eksternal',
                'header.pemesan',
                'header.pengambil_barang',
                'header.metode_pembayaran',
                'header.tanpa_surat_jalan',
                'header.alasan_tanpa_sj',
                'header.catatan AS catatan_header',
                'barang.kode AS kode_barang',
                'barang.nama AS nama_barang',
                'satuan.nama AS satuan',
                DB::raw("COALESCE(sup.nama, header.sumber_penerimaan, 'Lainnya') AS sumber"),
                DB::raw('COALESCE(detail.qty_receipt, detail.qty_real) AS qty_receipt'),
                'detail.qty_real',
                DB::raw('COALESCE(detail.qty_return, 0) AS qty_return'),
                'detail.kondisi',
                DB::raw('COALESCE(detail.qty_rusak, 0) AS qty_rusak'),
                DB::raw('COALESCE(detail.qty_kurang, 0) AS qty_kurang'),
                DB::raw('COALESCE(detail.qty_lebih, 0) AS qty_lebih'),
                'detail.pemakai',
                'detail.catatan AS catatan_detail',
                DB::raw('(detail.qty_real - COALESCE(detail.qty_return, 0)) AS qty_bersih'),
                'detail.cost AS harga_satuan',
                DB::raw('COALESCE(detail.total_netto, detail.qty_real * detail.cost) AS total_harga'),
                DB::raw('COALESCE(pelaksana.name, pencatat.name) AS diterima_oleh'),
            ])
            ->orderBy('header.tanggal_penerimaan')
            ->orderBy('header.id')
            ->orderBy('detail.urutan_sumber')
            ->orderBy('detail.id');

        if ($unitBisnisId === null) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public function pengeluaranStore(string $periode, int $tanggal, ?int $unitBisnisId = null): QueryBuilder
    {
        [$awalHari, $akhirHari] = $this->batasHari($periode, $tanggal);
        $nextDay = $akhirHari->copy()->addDay()->toDateString();

        $query = DB::table('detail_pengeluarans AS detail')
            ->join('pengeluarans AS header', 'header.id', '=', 'detail.pengeluaran_id')
            ->leftJoin('barangs AS barang', 'barang.id', '=', 'detail.barang_id')
            ->leftJoin('kategori_barangs AS kategori', 'kategori.id_kategori', '=', 'barang.kategori_id')
            ->leftJoin('satuans AS satuan', 'satuan.id_satuan', '=', 'detail.satuan_id')
            ->leftJoin('satuans AS satuan_barang', 'satuan_barang.id_satuan', '=', 'barang.satuan_id')
            ->leftJoin('unit_bisnis AS unit_tujuan', 'unit_tujuan.id', '=', 'header.unit_tujuan_id')
            ->leftJoin('divisi_pemintas AS divisi', 'divisi.id_divisi_peminta', '=', 'detail.divisi_peminta_id')
            ->leftJoin('users AS pencatat', 'pencatat.id', '=', 'header.dicatat_oleh')
            ->leftJoin('users AS pelaksana', 'pelaksana.id', '=', 'header.pelaksana_fisik_id')
            ->leftJoin('users AS posted_by_user', 'posted_by_user.id', '=', 'header.posted_by')
            ->where('header.unit_bisnis_id', $unitBisnisId ?? 0)
            ->where('header.status', 'posted')
            ->where('header.tanggal_pengeluaran', '>=', $awalHari->toDateString())
            ->where('header.tanggal_pengeluaran', '<', $nextDay)
            ->select([
                'detail.id',
                'header.id AS pengeluaran_id',
                'header.nomor_pengeluaran AS nomor_dokumen',
                'header.tanggal_pengeluaran AS tanggal',
                'header.jenis_penerima',
                'unit_tujuan.nama AS unit_tujuan',
                'header.pemohon',
                'header.petugas',
                'pelaksana.name AS pelaksana_fisik',
                'pencatat.name AS dicatat_oleh',
                'posted_by_user.name AS posted_by',
                'header.posted_at',
                'header.unit_peminta_teks',
                'divisi.nama AS divisi_peminta',
                'header.sumber_pencatatan',
                'header.nomor_bukti_asal',
                'header.tanggal_bukti_asal',
                'header.file_bukti_path',
                'header.catatan',
                'barang.kode AS kode_barang',
                'barang.nama AS nama_barang',
                'kategori.nama AS kategori_barang',
                'detail.qty',
                DB::raw('COALESCE(satuan.nama, satuan_barang.nama) AS satuan'),
                DB::raw('COALESCE(detail.hpp_unit_snapshot, detail.hpp_unit_saat_transaksi, header.hpp_unit_snapshot, 0) AS harga_satuan'),
                DB::raw('COALESCE(detail.nilai_pengeluaran, detail.qty * COALESCE(detail.hpp_unit_snapshot, detail.hpp_unit_saat_transaksi, header.hpp_unit_snapshot, 0)) AS total_harga'),
                'detail.keterangan_detail',
                'detail.kategori_penggunaan',
            ])
            ->orderBy('header.tanggal_pengeluaran')
            ->orderBy('header.id')
            ->orderBy('detail.id');

        if ($unitBisnisId === null) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function batasHari(string $periode, int $tanggal): array
    {
        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $awalHari = $awalBulan->copy()->day($tanggal)->startOfDay();

        return [$awalHari, $awalHari->copy()->endOfDay()];
    }
}
