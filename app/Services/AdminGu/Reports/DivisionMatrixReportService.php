<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DivisionMatrixReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'matriks', $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate): array {
            $start = $period.'-01';
            $end = Carbon::parse($start)->endOfMonth()->toDateString();
            $divisions = DB::table('divisi_pemintas')
                ->where('unit_bisnis_id', $unitBisnisId)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama'])
                ->map(static fn (object $division): array => [
                    'id' => (int) $division->id_divisi_peminta,
                    'nama' => $division->nama,
                ])
                ->all();

            $outboundRows = DB::table('detail_pengeluarans as d')
                ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'd.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->where('h.unit_bisnis_id', $unitBisnisId)
                ->where('h.status', 'posted')
                ->whereDate('h.tanggal_pengeluaran', '>=', $start)
                ->whereDate('h.tanggal_pengeluaran', '<=', $end)
                ->whereNotNull('d.barang_id')
                ->where('d.qty', '>', 0)
                ->select([
                    'd.barang_id',
                    'd.divisi_peminta_id',
                    DB::raw('d.qty as net_qty'),
                    DB::raw('d.qty * COALESCE(NULLIF(d.hpp_unit_saat_transaksi, 0), s.hpp_terakhir, 0) as net_value'),
                ]);

            // Deduct usable ('layak') returns per division so reports reflect net consumption
            $returnRows = DB::table('detail_pengembalians as dp')
                ->join('pengembalians as r', 'r.id', '=', 'dp.pengembalian_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'dp.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->where('r.unit_bisnis_id', $unitBisnisId)
                ->where('r.status', 'posted')
                ->whereNotNull('r.divisi_peminta_id')
                ->whereDate('r.tanggal_pengembalian', '>=', $start)
                ->whereDate('r.tanggal_pengembalian', '<=', $end)
                ->where('dp.qty_layak_pakai', '>', 0)
                ->select([
                    'dp.barang_id',
                    'r.divisi_peminta_id',
                    DB::raw('(-1 * dp.qty_layak_pakai) as net_qty'),
                    DB::raw('(-1 * dp.qty_layak_pakai * COALESCE(NULLIF(dp.nilai_unit_referensi, 0), s.hpp_terakhir, 0)) as net_value'),
                ]);

            $aggregates = DB::query()
                ->fromSub($outboundRows->unionAll($returnRows), 'd')
                ->select('d.barang_id');

            foreach ($divisions as $division) {
                $id = $division['id'];
                $divisionMatch = 'd.divisi_peminta_id = ?';
                $aggregates->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$divisionMatch} THEN d.net_qty ELSE 0 END), 0) AS division_{$id}_qty",
                    [$id],
                )->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$divisionMatch} THEN d.net_value ELSE 0 END), 0) AS division_{$id}_value",
                    [$id],
                );
            }

            $aggregates->selectRaw('COALESCE(SUM(d.net_qty), 0) AS total_qty')
                ->selectRaw('COALESCE(SUM(d.net_value), 0) AS total_value')
                ->groupBy('d.barang_id');

            $itemsQuery = DB::table('barangs as b')
                ->join('stoks as st', static function ($join) use ($unitBisnisId): void {
                    $join->on('st.barang_id', '=', 'b.id')
                        ->where('st.unit_bisnis_id', '=', $unitBisnisId)
                        ->where('st.is_aktif', '=', true);
                })
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->leftJoinSub($aggregates, 'm', 'm.barang_id', '=', 'b.id')
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at');
            $this->applyItemFilters($itemsQuery, $filters);
            $totalsQuery = clone $itemsQuery;
            $totalsQuery->selectRaw('COALESCE(SUM(COALESCE(m.total_qty, 0)), 0) AS total_qty')
                ->selectRaw('COALESCE(SUM(COALESCE(m.total_value, 0)), 0) AS total_value');
            foreach ($divisions as $division) {
                $id = $division['id'];
                $totalsQuery->selectRaw("COALESCE(SUM(COALESCE(m.division_{$id}_qty, 0)), 0) AS division_{$id}_qty")
                    ->selectRaw("COALESCE(SUM(COALESCE(m.division_{$id}_value, 0)), 0) AS division_{$id}_value");
            }
            $totalsRow = $totalsQuery->first();

            $itemsQuery->select(['b.id', 'b.kode', 'b.nama', 'c.nama as kategori', 'u.nama as satuan'])
                ->selectRaw('COALESCE(m.total_qty, 0) AS total_qty')
                ->selectRaw('COALESCE(m.total_value, 0) AS total_value');

            foreach ($divisions as $division) {
                $id = $division['id'];
                $itemsQuery->selectRaw("COALESCE(m.division_{$id}_qty, 0) AS division_{$id}_qty")
                    ->selectRaw("COALESCE(m.division_{$id}_value, 0) AS division_{$id}_value");
            }

            $itemsQuery->orderBy('b.kode');
            $itemsPage = $paginate
                ? $itemsQuery->paginate(self::PAGE_SIZE)->withQueryString()
                : null;
            $rows = $itemsPage?->getCollection() ?? $itemsQuery->get();
            $totals = [
                'qty' => (float) ($totalsRow->total_qty ?? 0),
                'value' => (float) ($totalsRow->total_value ?? 0),
                'divisions' => [],
            ];
            foreach ($divisions as $division) {
                $id = $division['id'];
                $totals['divisions'][$id] = [
                    'qty' => (float) ($totalsRow->{'division_'.$id.'_qty'} ?? 0),
                    'value' => (float) ($totalsRow->{'division_'.$id.'_value'} ?? 0),
                ];
            }

            $items = $rows->map(static function (object $row) use ($divisions): array {
                $divisionValues = [];
                foreach ($divisions as $division) {
                    $id = $division['id'];
                    $qty = (float) ($row->{'division_'.$id.'_qty'} ?? 0);
                    $value = (float) ($row->{'division_'.$id.'_value'} ?? 0);
                    $divisionValues[$id] = ['qty' => $qty, 'value' => $value];
                }

                $qty = (float) $row->total_qty;
                $value = (float) $row->total_value;

                return [
                    'kode' => $row->kode,
                    'nama' => $row->nama,
                    'kategori' => $row->kategori ?? 'Umum',
                    'satuan' => $row->satuan ?? '—',
                    'divisions' => $divisionValues,
                    'total_qty' => $qty,
                    'total_value' => $value,
                ];
            });
            if ($itemsPage !== null) {
                $itemsPage->setCollection($items);
                $items = $itemsPage;
            } else {
                $items = $items->all();
            }

            return ['divisions' => $divisions, 'items' => $items, 'totals' => $totals];
        });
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
