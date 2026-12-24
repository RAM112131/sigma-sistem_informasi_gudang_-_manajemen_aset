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

    public function report(string $period, array $filters, int $unitId, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'pemasukan', $unitId, [...$filters, 'paginated' => $paginate], function () use ($period, $filters, $unitId, $paginate): array {
            $start = $period.'-01';
            $end = Carbon::parse($start)->endOfMonth()->toDateString();

            $direct = $this->sourceQuery($start, $end, $filters, 'supplier', $unitId);
            $storeReceipts = $this->sourceQuery($start, $end, $filters, 'store', $unitId);
            $storeSummary = $this->summarize($storeReceipts);
            $purchaseSummary = $this->summarize($direct);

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
                'documents' => $documents,
                'kpi' => [
                    'store_value' => $storeSummary['total_value'],
                    'store_documents' => $storeSummary['document_count'],
                    'purchase_value' => $purchaseSummary['total_value'],
                    'purchase_documents' => $purchaseSummary['document_count'],
                    'total_value' => $storeSummary['total_value'] + $purchaseSummary['total_value'],
                ],
            ];
        });
    }

    private function sourceQuery(string $start, string $end, array $filters, string|array $sumber, int $unitId): Builder
    {
        $endExclusive = Carbon::parse($end)->addDay()->toDateString();
        $sources = (array) $sumber;
        $isStore = in_array('store', $sources, true);
        $sourceType = $isStore ? 'store' : 'direct_purchase';
        $defaultName = $isStore ? 'Tamanhati Store' : 'Supplier Eksternal';

        $query = DB::table('penerimaans as h')
            ->join('detail_penerimaans as d', 'd.penerimaan_id', '=', 'h.id')
            ->leftJoin('barangs as b', 'b.id', '=', 'd.barang_id')
            ->leftJoin('suppliers as s', 's.id_supplier', '=', 'h.supplier_id')
            ->leftJoin('pengeluarans as ps', 'ps.id', '=', 'h.pengeluaran_store_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'posted')
            ->whereIn('h.sumber_penerimaan', $sources)
            ->where('h.tanggal_penerimaan', '>=', $start)
            ->where('h.tanggal_penerimaan', '<', $endExclusive);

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
