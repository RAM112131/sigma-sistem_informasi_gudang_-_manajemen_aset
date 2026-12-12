<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Models\KategoriBarang;
use Illuminate\Support\Carbon;

class AdminGuReportService
{
    public function __construct(
        private readonly StockMutationReportService $stockMutationReportService,
        private readonly DivisionMatrixReportService $divisionMatrixReportService,
        private readonly InboundSourceReportService $inboundSourceReportService,
        private readonly OpnameDiscrepancyReportService $opnameDiscrepancyReportService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function pageData(array $filters, ?int $unitBisnisId = null): array
    {
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $report = $this->report($normalized, paginate: true, unitBisnisId: $unitBisnisId);
        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama']);

        return [
            'categories' => $categories,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'reportStatus' => 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $report,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function exportData(array $filters, ?int $unitBisnisId = null): array
    {
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();

        return [
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'reportStatus' => 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $this->report($normalized, paginate: false, unitBisnisId: $unitBisnisId),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function report(array $filters, bool $paginate, ?int $unitBisnisId = null): array
    {
        return match ($filters['tab']) {
            'matriks' => $this->divisionMatrixReportService->report($filters['period'], $filters, $paginate),
            'pemasukan' => $this->inboundSourceReportService->report($filters['period'], $filters, $paginate),
            'selisih' => $this->opnameDiscrepancyReportService->report($filters['period'], $filters, $paginate),
            default => $this->stockMutationReportService->report($filters['period'], $filters, $paginate, $unitBisnisId),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{period: string, tab: string, category_id: int|null, search: string, source_type: string|null, matrix_mode: string, page: int, opname_page: int, damaged_page: int}
     */
    private function normalizeFilters(array $filters): array
    {
        return [
            'period' => (string) ($filters['period'] ?? now()->format('Y-m')),
            'tab' => (string) ($filters['tab'] ?? 'mutasi'),
            'category_id' => isset($filters['category_id']) && $filters['category_id'] !== ''
                ? (int) $filters['category_id']
                : null,
            'search' => trim((string) ($filters['search'] ?? '')),
            'source_type' => $filters['source_type'] ?? null,
            'matrix_mode' => (string) ($filters['matrix_mode'] ?? 'qty'),
            'page' => max(1, (int) ($filters['page'] ?? 1)),
            'opname_page' => max(1, (int) ($filters['opname_page'] ?? 1)),
            'damaged_page' => max(1, (int) ($filters['damaged_page'] ?? 1)),
        ];
    }
}
