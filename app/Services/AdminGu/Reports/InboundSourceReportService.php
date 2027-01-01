<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InboundSourceReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        $view = (string) ($filters['view'] ?? 'dokumen');

        return $this->cache->remember($period, 'pemasukan_'.$view, $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate, $view): array {
            $start = $period.'-01';
            $endDate = Carbon::parse($start)->endOfMonth();
            $end = $endDate->toDateString();

            $direct = $this->sourceQuery($unitBisnisId, $start, $end, $filters, 'supplier');
            $storeReceipts = $this->sourceQuery($unitBisnisId, $start, $end, $filters, 'store');
            $storeSummary = $this->summarize($storeReceipts);
            $purchaseSummary = $this->summarize($direct);
            $kpi = [
                'store_value' => $storeSummary['total_value'],
                'store_documents' => $storeSummary['document_count'],
                'purchase_value' => $purchaseSummary['total_value'],
                'purchase_documents' => $purchaseSummary['document_count'],
                'total_value' => $storeSummary['total_value'] + $purchaseSummary['total_value'],
            ];

            if ($view === 'supplier') {
                return [
                    'view' => 'supplier',
                    'kpi' => $kpi,
                    'items' => $this->supplierSummary($unitBisnisId, $start, $end, $filters),
                ];
            }

            if ($view === 'matrix') {
                return [
                    'view' => 'matrix',
                    'kpi' => $kpi,
                    ...$this->purchaseMatrix($unitBisnisId, $start, $end, $endDate->daysInMonth, $filters, $paginate),
                ];
            }

            $documentsQuery = DB::query()
                ->fromSub($direct->unionAll($storeReceipts), 'documents')
                ->select([
                    'documents.document_number',
                    'documents.verified_at',
                    'documents.source_name',
                    'documents.reference_number',
                    'documents.sku_count',
                    'documents.physical_condition',
                    'documents.total_value',
                    'documents.follow_up',
                    'documents.source_type',
                ]);
            if (! empty($filters['source_type'])) {
                $documentsQuery->where('documents.source_type', $filters['source_type']);
            }
            $documentsQuery->orderByDesc('documents.verified_at')
                ->orderByDesc('documents.document_number');

            if ($paginate) {
                $documents = $documentsQuery
                    ->paginate(self::PAGE_SIZE, ['*'], 'page', (int) ($filters['page'] ?? 1))
                    ->withQueryString();
                $documents->setCollection($documents->getCollection()->map(
                    fn (object $document): array => $this->formatDocument($document),
                ));
            } else {
                $documents = $documentsQuery->get()
                    ->map(fn (object $document): array => $this->formatDocument($document))
                    ->all();
            }

            return [
                'view' => 'dokumen',
                'documents' => $documents,
                'kpi' => $kpi,
            ];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplierSummary(int $unitBisnisId, string $start, string $end, array $filters): array
    {
        $baseQuery = DB::table('penerimaans as h')
            ->join('detail_penerimaans as d', 'd.penerimaan_id', '=', 'h.id')
            ->leftJoin('barangs as b', 'b.id', '=', 'd.barang_id')
            ->leftJoin('suppliers as s', 's.id_supplier', '=', 'h.supplier_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->whereBetween('h.tanggal_penerimaan', [$start.' 00:00:00', $end.' 23:59:59']);

        if (! empty($filters['source_type'])) {
            $source = $filters['source_type'] === 'store' ? 'store' : 'supplier';
            $baseQuery->where('h.sumber_penerimaan', $source);
        }

        $this->applyDetailFilters($baseQuery, $filters);

        $supplierNameExpr = "COALESCE(s.nama, CASE WHEN h.sumber_penerimaan = 'store' THEN 'Tamanhati Store' ELSE 'Supplier Eksternal' END)";
        $sourceTypeExpr = "CASE WHEN h.sumber_penerimaan = 'store' THEN 'store' ELSE 'direct_purchase' END";
        $valueExpr = 'COALESCE(NULLIF(d.total_netto, 0), COALESCE(d.qty_real, 0) * COALESCE(d.cost, 0))';

        $summaries = (clone $baseQuery)
            ->selectRaw('h.supplier_id AS supplier_id')
            ->selectRaw("{$supplierNameExpr} AS supplier_name")
            ->selectRaw("{$sourceTypeExpr} AS source_type")
            ->selectRaw('COUNT(DISTINCT h.id) AS document_count')
            ->selectRaw('COUNT(DISTINCT d.barang_id) AS sku_count')
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_qty')
            ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
            ->groupByRaw("h.supplier_id, {$supplierNameExpr}, {$sourceTypeExpr}")
            ->orderByDesc('total_value')
            ->get();

        if ($summaries->isEmpty()) {
            return [];
        }

        $poRows = (clone $baseQuery)
            ->whereNotNull('h.nomor_po_eksternal')
            ->whereRaw("TRIM(h.nomor_po_eksternal) <> ''")
            ->selectRaw('h.supplier_id AS supplier_id')
            ->selectRaw("{$sourceTypeExpr} AS source_type")
            ->select('h.nomor_po_eksternal')
            ->distinct()
            ->get();

        $poByKey = [];
        foreach ($poRows as $poRow) {
            $supplierKey = $poRow->supplier_id !== null ? (string) $poRow->supplier_id : 'none';
            $poByKey[$poRow->source_type.'|'.$supplierKey][] = trim((string) $poRow->nomor_po_eksternal);
        }

        return $summaries
            ->map(static function (object $row) use ($poByKey): array {
                $supplierKey = $row->supplier_id !== null ? (string) $row->supplier_id : 'none';
                $key = $row->source_type.'|'.$supplierKey;

                return [
                    'supplier_id' => $row->supplier_id !== null ? (int) $row->supplier_id : null,
                    'supplier_name' => (string) $row->supplier_name,
                    'source_type' => (string) $row->source_type,
                    'document_count' => (int) $row->document_count,
                    'sku_count' => (int) $row->sku_count,
                    'po_numbers' => array_values(array_unique($poByKey[$key] ?? [])),
                    'total_qty' => round((float) $row->total_qty, 4),
                    'total_value' => round((float) $row->total_value, 2),
                ];
            })
            ->all();
    }

    private function purchaseMatrix(int $unitBisnisId, string $start, string $end, int $daysInMonth, array $filters, bool $paginate): array
    {
        $baseQuery = DB::table('detail_penerimaans as d')
            ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
            ->join('barangs as b', 'b.id', '=', 'd.barang_id')
            ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
            ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->whereBetween('h.tanggal_penerimaan', [$start.' 00:00:00', $end.' 23:59:59']);

        if (! empty($filters['source_type'])) {
            $source = $filters['source_type'] === 'store' ? 'store' : 'supplier';
            $baseQuery->where('h.sumber_penerimaan', $source);
        }

        $this->applyDetailFilters($baseQuery, $filters);
        $valueExpr = 'COALESCE(NULLIF(d.total_netto, 0), COALESCE(d.qty_real, 0) * COALESCE(d.cost, 0))';

        $dailyRows = (clone $baseQuery)
            ->select([
                'd.barang_id',
                'h.tanggal_penerimaan as trx_date',
            ])
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_qty')
            ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
            ->groupBy('d.barang_id', 'h.tanggal_penerimaan')
            ->get();

        $columnTotals = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $columnTotals[$day] = ['qty' => 0.0, 'value' => 0.0];
        }

        $grandQty = 0.0;
        $grandValue = 0.0;
        $matrixByBarang = [];
        foreach ($dailyRows as $row) {
            $bId = (int) $row->barang_id;
            $day = (int) Carbon::parse((string) $row->trx_date)->format('j');
            $qty = round((float) $row->total_qty, 4);
            $val = round((float) $row->total_value, 2);

            $matrixByBarang[$bId][$day] = [
                'qty' => $qty,
                'value' => $val,
                'price' => $qty > 0 ? round($val / $qty, 2) : 0.0,
            ];
            $columnTotals[$day]['qty'] += $qty;
            $columnTotals[$day]['value'] += $val;
            $grandQty += $qty;
            $grandValue += $val;
        }

        $itemQuery = (clone $baseQuery)
            ->select([
                'b.id',
                'b.kode',
                'b.nama',
                'c.nama as kategori',
                'u.nama as satuan',
            ])
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_qty')
            ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
            ->groupBy('b.id', 'b.kode', 'b.nama', 'c.nama', 'u.nama')
            ->orderBy('b.kode');

        $page = $paginate
            ? $itemQuery->paginate(self::PAGE_SIZE, ['*'], 'page', (int) ($filters['page'] ?? 1))->withQueryString()
            : null;
        $rows = $page?->getCollection() ?? $itemQuery->get();

        $items = $rows->map(static function (object $row) use ($daysInMonth, $matrixByBarang): array {
            $bId = (int) $row->id;
            $days = [];
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $days[$day] = $matrixByBarang[$bId][$day] ?? ['qty' => 0.0, 'value' => 0.0, 'price' => 0.0];
            }

            return [
                'barang_id' => $bId,
                'kode' => $row->kode,
                'nama' => $row->nama,
                'kategori' => $row->kategori ?? 'Umum',
                'satuan' => $row->satuan ?? '—',
                'days' => $days,
                'total_qty' => round((float) $row->total_qty, 4),
                'total_value' => round((float) $row->total_value, 2),
            ];
        });

        if ($page !== null) {
            $page->setCollection($items);
            $itemsResult = $page;
        } else {
            $itemsResult = $items->all();
        }

        return [
            'days_in_month' => $daysInMonth,
            'items' => $itemsResult,
            'column_totals' => $columnTotals,
            'totals' => [
                'qty' => round($grandQty, 4),
                'value' => round($grandValue, 2),
            ],
        ];
    }

    private function sourceQuery(int $unitBisnisId, string $start, string $end, array $filters, string|array $sumber): Builder
    {
        $sources = (array) $sumber;
        $isStore = in_array('store', $sources, true);
        $sourceType = $isStore ? 'store' : 'direct_purchase';
        $defaultName = $isStore ? 'Tamanhati Store' : 'Supplier Eksternal';

        $query = DB::table('penerimaans as h')
            ->join('detail_penerimaans as d', 'd.penerimaan_id', '=', 'h.id')
            ->leftJoin('barangs as b', 'b.id', '=', 'd.barang_id')
            ->leftJoin('suppliers as s', 's.id_supplier', '=', 'h.supplier_id')
            ->leftJoin('pengeluarans as ps', 'ps.id', '=', 'h.pengeluaran_store_id')
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->whereIn('h.sumber_penerimaan', $sources)
            ->whereBetween('h.tanggal_penerimaan', [$start.' 00:00:00', $end.' 23:59:59']);

        $this->applyDetailFilters($query, $filters);

        return $query
            ->select([
                'h.nomor_penerimaan as document_number',
                'h.posted_at as verified_at',
            ])
            ->selectRaw('COALESCE(s.nama, ?) AS source_name', [$defaultName])
            ->selectRaw("COALESCE(ps.nomor_pengeluaran, h.nomor_po_eksternal, h.nomor_pr_eksternal, '—') AS reference_number")
            ->selectRaw('COUNT(DISTINCT d.barang_id) AS sku_count')
            ->selectRaw("CASE WHEN SUM(COALESCE(d.qty_return, 0)) > 0 THEN 'Retur' ELSE 'Sesuai' END AS physical_condition")
            ->selectRaw('COALESCE(SUM(COALESCE(NULLIF(d.total_netto, 0), d.qty_real * d.cost)), 0) AS total_value')
            ->selectRaw('h.catatan AS follow_up')
            ->selectRaw('? AS source_type', [$sourceType])
            ->groupBy('h.id', 'h.nomor_penerimaan', 'h.posted_at', 's.nama', 'ps.nomor_pengeluaran', 'h.nomor_po_eksternal', 'h.nomor_pr_eksternal', 'h.catatan');
    }

    private function summarize(Builder $receipts): array
    {
        $summary = DB::query()
            ->fromSub(clone $receipts, 'receipt_documents')
            ->selectRaw('COUNT(*) AS document_count')
            ->selectRaw('COALESCE(SUM(total_value), 0) AS total_value')
            ->first();

        return [
            'document_count' => (int) ($summary->document_count ?? 0),
            'total_value' => (float) ($summary->total_value ?? 0),
        ];
    }

    private function formatDocument(object $document): array
    {
        return [
            'document_number' => $document->document_number,
            'verified_at' => $document->verified_at,
            'source_name' => $document->source_name,
            'reference_number' => $document->reference_number,
            'sku_count' => (int) $document->sku_count,
            'physical_condition' => $document->physical_condition,
            'total_value' => (float) $document->total_value,
            'follow_up' => $document->follow_up,
            'source_type' => $document->source_type,
        ];
    }

    private function applyDetailFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category_id'])) {
            $query->where('b.kategori_id', (int) $filters['category_id']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['b.kode', 'b.nama', 'd.deskripsi_barang']);
        }
    }
}
