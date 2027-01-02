<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StockMutationReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        $monthStart = Carbon::parse($period.'-01');
        $selectedDay = isset($filters['day']) && $filters['day'] !== '' ? (int) $filters['day'] : null;
        if ($selectedDay !== null) {
            $clampedDay = min(max(1, $selectedDay), (int) $monthStart->daysInMonth);
            $start = $monthStart->copy()->day($clampedDay)->toDateString();
            $end = $start;
            $closedPeriodId = null;
        } else {
            $start = $monthStart->toDateString();
            $end = $monthStart->copy()->endOfMonth()->toDateString();
            $closedPeriodId = $this->findClosedPeriodId($unitBisnisId, $start, $end);
        }
        $cacheFilters = [
            ...$filters,
            'paginated' => $paginate,
            'closed_period_id' => $closedPeriodId,
        ];

        return $this->cache->remember($period, 'mutasi', $unitBisnisId, $cacheFilters, function () use ($unitBisnisId, $start, $end, $closedPeriodId, $filters, $paginate): array {
            $aggregate = $this->movementAggregate($unitBisnisId, $start, $end);
            $latestHpp = $this->latestHppHistorySubquery($unitBisnisId, $end);
            $latestMutation = $this->latestMutationPriceSubquery($unitBisnisId, $end);
            $query = DB::table('barangs as b')
                ->join('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'b.id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId)
                        ->where('s.is_aktif', '=', true);
                })
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->leftJoinSub($aggregate, 'm', 'm.barang_id', '=', 'b.id')
                ->leftJoinSub($latestHpp, 'hh', 'hh.barang_id', '=', 'b.id')
                ->leftJoinSub($latestMutation, 'ms', 'ms.barang_id', '=', 'b.id')
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at');

            if ($closedPeriodId !== null) {
                $snapshot = $this->closedSnapshotSubquery($unitBisnisId, $closedPeriodId);
                $query->leftJoinSub($snapshot, 'snap', 'snap.barang_id', '=', 'b.id');
            }

            $this->applyItemFilters($query, $filters);

            $closingExpr = 'COALESCE(m.opening_qty, 0) + COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) - COALESCE(m.out_qty, 0) + COALESCE(m.retur_qty, 0) + COALESCE(m.opname_qty, 0)';
            $movement = (string) ($filters['movement'] ?? '');
            if ($movement === 'moving') {
                $query->whereRaw('(COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) + COALESCE(m.out_qty, 0) + ABS(COALESCE(m.retur_qty, 0))) > 0');
            } elseif ($movement === 'dead_stock') {
                $query->whereRaw('(COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) + COALESCE(m.out_qty, 0) + ABS(COALESCE(m.retur_qty, 0))) = 0')
                    ->whereRaw("({$closingExpr}) > 0");
            }
            $historicalHppExpr = 'COALESCE(NULLIF(hh.hpp_harian, 0), NULLIF(ms.harga_satuan, 0), 0)';
            $hppExpr = $closedPeriodId !== null
                ? "COALESCE(snap.hpp_akhir, {$historicalHppExpr})"
                : $historicalHppExpr;
            $nilaiExpr = $closedPeriodId !== null
                ? "CASE WHEN snap.barang_id IS NOT NULL THEN COALESCE(snap.nilai_akhir, 0) ELSE ({$closingExpr}) * {$historicalHppExpr} END"
                : "({$closingExpr}) * {$historicalHppExpr}";

            $totals = (clone $query)
                ->selectRaw('COALESCE(SUM(COALESCE(m.opening_qty, 0)), 0) AS saldo_awal')
                ->selectRaw('COALESCE(SUM(COALESCE(m.store_qty, 0)), 0) AS masuk_store')
                ->selectRaw('COALESCE(SUM(COALESCE(m.purchase_qty, 0)), 0) AS masuk_beli_umum')
                ->selectRaw('COALESCE(SUM(COALESCE(m.out_qty, 0)), 0) AS keluar_bersih')
                ->selectRaw('COALESCE(SUM(COALESCE(m.retur_qty, 0)), 0) AS retur_layak')
                ->selectRaw('COALESCE(SUM(COALESCE(m.opname_qty, 0)), 0) AS selisih_opname')
                ->selectRaw("COALESCE(SUM({$closingExpr}), 0) AS saldo_akhir")
                ->selectRaw("COALESCE(SUM({$nilaiExpr}), 0) AS nilai_stok")
                ->first();

            $selectColumns = [
                'b.id',
                'b.kode',
                'b.nama',
                'c.nama as kategori',
                'u.nama as satuan',
                'm.opening_qty',
                'm.store_qty',
                'm.purchase_qty',
                'm.out_qty',
                'm.retur_qty',
                'm.opname_qty',
            ];

            $itemsQuery = (clone $query)
                ->select($selectColumns)
                ->selectRaw("{$hppExpr} AS hpp_unit")
                ->selectRaw($closedPeriodId !== null
                    ? 'CASE WHEN snap.barang_id IS NOT NULL THEN 1 ELSE 0 END AS has_snapshot'
                    : '0 AS has_snapshot')
                ->selectRaw($closedPeriodId !== null
                    ? 'COALESCE(snap.nilai_akhir, 0) AS snapshot_nilai_akhir'
                    : '0 AS snapshot_nilai_akhir')
                ->orderBy('b.kode');
            $itemsPage = $paginate
                ? $itemsQuery->paginate(self::PAGE_SIZE)->withQueryString()
                : null;
            $rows = $itemsPage?->getCollection() ?? $itemsQuery->get();

            $items = $rows->map(static function (object $row): array {
                $opening = round((float) ($row->opening_qty ?? 0), 3);
                $store = round((float) ($row->store_qty ?? 0), 3);
                $purchase = round((float) ($row->purchase_qty ?? 0), 3);
                $out = round((float) ($row->out_qty ?? 0), 3);
                $retur = round((float) ($row->retur_qty ?? 0), 3);
                $opname = round((float) ($row->opname_qty ?? 0), 3);
                $hpp = (float) ($row->hpp_unit ?? 0);
                $closing = round($opening + $store + $purchase - $out + $retur + $opname, 3);
                $nilaiStok = (int) ($row->has_snapshot ?? 0) === 1
                    ? round((float) ($row->snapshot_nilai_akhir ?? 0), 2)
                    : round($closing * $hpp, 2);

                return [
                    'kode' => $row->kode,
                    'nama' => $row->nama,
                    'satuan' => $row->satuan ?? '—',
                    'kategori' => $row->kategori ?? 'Umum',
                    'saldo_awal' => $opening,
                    'masuk_store' => $store,
                    'masuk_beli_umum' => $purchase,
                    'keluar_bersih' => $out,
                    'retur_layak' => $retur,
                    'selisih_opname' => $opname,
                    'saldo_akhir' => $closing,
                    'hpp' => $hpp,
                    'nilai_stok' => $nilaiStok,
                ];
            });
            if ($itemsPage !== null) {
                $itemsPage->setCollection($items);
                $items = $itemsPage;
            } else {
                $items = $items->all();
            }

            return [
                'is_closed' => $closedPeriodId !== null,
                'items' => $items,
                'totals' => [
                    'saldo_awal' => (float) $totals->saldo_awal,
                    'masuk_store' => (float) $totals->masuk_store,
                    'masuk_beli_umum' => (float) $totals->masuk_beli_umum,
                    'keluar_bersih' => (float) $totals->keluar_bersih,
                    'retur_layak' => (float) $totals->retur_layak,
                    'selisih_opname' => (float) $totals->selisih_opname,
                    'saldo_akhir' => (float) $totals->saldo_akhir,
                    'nilai_stok' => (float) $totals->nilai_stok,
                ],
            ];
        });
    }

    private function findClosedPeriodId(int $unitBisnisId, string $start, string $end): ?int
    {
        $id = DB::table('periode_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('status', 'ditutup')
            ->whereDate('tanggal_mulai', $start)
            ->whereDate('tanggal_selesai', $end)
            ->orderByDesc('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function closedSnapshotSubquery(int $unitBisnisId, int $periodeStokId): Builder
    {
        return DB::table('saldo_stok_periode')
            ->where('periode_stok_id', $periodeStokId)
            ->where('unit_bisnis_id', $unitBisnisId)
            ->select('barang_id')
            ->selectRaw('CASE WHEN SUM(COALESCE(qty_akhir, 0)) > 0 THEN SUM(COALESCE(nilai_akhir, 0)) / SUM(COALESCE(qty_akhir, 0)) ELSE MAX(COALESCE(hpp_akhir, 0)) END AS hpp_akhir')
            ->selectRaw('SUM(COALESCE(nilai_akhir, 0)) AS nilai_akhir')
            ->groupBy('barang_id');
    }

    private function latestHppHistorySubquery(int $unitBisnisId, string $end): Builder
    {
        $ranked = DB::table('hpp_histories')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereDate('tanggal_efektif', '<=', $end)
            ->select(['barang_id', 'hpp_harian'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY barang_id ORDER BY tanggal_efektif DESC, id DESC) AS rn');

        return DB::query()
            ->fromSub($ranked, 'hh_ranked')
            ->where('rn', 1)
            ->select(['barang_id', 'hpp_harian']);
    }

    private function latestMutationPriceSubquery(int $unitBisnisId, string $end): Builder
    {
        $ranked = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('status', 'posted')
            ->whereDate('tanggal', '<=', $end)
            ->whereNotNull('harga_satuan')
            ->select(['barang_id', 'harga_satuan'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY barang_id ORDER BY tanggal DESC, id DESC) AS rn');

        return DB::query()
            ->fromSub($ranked, 'ms_ranked')
            ->where('rn', 1)
            ->select(['barang_id', 'harga_satuan']);
    }

    private function movementAggregate(int $unitBisnisId, string $start, string $end): Builder
    {
        $zero = 'CAST(0 AS NUMERIC)';
        $startDateTime = $start.' 00:00:00';
        $endDateTime = $end.' 23:59:59';
        $sources = [];

        // All initial stock entries up to the end of the selected period belong to Saldo Awal
        $sources[] = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('jenis_mutasi', 'stok_awal')
            ->where('status', 'posted')
            ->whereDate('tanggal', '<=', $end)
            ->select('barang_id')
            ->selectRaw("SUM(qty_perubahan) AS opening_qty, {$zero} AS store_qty, {$zero} AS purchase_qty, {$zero} AS out_qty, {$zero} AS retur_qty, {$zero} AS opname_qty")
            ->groupBy('barang_id');

        $sources[] = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('jenis_mutasi', 'retur')
            ->where('status', 'posted')
            ->whereDate('tanggal', '<=', $end)
            ->select('barang_id')
            ->selectRaw(
                'SUM(CASE WHEN tanggal < ? THEN qty_perubahan ELSE 0 END) AS opening_qty, '.
                "{$zero} AS store_qty, {$zero} AS purchase_qty, {$zero} AS out_qty, ".
                "SUM(CASE WHEN tanggal >= ? THEN qty_perubahan ELSE 0 END) AS retur_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('barang_id');

        $sources[] = DB::table('detail_penerimaans as d')
            ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->where('h.sumber_penerimaan', '!=', 'store')
            ->whereDate('h.tanggal_penerimaan', '<=', $end)
            ->select('d.barang_id')
            ->selectRaw(
                'SUM(CASE WHEN h.tanggal_penerimaan < ? THEN d.qty_real ELSE 0 END) AS opening_qty, '.
                "{$zero} AS store_qty, ".
                'SUM(CASE WHEN h.tanggal_penerimaan >= ? THEN d.qty_real ELSE 0 END) AS purchase_qty, '.
                "{$zero} AS out_qty, {$zero} AS retur_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $sources[] = DB::table('detail_penerimaans as d')
            ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->where('h.sumber_penerimaan', 'store')
            ->whereDate('h.tanggal_penerimaan', '<=', $end)
            ->select('d.barang_id')
            ->selectRaw(
                'SUM(CASE WHEN h.tanggal_penerimaan < ? THEN d.qty_real ELSE 0 END) AS opening_qty, '.
                'SUM(CASE WHEN h.tanggal_penerimaan >= ? THEN d.qty_real ELSE 0 END) AS store_qty, '.
                "{$zero} AS purchase_qty, {$zero} AS out_qty, {$zero} AS retur_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $sources[] = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->whereDate('h.tanggal_pengeluaran', '<=', $end)
            ->select('d.barang_id')
            ->selectRaw(
                'SUM(CASE WHEN h.tanggal_pengeluaran < ? THEN -(d.qty) ELSE 0 END) AS opening_qty, '.
                "{$zero} AS store_qty, {$zero} AS purchase_qty, ".
                "SUM(CASE WHEN h.tanggal_pengeluaran >= ? THEN d.qty ELSE 0 END) AS out_qty, {$zero} AS retur_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $opnameDelta = 'COALESCE(d.qty_fisik, d.qty_sistem) - d.qty_sistem';
        $sources[] = DB::table('detail_stok_opname as d')
            ->join('stok_opnames as h', 'h.id', '=', 'd.stok_opname_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->whereIn('h.status', ['disetujui', 'selesai'])
            ->whereDate('h.tanggal_opname', '<=', $end)
            ->select('d.barang_id')
            ->selectRaw(
                "SUM(CASE WHEN h.tanggal_opname < ? THEN {$opnameDelta} ELSE 0 END) AS opening_qty, ".
                "{$zero} AS store_qty, {$zero} AS purchase_qty, {$zero} AS out_qty, {$zero} AS retur_qty, ".
                "SUM(CASE WHEN h.tanggal_opname >= ? THEN {$opnameDelta} ELSE 0 END) AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        return DB::query()
            ->fromSub($union, 'movement_sources')
            ->select('barang_id')
            ->selectRaw('SUM(opening_qty) AS opening_qty')
            ->selectRaw('SUM(store_qty) AS store_qty')
            ->selectRaw('SUM(purchase_qty) AS purchase_qty')
            ->selectRaw('SUM(out_qty) AS out_qty')
            ->selectRaw('SUM(retur_qty) AS retur_qty')
            ->selectRaw('SUM(opname_qty) AS opname_qty')
            ->groupBy('barang_id');
    }

    private function applyItemFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category_id'])) {
            $query->where('b.kategori_id', (int) $filters['category_id']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['b.kode', 'b.nama']);
        }
    }
}
