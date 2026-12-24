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

    public function report(string $period, array $filters, int $unitId, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'matriks', $unitId, [...$filters, 'paginated' => $paginate], function () use ($period, $filters, $unitId, $paginate): array {
            $start = $period.'-01';
            $end = Carbon::parse($start)->endOfMonth()->toDateString();
            $endExclusive = Carbon::parse($end)->addDay()->toDateString();
            $divisions = DB::table('divisi_pemintas')
                ->where('unit_bisnis_id', $unitId)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama'])
                ->map(static fn (object $division): array => [
                    'id' => (int) $division->id_divisi_peminta,
                    'nama' => $division->nama,
                ])
                ->all();

            $netQuantity = 'GREATEST(d.qty, 0)';
            $unitCost = 'COALESCE(NULLIF(d.hpp_unit_saat_transaksi, 0), b.harga_satuan, 0)';
            $aggregates = DB::table('detail_pengeluarans as d')
                ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
                ->leftJoin('barangs as b', 'b.id', '=', 'd.barang_id')
                ->where('h.unit_bisnis_id', $unitId)
                ->where('h.status', 'posted')
                ->where('h.tanggal_pengeluaran', '>=', $start)
                ->where('h.tanggal_pengeluaran', '<', $endExclusive)
                ->whereNotNull('d.barang_id')
                ->select('d.barang_id');

            foreach ($divisions as $division) {
                $id = $division['id'];
                $divisionMatch = 'd.divisi_peminta_id = ?';
                $aggregates->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$divisionMatch} THEN {$netQuantity} ELSE 0 END), 0) AS division_{$id}_qty",
                    [$id],
                )->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$divisionMatch} THEN ({$netQuantity}) * ({$unitCost}) ELSE 0 END), 0) AS division_{$id}_value",
                    [$id],
                );
            }

            $aggregates->selectRaw("COALESCE(SUM({$netQuantity}), 0) AS total_qty")
                ->selectRaw("COALESCE(SUM(({$netQuantity}) * ({$unitCost})), 0) AS total_value")
                ->groupBy('d.barang_id');

            $itemsQuery = DB::table('barangs as b')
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

            $itemsQuery->select(['b.id', 'b.kode', 'b.nama', 'u.nama as satuan'])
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
