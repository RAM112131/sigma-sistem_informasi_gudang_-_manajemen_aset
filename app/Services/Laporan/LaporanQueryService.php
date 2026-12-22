<?php

declare(strict_types=1);

namespace App\Services\Laporan;

use App\Models\Barang;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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
        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $saldoPerBarang = $this->saldoPerBarang($tanggalCutoff, $unitBisnisId);
        $hargaPerBarang = $this->hargaPerUnitPerBarang($tanggalCutoff, $unitBisnisId);

        return Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
            ->where('is_aktif', true)
            ->select(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok'])
            ->orderBy('nama')
            ->get()
            ->map(function (Barang $barang) use ($saldoPerBarang, $hargaPerBarang): object {
                $saldo = (int) ($saldoPerBarang[$barang->id] ?? 0);
                $diBawahMinimum = $saldo <= (int) $barang->minimum_stok;
                $hargaPerUnit = $this->resolveHargaPerUnit($barang, $hargaPerBarang);

                return (object) [
                    'barang' => $barang,
                    'saldo' => $saldo,
                    'harga_per_unit' => $hargaPerUnit,
                    'total_harga' => round($saldo * $hargaPerUnit, 2),
                    'di_bawah_minimum' => $diBawahMinimum,
                ];
            })
            ->when(
                $hanyaPerluRestock,
                fn (Collection $rows): Collection => $rows->filter(
                    fn (object $row): bool => $row->di_bawah_minimum
                )->values(),
            );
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

        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $saldoPerBarang = $this->saldoPerBarang($tanggalCutoff, $unitBisnisId);
        $hargaPerBarang = $this->hargaPerUnitPerBarang($tanggalCutoff, $unitBisnisId);
        $query = Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
            ->where('is_aktif', true)
            ->select(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok'])
            ->orderBy('nama')
            ->orderBy('id');

        if (! $hanyaPerluRestock) {
            $jumlahData = (clone $query)->count();
            $baris = $query->limit($limit)->get()
                ->map(fn (Barang $barang): object => $this->stokRow($barang, $saldoPerBarang[$barang->id] ?? 0, $this->resolveHargaPerUnit($barang, $hargaPerBarang)))
                ->all();

            return ['baris' => $baris, 'jumlah_data' => $jumlahData];
        }

        $baris = [];
        $jumlahData = 0;

        foreach ($query->lazy(200) as $barang) {
            $row = $this->stokRow($barang, $saldoPerBarang[$barang->id] ?? 0, $this->resolveHargaPerUnit($barang, $hargaPerBarang));
            if (! $row->di_bawah_minimum) {
                continue;
            }

            $jumlahData++;
            if (count($baris) < $limit) {
                $baris[] = $row;
            }
        }

        return ['baris' => $baris, 'jumlah_data' => $jumlahData];
    }

    private function stokRow(Barang $barang, int|string $saldo, float $hargaPerUnit): object
    {
        $saldo = (int) $saldo;

        return (object) [
            'barang' => $barang,
            'saldo' => $saldo,
            'harga_per_unit' => $hargaPerUnit,
            'total_harga' => round($saldo * $hargaPerUnit, 2),
            'di_bawah_minimum' => $saldo <= (int) $barang->minimum_stok,
        ];
    }

    private function resolveHargaPerUnit(Barang $barang, array $hargaPerBarang): float
    {
        if (isset($hargaPerBarang[(int) $barang->id]) && $hargaPerBarang[(int) $barang->id] > 0) {
            return (float) $hargaPerBarang[(int) $barang->id];
        }

        return 0.0;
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

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $unitId = $unitBisnisId ?? 0;
        $saldoPerBarang = DB::query()
            ->fromSub($this->pergerakanStok($tanggalCutoff, $unitBisnisId), 'pergerakan')
            ->select('barang_id')
            ->selectRaw('SUM(delta) AS saldo')
            ->groupBy('barang_id');

        $query = Barang::query()
            ->leftJoinSub($saldoPerBarang, 'saldo_barang', 'saldo_barang.barang_id', '=', 'barangs.id')
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
            ->where('barangs.is_aktif', true)
            ->select([
                'barangs.id',
                'barangs.kode',
                'barangs.nama',
                'barangs.kategori_id',
                'barangs.satuan_id',
                'barangs.minimum_stok',
            ])
            ->selectRaw('COALESCE(saldo_barang.saldo, 0) AS saldo')
            ->selectRaw(
                'CASE WHEN COALESCE(saldo_barang.saldo, 0) <= barangs.minimum_stok THEN 1 ELSE 0 END AS di_bawah_minimum'
            )
            ->selectRaw(
                'COALESCE(
                    (SELECT ms.harga_satuan
                     FROM mutasi_stoks ms
                     WHERE ms.barang_id = barangs.id
                       AND ms.unit_bisnis_id = ?
                       AND ms.tanggal <= ?
                       AND ms.harga_satuan > 0
                     ORDER BY ms.tanggal DESC, ms.id DESC
                     LIMIT 1),
                    (SELECT s.hpp_terakhir
                     FROM stoks s
                     WHERE s.barang_id = barangs.id
                       AND s.unit_bisnis_id = ?
                       AND s.is_aktif = TRUE
                       AND s.hpp_terakhir > 0
                     ORDER BY s.id DESC
                     LIMIT 1),
                    0
                ) AS harga_per_unit',
                [$unitId, $tanggalCutoff->toDateString(), $unitId],
            )
            ->orderBy('barangs.nama')
            ->orderBy('barangs.id');

        if ($hanyaPerluRestock) {
            $query->whereRaw('COALESCE(saldo_barang.saldo, 0) <= barangs.minimum_stok');
        }

        return $query;
    }

    private function saldoPerBarang(Carbon $tanggalCutoff, ?int $unitBisnisId = null): array
    {
        $cacheKey = sprintf(
            'laporan:stok:v2:store:%s:%s:%02d:%s',
            $unitBisnisId ?? 'none',
            $tanggalCutoff->format('Y-m'),
            $tanggalCutoff->day,
            'semua',
        );

        $hitungSaldo = function () use ($tanggalCutoff, $unitBisnisId): array {
            return DB::query()
                ->fromSub($this->pergerakanStok($tanggalCutoff, $unitBisnisId), 'pergerakan')
                ->select('barang_id')
                ->selectRaw('SUM(delta) AS saldo')
                ->groupBy('barang_id')
                ->pluck('saldo', 'barang_id')
                ->all();
        };

        $fileCache = Cache::store('file');

        return $tanggalCutoff->isToday()
            ? $fileCache->remember($cacheKey, now()->addMinutes(5), $hitungSaldo)
            : $fileCache->rememberForever($cacheKey, $hitungSaldo);
    }

    /**
     * Harga per unit terakhir per barang dari mutasi Store sampai tanggal laporan,
     * dengan fallback HPP aktif di stoks Store pada unit yang sama.
     *
     * @return array<int, float>
     */
    private function hargaPerUnitPerBarang(Carbon $tanggalCutoff, ?int $unitBisnisId = null): array
    {
        if ($unitBisnisId === null) {
            return [];
        }

        $rows = DB::table('mutasi_stoks AS ms')
            ->where('ms.unit_bisnis_id', $unitBisnisId)
            ->where('ms.tanggal', '<=', $tanggalCutoff->toDateString())
            ->where('ms.harga_satuan', '>', 0)
            ->orderBy('ms.tanggal')
            ->orderBy('ms.id')
            ->get(['ms.barang_id', 'ms.harga_satuan']);

        $hargaPerBarang = [];
        foreach ($rows as $row) {
            $hargaPerBarang[(int) $row->barang_id] = (float) $row->harga_satuan;
        }

        $stokRows = DB::table('stoks AS s')
            ->where('s.unit_bisnis_id', $unitBisnisId)
            ->where('s.is_aktif', true)
            ->where('s.hpp_terakhir', '>', 0)
            ->orderBy('s.id')
            ->get(['s.barang_id', 's.hpp_terakhir']);

        foreach ($stokRows as $row) {
            $barangId = (int) $row->barang_id;
            if (! isset($hargaPerBarang[$barangId])) {
                $hargaPerBarang[$barangId] = (float) $row->hpp_terakhir;
            }
        }

        return $hargaPerBarang;
    }

    private function pergerakanStok(Carbon $tanggalCutoff, ?int $unitBisnisId = null): QueryBuilder
    {
        $unitId = $unitBisnisId ?? 0;

        $stokAwal = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitId)
            ->where('jenis_mutasi', 'stok_awal')
            ->where('tanggal', '<=', $tanggalCutoff->toDateString())
            ->select('barang_id')
            ->selectRaw('qty_perubahan AS delta');

        $penerimaanDetail = DB::table('detail_penerimaans AS detail')
            ->join('penerimaans AS header', 'header.id', '=', 'detail.penerimaan_id')
            ->where('header.unit_bisnis_id', $unitId)
            ->where('header.status', 'posted')
            ->where('header.tanggal_penerimaan', '<=', $tanggalCutoff->toDateString())
            ->select('detail.barang_id')
            ->selectRaw('detail.qty_real AS delta');

        $transferKeluar = DB::table('detail_transfer_stoks AS dts')
            ->join('transfer_stoks AS ts', 'ts.id', '=', 'dts.transfer_stok_id')
            ->where('ts.unit_asal_id', $unitId)
            ->whereIn('ts.status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima'])
            ->whereNotNull('ts.dikirim_at')
            ->where('ts.dikirim_at', '<=', $tanggalCutoff)
            ->select('dts.barang_id')
            ->selectRaw('-dts.qty_dikirim AS delta');

        return $stokAwal
            ->unionAll($penerimaanDetail)
            ->unionAll($transferKeluar);
    }

    public function barangMasuk(string $periode, int $tanggal, ?int $unitBisnisId = null): QueryBuilder
    {
        return $this->penerimaanRows($periode, $tanggal, null, $unitBisnisId);
    }

    public function barangKeluar(string $periode, int $tanggal, ?int $unitBisnisId = null): QueryBuilder
    {
        [$awalHari, $akhirHari] = $this->batasHari($periode, $tanggal);
        $unitId = $unitBisnisId ?? 0;

        return DB::table('detail_transfer_stoks AS dts')
            ->join('transfer_stoks AS transfer', 'transfer.id', '=', 'dts.transfer_stok_id')
            ->leftJoin('barangs AS barang', 'barang.id', '=', 'dts.barang_id')
            ->leftJoin('satuans AS satuan', 'satuan.id_satuan', '=', 'barang.satuan_id')
            ->leftJoin('unit_bisnis AS tujuan', 'tujuan.id', '=', 'transfer.unit_tujuan_id')
            ->leftJoin('users AS pengirim', 'pengirim.id', '=', 'transfer.dikirim_oleh')
            ->where('transfer.unit_asal_id', $unitId)
            ->whereIn('transfer.status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima'])
            ->whereBetween('transfer.dikirim_at', [$awalHari, $akhirHari])
            ->select([
                'transfer.id',
                'transfer.nomor_sj',
                'transfer.dikirim_at',
                'transfer.status',
                'dts.qty_dikirim',
                'dts.hpp_asal_snapshot AS harga_satuan',
                DB::raw('dts.qty_dikirim * COALESCE(dts.hpp_asal_snapshot, 0) AS total_harga'),
                'barang.kode AS kode_barang',
                'barang.nama AS nama_barang',
                'satuan.nama AS satuan',
                DB::raw("COALESCE(tujuan.nama, 'Unit Bisnis') AS gudang_tujuan"),
                'pengirim.name AS dikirim_oleh',
            ])
            ->orderBy('transfer.dikirim_at')
            ->orderBy('transfer.id');
    }

    public function pembelianTunaiTransfer(string $periode, int $tanggal, ?int $unitBisnisId = null): QueryBuilder
    {
        return $this->penerimaanRows($periode, $tanggal, ['Tunai', 'Transfer'], $unitBisnisId);
    }

    private function penerimaanRows(
        string $periode,
        int $tanggal,
        ?array $metodePembayaran = null,
        ?int $unitBisnisId = null,
    ): QueryBuilder {
        [$awalHari, $akhirHari] = $this->batasHari($periode, $tanggal);
        $unitId = $unitBisnisId ?? 0;

        return DB::table('detail_penerimaans AS detail')
            ->join('penerimaans AS header', 'header.id', '=', 'detail.penerimaan_id')
            ->leftJoin('barangs AS barang', 'barang.id', '=', 'detail.barang_id')
            ->leftJoin('satuans AS satuan', 'satuan.id_satuan', '=', 'detail.satuan_id')
            ->leftJoin('suppliers AS sup', 'sup.id_supplier', '=', 'header.supplier_id')
            ->leftJoin('users AS penerima', 'penerima.id', '=', 'header.dicatat_oleh')
            ->where('header.unit_bisnis_id', $unitId)
            ->where('header.status', 'posted')
            ->whereBetween('header.tanggal_penerimaan', [$awalHari->toDateString(), $akhirHari->toDateString()])
            ->select([
                'detail.id',
                'header.nomor_penerimaan AS nomor_dokumen',
                'header.tanggal_penerimaan AS tanggal_diterima',
                'barang.kode AS kode_barang',
                'barang.nama AS nama_barang',
                'detail.qty_real AS qty',
                'satuan.nama AS satuan',
                DB::raw('COALESCE(sup.nama, header.sumber_penerimaan) AS sumber'),
                'detail.cost AS harga_satuan',
                'detail.total_netto AS total_harga',
                'penerima.name AS diterima_oleh',
                DB::raw("'—' AS metode_pembayaran"),
            ])
            ->orderBy('header.tanggal_penerimaan')
            ->orderBy('detail.id');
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
