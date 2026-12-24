<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Models\KategoriBarang;
use App\Models\UnitBisnis;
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

    public function pageData(array $filters, UnitBisnis $unit): array
    {
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $unitId = (int) $unit->getKey();
        $report = $this->report($normalized, $unitId, paginate: true);
        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama']);

        $startDate = $period->copy()->toDateString();
        $endDateExclusive = $period->copy()->addMonthNoOverflow()->toDateString();

        $usageBreakdown = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->where('h.tanggal_pengeluaran', '>=', $startDate)
            ->where('h.tanggal_pengeluaran', '<', $endDateExclusive)
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'posted')
            ->groupBy('d.kategori_penggunaan')
            ->selectRaw("COALESCE(NULLIF(d.kategori_penggunaan, ''), 'belum_diklasifikasikan') as kategori")
            ->selectRaw('COALESCE(SUM(d.qty), 0) as total_qty')
            ->selectRaw('COALESCE(SUM(d.nilai_pengeluaran), 0) as total_nilai')
            ->get();

        $dailyHppTotal = DB::table('hpp_histories')
            ->where('unit_bisnis_id', $unitId)
            ->where('tanggal_efektif', '>=', $startDate)
            ->where('tanggal_efektif', '<', $endDateExclusive)
            ->selectRaw('COUNT(DISTINCT barang_id) as sku_count, COALESCE(SUM(nilai_keluar), 0) as total_nilai_keluar')
            ->first();

        return [
            'unit' => $unit,
            'categories' => $categories,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'reportStatus' => 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $report,
            'usageBreakdown' => $usageBreakdown,
            'dailyHppTotal' => $dailyHppTotal,
        ];
    }

    public function exportData(array $filters, UnitBisnis $unit): array
    {
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();

        return [
            'unit' => $unit,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'reportStatus' => 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $this->report($normalized, (int) $unit->getKey(), paginate: false),
        ];
    }

    private function report(array $filters, int $unitId, bool $paginate): array
    {
        return match ($filters['tab']) {
            'matriks' => $this->divisionMatrixReportService->report($filters['period'], $filters, $unitId, $paginate),
            'pemasukan' => $this->inboundSourceReportService->report($filters['period'], $filters, $unitId, $paginate),
            'selisih' => $this->opnameDiscrepancyReportService->report($filters['period'], $filters, $unitId, $paginate),
            default => $this->stockMutationReportService->report($filters['period'], $filters, $unitId, $paginate),
        };
    }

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
