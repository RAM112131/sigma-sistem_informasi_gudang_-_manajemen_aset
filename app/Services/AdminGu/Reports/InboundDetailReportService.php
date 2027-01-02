<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class InboundDetailReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'pembelian', $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate): array {
            $monthStart = Carbon::parse($period.'-01');
            $selectedDay = isset($filters['day']) && $filters['day'] !== '' ? (int) $filters['day'] : null;
            if ($selectedDay !== null) {
                $clampedDay = min(max(1, $selectedDay), (int) $monthStart->daysInMonth);
                $dayDate = $monthStart->copy()->day($clampedDay)->toDateString();
                $start = $dayDate.' 00:00:00';
                $end = $dayDate.' 23:59:59';
            } else {
                $start = $monthStart->toDateString().' 00:00:00';
                $end = $monthStart->copy()->endOfMonth()->toDateString().' 23:59:59';
            }

            $query = DB::table('detail_penerimaans as d')
                ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
                ->leftJoin('barangs as b', 'b.id', '=', 'd.barang_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', DB::raw('COALESCE(d.satuan_id, b.satuan_id)'))
                ->leftJoin('suppliers as sup', 'sup.id_supplier', '=', 'h.supplier_id')
                ->leftJoin('pengeluarans as ps', 'ps.id', '=', 'h.pengeluaran_store_id')
                ->where('h.unit_bisnis_id', $unitBisnisId)
                ->where('h.status', 'posted')
                ->whereDate('h.tanggal_penerimaan', '>=', substr($start, 0, 10))
                ->whereDate('h.tanggal_penerimaan', '<=', substr($end, 0, 10));

            $this->applyFilters($query, $filters);

            $valueExpr = 'COALESCE(NULLIF(d.total_netto, 0), COALESCE(d.qty_real, 0) * COALESCE(d.cost, 0))';
            $totalsRow = (clone $query)
                ->selectRaw('COUNT(DISTINCT h.id) AS total_docs')
                ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_qty')
                ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
                ->selectRaw("COALESCE(SUM(CASE WHEN h.sumber_penerimaan = 'store' THEN {$valueExpr} ELSE 0 END), 0) AS store_value")
                ->selectRaw("COALESCE(SUM(CASE WHEN h.sumber_penerimaan != 'store' THEN {$valueExpr} ELSE 0 END), 0) AS supplier_value")
                ->first();

            $itemsQuery = (clone $query)
                ->select([
                    'd.id as detail_id',
                    'h.id as penerimaan_id',
                    'h.nomor_penerimaan',
                    'h.tanggal_penerimaan',
                    'h.sumber_penerimaan',
                    'ps.nomor_pengeluaran as nomor_pengeluaran_store',
                    'sup.nama as supplier_nama',
                    'b.kode as barang_kode',
                    'b.nama as barang_nama',
                    'u.nama as satuan_nama',
                    'd.qty_receipt',
                    'd.qty_real',
                    'd.qty_return',
                    'd.cost',
                    'd.total_netto',
                ])
                ->orderByDesc('h.tanggal_penerimaan')
                ->orderByDesc('h.id')
                ->orderBy('d.id');

            $page = $paginate
                ? $itemsQuery->paginate(self::PAGE_SIZE)->withQueryString()
                : null;
            $rows = $page?->getCollection() ?? $itemsQuery->get();

            $items = $rows->map(static function (object $row): array {
                $qtyReal = (float) ($row->qty_real ?? 0);
                $cost = (float) ($row->cost ?? 0);
                $netto = (float) ($row->total_netto ?? 0);
                $totalValue = $netto > 0 ? $netto : round($qtyReal * $cost, 2);
                $isStore = $row->sumber_penerimaan === 'store';

                return [
                    'detail_id' => (int) $row->detail_id,
                    'penerimaan_id' => (int) $row->penerimaan_id,
                    'tanggal' => Carbon::parse((string) $row->tanggal_penerimaan)->format('d/m/Y'),
                    'nomor_penerimaan' => (string) $row->nomor_penerimaan,
                    'kode' => (string) ($row->barang_kode ?? '—'),
                    'nama' => (string) ($row->barang_nama ?? '—'),
                    'satuan' => (string) ($row->satuan_nama ?? '—'),
                    'is_store' => $isStore,
                    'source_name' => $isStore
                        ? 'Tamanhati Store'
                        : (string) ($row->supplier_nama ?: '—'),
                    'nomor_po' => (string) ($row->nomor_pengeluaran_store ?: '—'),
                    'qty_receipt' => (float) ($row->qty_receipt ?? 0),
                    'qty_real' => $qtyReal,
                    'qty_return' => (float) ($row->qty_return ?? 0),
                    'harga_unit' => $cost,
                    'total_nilai' => $totalValue,
                    'url' => route('unit-bisnis.admin-gu.transaksi.penerimaan.show', ['penerimaan' => $row->penerimaan_id]),
                ];
            });

            if ($page !== null) {
                $page->setCollection($items);
                $items = $page;
            } else {
                $items = $items->all();
            }

            return [
                'items' => $items,
                'totals' => [
                    'total_docs' => (int) ($totalsRow->total_docs ?? 0),
                    'total_qty' => (float) ($totalsRow->total_qty ?? 0),
                    'total_value' => (float) ($totalsRow->total_value ?? 0),
                    'store_value' => (float) ($totalsRow->store_value ?? 0),
                    'supplier_value' => (float) ($totalsRow->supplier_value ?? 0),
                ],
            ];
        });
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category_id'])) {
            $query->where('b.kategori_id', (int) $filters['category_id']);
        }

        if (($filters['source_type'] ?? null) === 'store') {
            $query->where('h.sumber_penerimaan', 'store');
        } elseif (($filters['source_type'] ?? null) === 'direct_purchase') {
            $query->where('h.sumber_penerimaan', '!=', 'store');
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['b.kode', 'b.nama', 'h.nomor_penerimaan', 'ps.nomor_pengeluaran', 'sup.nama']);
        }
    }
}
