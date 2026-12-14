<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Models\KategoriBarang;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
    public function pageData(array $filters): array
    {
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $report = $this->report($normalized, paginate: true);
        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama']);

        $startDate = $period->copy()->toDateString();
        $endDate = $period->copy()->endOfMonth()->toDateString();

        $usageBreakdown = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->whereBetween('h.tanggal_pengeluaran', [$startDate, $endDate])
            ->where('h.status', 'posted')
            ->groupBy('d.kategori_penggunaan')
            ->selectRaw("COALESCE(NULLIF(d.kategori_penggunaan, ''), 'belum_diklasifikasikan') as kategori")
            ->selectRaw('COALESCE(SUM(d.qty), 0) as total_qty')
            ->selectRaw('COALESCE(SUM(d.nilai_pengeluaran), 0) as total_nilai')
            ->get();

        $dailyHppTotal = DB::table('hpp_histories')
            ->whereBetween('tanggal_efektif', [$startDate, $endDate])
            ->selectRaw('COUNT(DISTINCT barang_id) as sku_count, COALESCE(SUM(nilai_keluar), 0) as total_nilai_keluar')
            ->first();

        return [
            'categories' => $categories,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'reportStatus' => 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $report,
            'usageBreakdown' => $usageBreakdown,
            'dailyHppTotal' => $dailyHppTotal,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function exportData(array $filters): array
    {
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();

        return [
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'reportStatus' => 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $this->report($normalized, paginate: false),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function report(array $filters, bool $paginate): array
    {
        return match ($filters['tab']) {
            'matriks' => $this->divisionMatrixReportService->report($filters['period'], $filters, $paginate),
            'pemasukan' => $this->inboundSourceReportService->report($filters['period'], $filters, $paginate),
            'selisih' => $this->opnameDiscrepancyReportService->report($filters['period'], $filters, $paginate),
            default => $this->stockMutationReportService->report($filters['period'], $filters, $paginate),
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
