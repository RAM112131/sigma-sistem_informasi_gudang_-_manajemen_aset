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
        private readonly InboundDetailReportService $inboundDetailReportService,
        private readonly OutboundDetailReportService $outboundDetailReportService,
    ) {}

    public function pageData(UnitBisnis $unit, array $filters): array
    {
        $unitId = (int) $unit->getKey();
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $bulanIni = now()->startOfMonth();
        if ($period->greaterThan($bulanIni)) {
            $daysInMonth = 0;
        } else {
            $daysInMonth = $period->isSameMonth($bulanIni) ? now()->day : (int) $period->daysInMonth;
        }

        // 'matriks' (Per Divisi) is strictly daily up to the real-world calendar date; other web tabs are monthly totals.
        if ($normalized['tab'] !== 'matriks') {
            $normalized['day'] = null;
        } elseif ($daysInMonth === 0) {
            $normalized['day'] = null;
        } else {
            $selectedDay = $normalized['day'] !== null ? (int) $normalized['day'] : $daysInMonth;
            $normalized['day'] = min(max(1, $selectedDay), $daysInMonth);
        }

        $report = $this->report($unitId, $normalized, paginate: true);
        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama']);
        $divisions = in_array($normalized['tab'], ['pengeluaran', 'pengeluaran_matrix'], true)
            ? DivisiPeminta::query()
                ->where('unit_bisnis_id', $unitId)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama'])
            : collect();

        $startDate = $period->copy()->toDateString();
        $endDate = $period->copy()->endOfMonth()->toDateString();

        $isClosedPeriod = $this->isPeriodClosed($unitId, $startDate, $endDate);
        $periodHasTransactions = $this->hasTransactionsInRange($unitId, $startDate.' 00:00:00', $endDate.' 23:59:59');
        $latestActivePeriod = $periodHasTransactions ? $normalized['period'] : $this->findLatestActivePeriod($unitId);
        $latestActivePeriodLabel = $latestActivePeriod !== null
            ? Carbon::createFromFormat('Y-m-d', $latestActivePeriod.'-01')->locale('id')->translatedFormat('F Y')
            : null;

        return [
            'activeUnit' => $unit,
            'categories' => $categories,
            'divisions' => $divisions,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'periodBadgeLabel' => $normalized['day'] !== null
                ? sprintf('%02d %s', $normalized['day'], $period->locale('id')->translatedFormat('F Y'))
                : $period->locale('id')->translatedFormat('F Y'),
            'daysInMonth' => $daysInMonth,
            'selectedDay' => $normalized['day'],
            'isClosedPeriod' => $isClosedPeriod,
            'periodHasTransactions' => $periodHasTransactions,
            'latestActivePeriod' => $latestActivePeriod,
            'latestActivePeriodLabel' => $latestActivePeriodLabel,
            'reportStatus' => $isClosedPeriod
                ? 'Periode Ditutup'
                : 'Laporan Berjalan',
            'report' => $report,
        ];
    }

    public function exportData(UnitBisnis $unit, array $filters): array
    {
        $unitId = (int) $unit->getKey();
        $normalized = $this->normalizeFilters($filters);
        $period = Carbon::createFromFormat('Y-m-d', $normalized['period'].'-01')->startOfDay();
        $daysInMonth = (int) $period->daysInMonth;
        if ($normalized['day'] !== null) {
            $normalized['day'] = min(max(1, $normalized['day']), $daysInMonth);
        }
        $isClosedPeriod = $this->isPeriodClosed(
            $unitId,
            $period->copy()->toDateString(),
            $period->copy()->endOfMonth()->toDateString(),
        );

        return [
            'activeUnit' => $unit,
            'filters' => $normalized,
            'periodLabel' => $period->locale('id')->translatedFormat('F Y'),
            'periodBadgeLabel' => $normalized['day'] !== null
                ? sprintf('%02d %s', $normalized['day'], $period->locale('id')->translatedFormat('F Y'))
                : $period->locale('id')->translatedFormat('F Y'),
            'daysInMonth' => $daysInMonth,
            'selectedDay' => $normalized['day'],
            'isClosedPeriod' => $isClosedPeriod,
            'reportStatus' => $isClosedPeriod
                ? 'Periode Ditutup (Snapshot Resmi)'
                : 'Laporan Berjalan (Belum Tutup Buku)',
            'report' => $this->report($unitId, $normalized, paginate: false),
        ];
    }

    private function hasTransactionsInRange(int $unitId, string $startDateTime, string $endDateTime): bool
    {
        return DB::table('penerimaans')
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->whereBetween('tanggal_penerimaan', [$startDateTime, $endDateTime])
            ->exists()
            || DB::table('pengeluarans')
                ->where('unit_bisnis_id', $unitId)
                ->where('status', 'posted')
                ->whereBetween('tanggal_pengeluaran', [$startDateTime, $endDateTime])
                ->exists()
            || DB::table('pengembalians')
                ->where('unit_bisnis_id', $unitId)
                ->where('status', 'posted')
                ->whereBetween('tanggal_pengembalian', [$startDateTime, $endDateTime])
                ->exists()
            || DB::table('stok_opnames')
                ->where('unit_bisnis_id', $unitId)
                ->whereIn('status', ['disetujui', 'selesai'])
                ->whereBetween('tanggal_opname', [$startDateTime, $endDateTime])
                ->exists()
            || DB::table('mutasi_stoks')
                ->where('unit_bisnis_id', $unitId)
                ->where('status', 'posted')
                ->whereBetween('tanggal', [$startDateTime, $endDateTime])
                ->exists();
    }

    private function findLatestActivePeriod(int $unitId): ?string
    {
        $candidates = array_filter([
            DB::table('penerimaans')->where('unit_bisnis_id', $unitId)->where('status', 'posted')->max('tanggal_penerimaan'),
            DB::table('pengeluarans')->where('unit_bisnis_id', $unitId)->where('status', 'posted')->max('tanggal_pengeluaran'),
            DB::table('pengembalians')->where('unit_bisnis_id', $unitId)->where('status', 'posted')->max('tanggal_pengembalian'),
            DB::table('stok_opnames')->where('unit_bisnis_id', $unitId)->whereIn('status', ['disetujui', 'selesai'])->max('tanggal_opname'),
            DB::table('mutasi_stoks')->where('unit_bisnis_id', $unitId)->where('status', 'posted')->max('tanggal'),
        ]);

        if ($candidates === []) {
            return null;
        }

        $latest = max(array_map(static fn (mixed $v): string => (string) $v, $candidates));

        return Carbon::parse($latest)->format('Y-m');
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
            'pembelian' => $this->inboundDetailReportService->report($unitId, $filters['period'], $filters, $paginate),
            'pengeluaran' => $this->outboundDetailReportService->report($unitId, $filters['period'], $filters, $paginate),
            'matriks' => $this->divisionMatrixReportService->report($unitId, $filters['period'], $filters, $paginate),
            'pengeluaran_matrix' => $this->divisionMatrixReportService->report($unitId, $filters['period'], [...$filters, 'day' => null], $paginate),
            'pemasukan' => $this->inboundSourceReportService->report($unitId, $filters['period'], $filters, $paginate),
            'selisih' => $this->opnameDiscrepancyReportService->report($unitId, $filters['period'], $filters, $paginate),
            default => $this->stockMutationReportService->report($unitId, $filters['period'], $filters, $paginate),
        };
    }

    private function normalizeFilters(array $filters): array
    {
        return [
            'period' => (string) ($filters['period'] ?? now()->format('Y-m')),
            'day' => isset($filters['day']) && $filters['day'] !== ''
                ? (int) $filters['day']
                : null,
            'tab' => (string) ($filters['tab'] ?? 'mutasi'),
            'view' => (string) ($filters['view'] ?? 'supplier'),
            'category_id' => isset($filters['category_id']) && $filters['category_id'] !== ''
                ? (int) $filters['category_id']
                : null,
            'division_id' => isset($filters['division_id']) && $filters['division_id'] !== ''
                ? (int) $filters['division_id']
                : null,
            'search' => trim((string) ($filters['search'] ?? '')),
            'source_type' => $filters['source_type'] ?? null,
            'movement' => isset($filters['movement']) && $filters['movement'] !== ''
                ? (string) $filters['movement']
                : null,
            'matrix_mode' => (string) ($filters['matrix_mode'] ?? 'qty'),
            'page' => max(1, (int) ($filters['page'] ?? 1)),
            'opname_page' => max(1, (int) ($filters['opname_page'] ?? 1)),
            'damaged_page' => max(1, (int) ($filters['damaged_page'] ?? 1)),
        ];
    }
}
