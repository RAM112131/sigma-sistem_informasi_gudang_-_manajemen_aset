<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\KwhRecord;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\UnitBisnis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AdminGudangUmumService
{
    public function __construct(
        private readonly OperasionalGudangUmumService $operasionalService,
    ) {}

    public function getDashboardData(
        UnitBisnis $unit,
        string $chartStartDate,
        string $chartEndDate,
        string $chartPeriod,
    ): array {
        $cacheKey = "dashboard_admin_gu_{$unit->id}_{$chartStartDate}_{$chartEndDate}_{$chartPeriod}";

        return Cache::remember($cacheKey, 30, function () use ($unit, $chartStartDate, $chartEndDate, $chartPeriod): array {
            $stockData = $this->getStockData($unit);

            return [
                'stats' => [
                    ...$stockData['stats'],
                    'pending_receipt_count' => $this->getPendingStoreReceiptCount($unit),
                    'draft_receipt_count' => Penerimaan::query()
                        ->where('unit_bisnis_id', $unit->id)
                        ->where('status', 'draft')
                        ->count(),
                    'pending_issue_count' => $this->getPendingIssueCount($unit),
                    'open_physical_report_count' => $this->operasionalService->countOpenReports($unit),
                ],
                'pendingStoreReceiptQueue' => $this->getPendingStoreReceiptQueue($unit),
                'draftReceiptQueue' => $this->getDraftReceiptQueue($unit),
                'pendingIssueQueue' => $this->getPendingIssueQueue($unit),
                'recentReceiptQueue' => $this->getRecentReceiptQueue($unit),
                'recentIssueQueue' => $this->getRecentIssueQueue($unit),
                'recentPhysicalReportQueue' => $this->operasionalService->getRecentReports($unit),
                'lowStockItems' => $stockData['lowStockItems'],
                'kwhStatus' => $this->getKwhStatus($unit),
                'chartData' => $this->getDashboardChartData(
                    $unit,
                    $chartStartDate,
                    $chartEndDate,
                    $chartPeriod,
                ),
                'todayActivity' => $this->getTodayActivity($unit),
            ];
        });
    }

    public function getMovementChartData(
        UnitBisnis $unit,
        string $startDate,
        string $endDate,
        string $period,
    ): array {
        $cacheKey = "dashboard_admin_gu_chart_{$unit->id}_{$startDate}_{$endDate}_{$period}";

        return Cache::remember(
            $cacheKey,
            30,
            fn (): array => $this->buildMovementChartData($unit, $startDate, $endDate, $period),
        );
    }

    private function getStockData(UnitBisnis $unit): array
    {
        $stockQuery = DB::table('stoks as stocks')
            ->join('barangs as items', 'items.id', '=', 'stocks.barang_id')
            ->where('stocks.unit_bisnis_id', $unit->id)
            ->where('stocks.is_aktif', true)
            ->where('items.is_aktif', true)
            ->whereNull('items.deleted_at');

        $summary = (clone $stockQuery)
            ->selectRaw('COUNT(*) AS active_sku_count')
            ->selectRaw(
                'SUM(CASE WHEN COALESCE(stocks.minimum_stok, 0) > 0 THEN 1 ELSE 0 END) AS minimum_configured_sku_count',
            )
            ->selectRaw(
                'SUM(CASE WHEN COALESCE(stocks.qty, 0) <= 0 THEN 1 ELSE 0 END) AS out_of_stock_count',
            )
            ->selectRaw(
                'SUM(CASE WHEN COALESCE(stocks.qty, 0) > 0 AND COALESCE(stocks.minimum_stok, 0) > 0 AND COALESCE(stocks.qty, 0) <= COALESCE(stocks.minimum_stok, 0) THEN 1 ELSE 0 END) AS low_stock_count',
            )
            ->selectRaw(
                'SUM(CASE WHEN COALESCE(stocks.qty, 0) > 0 AND COALESCE(stocks.hpp_terakhir, 0) <= 0 THEN 1 ELSE 0 END) AS unpriced_sku_count',
            )
            ->selectRaw('COALESCE(SUM(COALESCE(stocks.nilai_persediaan, 0)), 0) AS inventory_value')
            ->first();

        $activeSkuCount = (int) ($summary->active_sku_count ?? 0);
        $lowStockCount = (int) ($summary->low_stock_count ?? 0);
        $outOfStockCount = (int) ($summary->out_of_stock_count ?? 0);
        $unpricedSkuCount = (int) ($summary->unpriced_sku_count ?? 0);
        $minimumConfiguredSkuCount = (int) ($summary->minimum_configured_sku_count ?? 0);

        $lowStockItems = (clone $stockQuery)
            ->leftJoin('satuans as units', 'units.id_satuan', '=', 'items.satuan_id')
            ->whereRaw(
                '(COALESCE(stocks.qty, 0) <= 0 OR (COALESCE(stocks.minimum_stok, 0) > 0 AND COALESCE(stocks.qty, 0) <= COALESCE(stocks.minimum_stok, 0)))',
            )
            ->select([
                'items.kode',
                'items.nama',
                'units.nama as satuan',
                'stocks.qty as stok_aktual',
            ])
            ->selectRaw('COALESCE(stocks.minimum_stok, 0) AS minimum_stok')
            ->orderByRaw('CASE WHEN COALESCE(stocks.qty, 0) <= 0 THEN 0 ELSE 1 END')
            ->orderBy('stocks.qty')
            ->orderBy('items.nama')
            ->limit(50)
            ->get()
            ->map(static fn (object $item): array => [
                'kode' => (string) $item->kode,
                'nama' => (string) $item->nama,
                'stok_aktual' => (float) $item->stok_aktual,
                'minimum_stok' => (float) $item->minimum_stok,
                'satuan' => $item->satuan !== null ? (string) $item->satuan : null,
            ])
            ->all();

        return [
            'stats' => [
                'active_sku_count' => $activeSkuCount,
                'minimum_configured_sku_count' => $minimumConfiguredSkuCount,
                'low_stock_count' => $lowStockCount,
                'out_of_stock_count' => $outOfStockCount,
                'stock_attention_count' => $lowStockCount + $outOfStockCount,
                'unpriced_sku_count' => $unpricedSkuCount,
                'estimated_inventory_value' => $activeSkuCount > 0 && $unpricedSkuCount === 0
                    ? round((float) ($summary->inventory_value ?? 0), 2)
                    : null,
            ],
            'lowStockItems' => $lowStockItems,
        ];
    }

    private function getPendingStoreReceiptCount(UnitBisnis $unit): int
    {
        return $this->pendingStoreReceiptQuery($unit)->count();
    }

    private function getPendingStoreReceiptQueue(UnitBisnis $unit): array
    {
        return $this->pendingStoreReceiptQuery($unit)
            ->with('unitBisnis:id,nama')
            ->withCount('details')
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->limit(6)
            ->get([
                'id',
                'nomor_pengeluaran',
                'unit_bisnis_id',
                'tanggal_pengeluaran',
            ])
            ->map(static fn (Pengeluaran $issue): array => [
                'document' => (string) $issue->nomor_pengeluaran,
                'source' => (string) ($issue->unitBisnis?->nama ?? 'Gudang Store'),
                'items_count' => (int) $issue->details_count,
                'date' => $issue->tanggal_pengeluaran?->format('d/m/Y') ?? '-',
            ])
            ->all();
    }

    private function pendingStoreReceiptQuery(UnitBisnis $unit): Builder
    {
        return Pengeluaran::query()
            ->where('unit_tujuan_id', $unit->id)
            ->where('jenis_penerima', 'unit_bisnis')
            ->where('status', 'posted')
            ->whereHas('unitBisnis', static fn (Builder $query): Builder => $query
                ->whereRaw("LOWER(nama) LIKE '%store%'"))
            ->whereHas('details', static function (Builder $detailQuery) use ($unit): void {
                $detailQuery->whereRaw(
                    'detail_pengeluarans.qty > COALESCE((SELECT SUM(dp.qty_real) FROM detail_penerimaans dp INNER JOIN penerimaans p ON p.id = dp.penerimaan_id WHERE dp.detail_pengeluaran_id = detail_pengeluarans.id AND p.unit_bisnis_id = ? AND p.status IN (?, ?)), 0)',
                    [$unit->id, 'draft', 'posted'],
                );
            });
    }

    private function getDraftReceiptQueue(UnitBisnis $unit): array
    {
        return Penerimaan::query()
            ->with('supplier:id_supplier,nama')
            ->withCount('details')
            ->withCount([
                'details as items_missing_cost_count' => static fn (Builder $query): Builder => $query
                    ->where(static fn (Builder $costQuery): Builder => $costQuery
                        ->whereNull('cost')
                        ->orWhere('cost', '<=', 0)),
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'draft')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get([
                'id',
                'nomor_penerimaan',
                'supplier_id',
                'sumber_penerimaan',
                'tanggal_penerimaan',
            ])
            ->map(static function (Penerimaan $receipt): array {
                $source = trim((string) $receipt->supplier?->nama);
                if ($source === '') {
                    $source = match ((string) $receipt->sumber_penerimaan) {
                        'store' => 'Gudang Store',
                        'supplier' => 'Pembelian langsung',
                        default => 'Sumber belum diisi',
                    };
                }

                $task = match (true) {
                    (int) $receipt->details_count === 0 => 'Tambahkan barang',
                    (int) $receipt->items_missing_cost_count > 0 => 'Lengkapi harga beli',
                    default => 'Siap diposting',
                };

                return [
                    'document' => (string) $receipt->nomor_penerimaan,
                    'source' => $source,
                    'task' => $task,
                    'date' => $receipt->tanggal_penerimaan?->format('d/m/Y') ?? '-',
                ];
            })
            ->values()
            ->all();
    }

    private function getRecentReceiptQueue(UnitBisnis $unit): array
    {
        return Penerimaan::query()
            ->with('supplier:id_supplier,nama')
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'posted')
            ->orderByDesc('tanggal_penerimaan')
            ->orderByDesc('id')
            ->limit(4)
            ->get([
                'id',
                'nomor_penerimaan',
                'supplier_id',
                'sumber_penerimaan',
                'tanggal_penerimaan',
            ])
            ->map(static function (Penerimaan $receipt): array {
                $source = trim((string) $receipt->supplier?->nama);
                if ($source === '') {
                    $source = match ((string) $receipt->sumber_penerimaan) {
                        'store' => 'Gudang Store',
                        'supplier' => 'Pembelian langsung',
                        default => 'Sumber belum diisi',
                    };
                }

                return [
                    'document' => (string) $receipt->nomor_penerimaan,
                    'source' => $source,
                    'items_count' => (int) $receipt->details_count,
                    'date' => $receipt->tanggal_penerimaan?->format('d/m/Y') ?? '-',
                ];
            })
            ->all();
    }

    private function getRecentIssueQueue(UnitBisnis $unit): array
    {
        return Pengeluaran::query()
            ->with('pencatat:id,name')
            ->withCount('details')
            ->forUnitBisnis($unit->id)
            ->where('status', 'posted')
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->limit(4)
            ->get([
                'id',
                'nomor_pengeluaran',
                'dicatat_oleh',
                'tanggal_pengeluaran',
            ])
            ->map(static fn (Pengeluaran $issue): array => [
                'document' => (string) $issue->nomor_pengeluaran,
                'source' => (string) ($issue->pencatat?->name ?? 'Admin GU'),
                'items_count' => (int) $issue->details_count,
                'date' => $issue->tanggal_pengeluaran?->format('d/m/Y') ?? '-',
            ])
            ->all();
    }

    private function getPendingIssueCount(UnitBisnis $unit): int
    {
        return Pengeluaran::query()
            ->forUnitBisnis($unit->id)
            ->whereIn('status', ['menunggu_rekonsiliasi', 'draft'])
            ->count();
    }

    private function getPendingIssueQueue(UnitBisnis $unit): array
    {
        return Pengeluaran::query()
            ->with('pencatat:id,name')
            ->withCount('details')
            ->forUnitBisnis($unit->id)
            ->whereIn('status', ['menunggu_rekonsiliasi', 'draft'])
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->limit(6)
            ->get([
                'id',
                'nomor_pengeluaran',
                'dicatat_oleh',
                'tanggal_pengeluaran',
                'status',
            ])
            ->map(static fn (Pengeluaran $issue): array => [
                'document' => (string) $issue->nomor_pengeluaran,
                'source' => (string) ($issue->pencatat?->name ?? 'Admin GU'),
                'items_count' => (int) $issue->details_count,
                'date' => $issue->tanggal_pengeluaran?->format('d/m/Y') ?? '-',
                'task' => $issue->status === 'menunggu_rekonsiliasi'
                    ? 'Periksa dan rekonsiliasi'
                    : 'Lanjutkan draft',
            ])
            ->all();
    }

    private function getKwhStatus(UnitBisnis $unit): array
    {
        $status = KwhRecord::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereDate('tanggal_catat', today())
            ->value('status');

        return match ($status) {
            'posted' => [
                'state' => 'complete',
                'label' => 'Sudah dicatat',
                'description' => 'Pembacaan meter hari ini sudah tersimpan.',
            ],
            'draft' => [
                'state' => 'draft',
                'label' => 'Perlu diselesaikan',
                'description' => 'Ada draf pembacaan meter yang belum diposting.',
            ],
            default => [
                'state' => 'missing',
                'label' => 'Belum dicatat',
                'description' => 'Pembacaan meter untuk hari ini belum ada.',
            ],
        };
    }

    private function getDashboardChartData(
        UnitBisnis $unit,
        string $startDate,
        string $endDate,
        string $period,
    ): array {
        return [
            'movements' => $this->getMovementChartData($unit, $startDate, $endDate, $period),
            'divisions' => $this->getDivisionChartData($unit),
        ];
    }

    private function buildMovementChartData(
        UnitBisnis $unit,
        string $startDate,
        string $endDate,
        string $period,
    ): array {
        $periodStart = Carbon::parse($startDate)->startOfDay();
        $periodEnd = Carbon::parse($endDate)->startOfDay();
        $periodEndExclusive = $periodEnd->copy()->addDay()->toDateString();
        $dateRange = collect();

        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $dateRange->push($date->copy());
        }

        $receiptCountsByDate = DB::table('penerimaans')
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'posted')
            ->where('tanggal_penerimaan', '>=', $periodStart->toDateString())
            ->where('tanggal_penerimaan', '<', $periodEndExclusive)
            ->select('tanggal_penerimaan as movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('tanggal_penerimaan')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [
                Carbon::parse((string) $row->movement_date)->toDateString() => (int) $row->total,
            ]);

        $outgoingCountsByDate = DB::table('pengeluarans')
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'posted')
            ->where('tanggal_pengeluaran', '>=', $periodStart->toDateString())
            ->where('tanggal_pengeluaran', '<', $periodEndExclusive)
            ->select('tanggal_pengeluaran as movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('tanggal_pengeluaran')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [
                Carbon::parse((string) $row->movement_date)->toDateString() => (int) $row->total,
            ]);

        $incomingTransactionCounts = $dateRange
            ->map(static fn (Carbon $date): int => (int) $receiptCountsByDate->get($date->toDateString(), 0))
            ->all();
        $outgoingTransactionCounts = $dateRange
            ->map(static fn (Carbon $date): int => (int) $outgoingCountsByDate->get($date->toDateString(), 0))
            ->all();
        $incomingTotal = array_sum($incomingTransactionCounts);
        $outgoingTotal = array_sum($outgoingTransactionCounts);

        return [
            'labels' => $dateRange
                ->map(static fn (Carbon $date): string => $period === 'week'
                    ? ucfirst($date->locale('id')->translatedFormat('l'))
                    : $date->format('d/m'))
                ->all(),
            'incoming' => $incomingTransactionCounts,
            'outgoing' => $outgoingTransactionCounts,
            'incoming_total' => $incomingTotal,
            'outgoing_total' => $outgoingTotal,
            'has_data' => $incomingTotal + $outgoingTotal > 0,
        ];
    }

    private function getDivisionChartData(UnitBisnis $unit): array
    {
        $divisionCounts = DB::table('detail_pengeluarans AS details')
            ->join('pengeluarans AS issues', 'issues.id', '=', 'details.pengeluaran_id')
            ->leftJoin('divisi_pemintas AS divisions', 'divisions.id_divisi_peminta', '=', 'details.divisi_peminta_id')
            ->where('issues.unit_bisnis_id', $unit->id)
            ->where('issues.status', 'posted')
            ->groupByRaw("COALESCE(NULLIF(TRIM(divisions.nama), ''), 'Area belum dipilih')")
            ->selectRaw("COALESCE(NULLIF(TRIM(divisions.nama), ''), 'Area belum dipilih') AS division")
            ->selectRaw('COUNT(DISTINCT issues.id) AS total')
            ->orderByDesc('total')
            ->orderBy('division')
            ->limit(5)
            ->get();

        return [
            'labels' => $divisionCounts->pluck('division')->all(),
            'values' => $divisionCounts->pluck('total')
                ->map(static fn (mixed $total): int => (int) $total)
                ->all(),
            'has_data' => $divisionCounts->isNotEmpty(),
        ];
    }

    private function getTodayActivity(UnitBisnis $unit): array
    {
        $items = collect();

        Penerimaan::query()
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'posted')
            ->whereDate('posted_at', today())
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get(['id', 'nomor_penerimaan', 'posted_at'])
            ->each(static function (Penerimaan $receipt) use ($items): void {
                $items->push([
                    'occurred_at' => $receipt->posted_at?->format('H:i') ?? 'Waktu tidak tersedia',
                    'reference' => (string) $receipt->nomor_penerimaan,
                    'type' => 'Barang masuk',
                    'summary' => (int) $receipt->details_count.' jenis barang',
                    'sort_timestamp' => $receipt->posted_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $receipt->getKey(),
                ]);
            });

        Pengeluaran::query()
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'posted')
            ->whereDate('posted_at', today())
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get(['id', 'nomor_pengeluaran', 'posted_at'])
            ->each(static function (Pengeluaran $issue) use ($items): void {
                $items->push([
                    'occurred_at' => $issue->posted_at?->format('H:i') ?? 'Waktu tidak tersedia',
                    'reference' => (string) $issue->nomor_pengeluaran,
                    'type' => 'Barang keluar',
                    'summary' => (int) $issue->details_count.' jenis barang',
                    'sort_timestamp' => $issue->posted_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $issue->getKey(),
                ]);
            });

        return $items
            ->sort(static fn (array $first, array $second): int => ($second['sort_timestamp'] <=> $first['sort_timestamp'])
                ?: ($second['sort_id'] <=> $first['sort_id']))
            ->take(10)
            ->map(static function (array $item): array {
                unset($item['sort_timestamp'], $item['sort_id']);

                return $item;
            })
            ->values()
            ->all();
    }
}
