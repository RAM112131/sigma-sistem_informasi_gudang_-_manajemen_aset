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

    private const array VERIFIED_RECEIPT_STATUSES = [
        'terverifikasi',
        'perlu_tindak_lanjut',
        'sesuai',
        'verified',
        'applied',
    ];

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(string $period, array $filters, int $unitId, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'mutasi', $unitId, [...$filters, 'paginated' => $paginate], function () use ($period, $filters, $unitId, $paginate): array {
            $start = $period.'-01';
            $end = Carbon::parse($start)->endOfMonth()->toDateString();
            $aggregate = $this->movementAggregate($unitId, $start, $end);
            $query = DB::table('barangs as b')
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->leftJoinSub($aggregate, 'm', 'm.barang_id', '=', 'b.id')
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at');

            $this->applyItemFilters($query, $filters);

            $totals = (clone $query)
                ->selectRaw('COALESCE(SUM(COALESCE(m.opening_qty, 0)), 0) AS saldo_awal')
                ->selectRaw('COALESCE(SUM(COALESCE(m.store_qty, 0)), 0) AS masuk_store')
                ->selectRaw('COALESCE(SUM(COALESCE(m.purchase_qty, 0)), 0) AS masuk_beli_umum')
                ->selectRaw('COALESCE(SUM(COALESCE(m.out_qty, 0)), 0) AS keluar_bersih')
                ->selectRaw('COALESCE(SUM(COALESCE(m.opname_qty, 0)), 0) AS selisih_opname')
                ->selectRaw('COALESCE(SUM(COALESCE(m.opening_qty, 0) + COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) - COALESCE(m.out_qty, 0) + COALESCE(m.opname_qty, 0)), 0) AS saldo_akhir')
                ->selectRaw('COALESCE(SUM((COALESCE(m.opening_qty, 0) + COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) - COALESCE(m.out_qty, 0) + COALESCE(m.opname_qty, 0)) * COALESCE(b.harga_satuan, 0)), 0) AS nilai_stok')
                ->first();

            $itemsQuery = (clone $query)
                ->select([
                    'b.id',
                    'b.kode',
                    'b.nama',
                    'b.harga_satuan',
                    'c.nama as kategori',
                    'u.nama as satuan',
                    'm.opening_qty',
                    'm.store_qty',
                    'm.purchase_qty',
                    'm.out_qty',
                    'm.opname_qty',
                ])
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
                $opname = round((float) ($row->opname_qty ?? 0), 3);
                $hpp = (float) ($row->harga_satuan ?? 0);
                $closing = round($opening + $store + $purchase - $out + $opname, 3);

                return [
                    'kode' => $row->kode,
                    'nama' => $row->nama,
                    'satuan' => $row->satuan ?? '—',
                    'kategori' => $row->kategori ?? 'Umum',
                    'saldo_awal' => $opening,
                    'masuk_store' => $store,
                    'masuk_beli_umum' => $purchase,
                    'keluar_bersih' => $out,
                    'selisih_opname' => $opname,
                    'saldo_akhir' => $closing,
                    'hpp' => $hpp,
                    'nilai_stok' => round($closing * $hpp, 2),
                ];
            });
            if ($itemsPage !== null) {
                $itemsPage->setCollection($items);
                $items = $itemsPage;
            } else {
                $items = $items->all();
            }

            return [
                'items' => $items,
                'totals' => [
                    'saldo_awal' => (float) $totals->saldo_awal,
                    'masuk_store' => (float) $totals->masuk_store,
                    'masuk_beli_umum' => (float) $totals->masuk_beli_umum,
                    'keluar_bersih' => (float) $totals->keluar_bersih,
                    'selisih_opname' => (float) $totals->selisih_opname,
                    'saldo_akhir' => (float) $totals->saldo_akhir,
                    'nilai_stok' => (float) $totals->nilai_stok,
                ],
            ];
        });
    }

    private function movementAggregate(int $unitId, string $start, string $end): Builder
    {
        $endExclusive = Carbon::parse($end)->addDay()->toDateString();
        $zero = 'CAST(0 AS NUMERIC)';
        $sources = [];

        $sources[] = DB::table('mutasi_stoks')
            ->where('unit_bisnis_id', $unitId)
            ->where('jenis_mutasi', 'stok_awal')
            ->where('tanggal', '<', $start)
            ->select('barang_id')
            ->selectRaw("SUM(qty_perubahan) AS opening_qty, {$zero} AS store_qty, {$zero} AS purchase_qty, {$zero} AS out_qty, {$zero} AS opname_qty")
            ->groupBy('barang_id');

        $sources[] = DB::table('detail_penerimaans as d')
            ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'posted')
            ->where('h.sumber_penerimaan', '!=', 'store')
            ->where('h.tanggal_penerimaan', '<', $endExclusive)
            ->select('d.barang_id')
            ->selectRaw(
                'SUM(CASE WHEN h.tanggal_penerimaan < ? THEN d.qty_real ELSE 0 END) AS opening_qty, '.
                "{$zero} AS store_qty, ".
                'SUM(CASE WHEN h.tanggal_penerimaan >= ? THEN d.qty_real ELSE 0 END) AS purchase_qty, '.
                "{$zero} AS out_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $sources[] = DB::table('detail_penerimaans as d')
            ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'posted')
            ->where('h.sumber_penerimaan', 'store')
            ->where('h.tanggal_penerimaan', '<', $endExclusive)
            ->select('d.barang_id')
            ->selectRaw(
                'SUM(CASE WHEN h.tanggal_penerimaan < ? THEN d.qty_real ELSE 0 END) AS opening_qty, '.
                'SUM(CASE WHEN h.tanggal_penerimaan >= ? THEN d.qty_real ELSE 0 END) AS store_qty, '.
                "{$zero} AS purchase_qty, {$zero} AS out_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $sources[] = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'posted')
            ->where('h.tanggal_pengeluaran', '<', $endExclusive)
            ->select('d.barang_id')
            ->selectRaw(
                'SUM(CASE WHEN h.tanggal_pengeluaran < ? THEN -(d.qty) ELSE 0 END) AS opening_qty, '.
                "{$zero} AS store_qty, {$zero} AS purchase_qty, ".
                "SUM(CASE WHEN h.tanggal_pengeluaran >= ? THEN d.qty ELSE 0 END) AS out_qty, {$zero} AS opname_qty",
                [$start, $start],
            )
            ->groupBy('d.barang_id');

        $opnameDelta = 'COALESCE(d.qty_fisik, d.qty_sistem) - d.qty_sistem';
        $sources[] = DB::table('detail_stok_opname as d')
            ->join('stok_opnames as h', 'h.id', '=', 'd.stok_opname_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->whereIn('h.status', ['disetujui', 'selesai'])
            ->whereRaw('h.tanggal_opname::date <= ?', [$end])
            ->select('d.barang_id')
            ->selectRaw(
                "SUM(CASE WHEN h.tanggal_opname::date < ? THEN {$opnameDelta} ELSE 0 END) AS opening_qty, ".
                "{$zero} AS store_qty, {$zero} AS purchase_qty, {$zero} AS out_qty, ".
                "SUM(CASE WHEN h.tanggal_opname::date >= ? THEN {$opnameDelta} ELSE 0 END) AS opname_qty",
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
