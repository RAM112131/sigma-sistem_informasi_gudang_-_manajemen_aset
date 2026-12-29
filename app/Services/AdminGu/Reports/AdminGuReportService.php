<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Models\DivisiPeminta;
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
        private readonly OutboundDailyMatrixReportService $outboundDailyMatrixReportService,
    ) {}

    public function pageData(UnitBisnis $unit, array $filters): array
    {
        $unitId = (int) $unit->getKey();
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $report = $this->report($unitId, $normalized, paginate: true);
        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama']);
        $divisions = $normalized['tab'] === 'pengeluaran_matrix'
            ? DivisiPeminta::query()
                ->where('unit_bisnis_id', $unitId)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama'])
            : collect();

        $startDate = $period->copy()->toDateString();
        $endDate = $period->copy()->endOfMonth()->toDateString();

        $usageBreakdown = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->whereBetween('h.tanggal_pengeluaran', [$startDate, $endDate])
            ->where('h.status', 'posted')
            ->groupBy('d.kategori_penggunaan')
            ->selectRaw("COALESCE(NULLIF(d.kategori_penggunaan, ''), 'belum_diklasifikasikan') as kategori")
            ->selectRaw('COALESCE(SUM(d.qty), 0) as total_qty')
            ->selectRaw('COALESCE(SUM(d.nilai_pengeluaran), 0) as total_nilai')
            ->get();

        $dailyHppTotal = DB::table('hpp_histories')
            ->where('unit_bisnis_id', $unitId)
            ->whereBetween('tanggal_efektif', [$startDate, $endDate])
            ->selectRaw('COUNT(DISTINCT barang_id) as sku_count, COALESCE(SUM(nilai_keluar), 0) as total_nilai_keluar')
            ->first();

        $isClosedPeriod = $this->isPeriodClosed($unitId, $startDate, $endDate);

        return [
            'activeUnit' => $unit,
            'categories' => $categories,
            'divisions' => $divisions,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'isClosedPeriod' => $isClosedPeriod,
            'reportStatus' => $isClosedPeriod
                ? 'Periode Ditutup (Snapshot Resmi)'
                : 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $report,
            'usageBreakdown' => $usageBreakdown,
            'dailyHppTotal' => $dailyHppTotal,
        ];
    }

    public function exportData(UnitBisnis $unit, array $filters): array
    {
        $unitId = (int) $unit->getKey();
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $isClosedPeriod = $this->isPeriodClosed(
            $unitId,
            $period->copy()->toDateString(),
            $period->copy()->endOfMonth()->toDateString(),
        );

        return [
            'activeUnit' => $unit,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'isClosedPeriod' => $isClosedPeriod,
            'reportStatus' => $isClosedPeriod
                ? 'Periode Ditutup (Snapshot Resmi)'
                : 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $this->report($unitId, $normalized, paginate: false),
        ];
    }

    private function isPeriodClosed(int $unitId, string $startDate, string $endDate): bool
    {
        return DB::table('periode_stoks')
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'ditutup')
            ->whereDate('tanggal_mulai', $startDate)
            ->whereDate('tanggal_selesai', $endDate)
            ->exists();
    }

    private function report(int $unitId, array $filters, bool $paginate): array
    {
        return match ($filters['tab']) {
            'matriks' => $this->divisionMatrixReportService->report($unitId, $filters['period'], $filters, $paginate),
            'pengeluaran_matrix' => $this->outboundDailyMatrixReportService->report($unitId, $filters['period'], $filters, $paginate),
            'pemasukan' => $this->inboundSourceReportService->report($unitId, $filters['period'], $filters, $paginate),
            'selisih' => $this->opnameDiscrepancyReportService->report($unitId, $filters['period'], $filters, $paginate),
            default => $this->stockMutationReportService->report($unitId, $filters['period'], $filters, $paginate),
        };
    }

    private function normalizeFilters(array $filters): array
    {
        return [
            'period' => (string) ($filters['period'] ?? now()->format('Y-m')),
            'tab' => (string) ($filters['tab'] ?? 'mutasi'),
            'view' => (string) ($filters['view'] ?? 'dokumen'),
            'category_id' => isset($filters['category_id']) && $filters['category_id'] !== ''
                ? (int) $filters['category_id']
                : null,
            'division_id' => isset($filters['division_id']) && $filters['division_id'] !== ''
                ? (int) $filters['division_id']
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
