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

    /**
     * Get each active item's balance at the end of a calendar day.
     *
     * @return Collection<int, object{barang: Barang, saldo: int, di_bawah_minimum: bool}>
     */
    public function stokPerTanggal(
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock = false,
    ): Collection {
        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $saldoPerBarang = $this->saldoPerBarang($tanggalCutoff);

        return Barang::query()
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->where('is_aktif', true)
            ->select(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok'])
            ->orderBy('nama')
            ->get()
            ->map(function (Barang $barang) use ($saldoPerBarang): object {
                $saldo = (int) ($saldoPerBarang[$barang->id] ?? 0);
                $diBawahMinimum = $saldo <= (int) $barang->minimum_stok;

                return (object) [
                    'barang' => $barang,
                    'saldo' => $saldo,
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

    /**
     * Return a bounded set of stock rows and the exact number of matching rows.
     *
     * @return array{baris: array<int, object>, jumlah_data: int}
     */
    public function stokPerTanggalPreview(
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock,
        int $limit,
    ): array {
        if ($limit < 1) {
            throw new InvalidArgumentException('Batas preview harus lebih besar dari nol.');
        }

        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $saldoPerBarang = $this->saldoPerBarang($tanggalCutoff);
        $query = Barang::query()
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->where('is_aktif', true)
            ->select(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok'])
            ->orderBy('nama')
            ->orderBy('id');

        if (! $hanyaPerluRestock) {
            $jumlahData = (clone $query)->count();
            $baris = $query->limit($limit)->get()
                ->map(fn (Barang $barang): object => $this->stokRow($barang, $saldoPerBarang[$barang->id] ?? 0))
                ->all();

            return ['baris' => $baris, 'jumlah_data' => $jumlahData];
        }

        $baris = [];
        $jumlahData = 0;

        foreach ($query->lazy(200) as $barang) {
            $row = $this->stokRow($barang, $saldoPerBarang[$barang->id] ?? 0);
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

    private function stokRow(Barang $barang, int|string $saldo): object
    {
        $saldo = (int) $saldo;

        return (object) [
            'barang' => $barang,
            'saldo' => $saldo,
            'di_bawah_minimum' => $saldo <= (int) $barang->minimum_stok,
        ];
    }

    /**
     * Build a query-backed stock sheet so Excel can fetch rows in bounded chunks.
     */
    public function stokPerTanggalQuery(
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock = false,
    ): EloquentBuilder {
        $awalBulan = Carbon::parse($periode.'-01')->startOfMonth();
        if ($tanggal < 1 || $tanggal > $awalBulan->daysInMonth) {
            throw new InvalidArgumentException('Tanggal laporan tidak valid untuk periode yang dipilih.');
        }

        $tanggalCutoff = $awalBulan->copy()->day($tanggal)->endOfDay();
        $saldoPerBarang = DB::query()
            ->fromSub($this->pergerakanStok($tanggalCutoff), 'pergerakan')
            ->select('barang_id')
            ->selectRaw('SUM(delta) AS saldo')
            ->groupBy('barang_id');

        $query = Barang::query()
            ->leftJoinSub($saldoPerBarang, 'saldo_barang', 'saldo_barang.barang_id', '=', 'barangs.id')
            ->with(['kategori:id,nama', 'satuan:id,nama'])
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
            ->orderBy('barangs.nama')
            ->orderBy('barangs.id');

        if ($hanyaPerluRestock) {
            $query->whereRaw('COALESCE(saldo_barang.saldo, 0) <= barangs.minimum_stok');
        }

        return $query;
    }

    /**
     * @return array<int|string, int|string>
     */
    private function saldoPerBarang(Carbon $tanggalCutoff): array
    {
        $cacheKey = sprintf(
            'laporan:stok:v2:store:%s:%02d:%s',
            $tanggalCutoff->format('Y-m'),
            $tanggalCutoff->day,
            'semua',
        );

        $hitungSaldo = function () use ($tanggalCutoff): array {
            return DB::query()
                ->fromSub($this->pergerakanStok($tanggalCutoff), 'pergerakan')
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

    private function pergerakanStok(Carbon $tanggalCutoff): QueryBuilder
    {
        $stokAwal = DB::table('mutasi_stoks')
            ->where('jenis_mutasi', 'stok_awal')
            ->where('tanggal', '<=', $tanggalCutoff->toDateString())
            ->select('barang_id')
            ->selectRaw('qty_perubahan AS delta');

        $penerimaanDetail = DB::table('detail_penerimaans AS detail')
            ->join('penerimaans AS header', 'header.id', '=', 'detail.penerimaan_id')
            ->where('header.status', 'posted')
            ->where('header.tanggal_penerimaan', '<=', $tanggalCutoff->toDateString())
            ->select('detail.barang_id')
            ->selectRaw('detail.qty_real AS delta');

        $transferKeluar = DB::table('detail_transfer_stoks AS dts')
            ->join('transfer_stoks AS ts', 'ts.id', '=', 'dts.transfer_stok_id')
            ->whereIn('ts.status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima'])
            ->whereNotNull('ts.dikirim_at')
            ->where('ts.dikirim_at', '<=', $tanggalCutoff)
            ->select('dts.barang_id')
            ->selectRaw('-dts.qty_dikirim AS delta');

        return $stokAwal
            ->unionAll($penerimaanDetail)
            ->unionAll($transferKeluar);
    }

    public function barangMasuk(string $periode, int $tanggal): QueryBuilder
    {
        return $this->penerimaanRows($periode, $tanggal);
    }

    public function barangKeluar(string $periode, int $tanggal): QueryBuilder
    {
        [$awalHari, $akhirHari] = $this->batasHari($periode, $tanggal);

        return DB::table('detail_transfer_stoks AS dts')
            ->join('transfer_stoks AS transfer', 'transfer.id', '=', 'dts.transfer_stok_id')
            ->leftJoin('barangs AS barang', 'barang.id', '=', 'dts.barang_id')
            ->leftJoin('satuans AS satuan', 'satuan.id', '=', 'barang.satuan_id')
            ->leftJoin('unit_bisnis AS tujuan', 'tujuan.id', '=', 'transfer.unit_tujuan_id')
            ->leftJoin('users AS pengirim', 'pengirim.id', '=', 'transfer.dikirim_oleh')
            ->whereIn('transfer.status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima'])
            ->whereBetween('transfer.dikirim_at', [$awalHari, $akhirHari])
            ->select([
                'transfer.id',
                'transfer.nomor_sj',
                'transfer.dikirim_at',
                'transfer.status',
                'dts.qty_dikirim',
                'barang.kode AS kode_barang',
                'barang.nama AS nama_barang',
                'satuan.nama AS satuan',
                DB::raw("COALESCE(tujuan.nama, 'Unit Bisnis') AS gudang_tujuan"),
                'pengirim.name AS dikirim_oleh',
            ])
            ->orderBy('transfer.dikirim_at')
            ->orderBy('transfer.id');
    }

    public function pembelianTunaiTransfer(string $periode, int $tanggal): QueryBuilder
    {
        return $this->penerimaanRows($periode, $tanggal, ['Tunai', 'Transfer']);
    }

    /**
     * Build a single, flat query for detailed receipts and legacy header-only receipts.
     *
     * @param  array<int, string>|null  $metodePembayaran
     */
    private function penerimaanRows(
        string $periode,
        int $tanggal,
        ?array $metodePembayaran = null,
    ): QueryBuilder {
        [$awalHari, $akhirHari] = $this->batasHari($periode, $tanggal);

        return DB::table('detail_penerimaans AS detail')
            ->join('penerimaans AS header', 'header.id', '=', 'detail.penerimaan_id')
            ->leftJoin('barangs AS barang', 'barang.id', '=', 'detail.barang_id')
            ->leftJoin('satuans AS satuan', 'satuan.id', '=', 'detail.satuan_id')
            ->leftJoin('suppliers AS sup', 'sup.id', '=', 'header.supplier_id')
            ->leftJoin('users AS penerima', 'penerima.id', '=', 'header.dicatat_oleh')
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

    /**
     * @return array{Carbon, Carbon}
     */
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
