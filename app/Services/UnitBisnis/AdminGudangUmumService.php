<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\StokOpname;
use App\Models\UnitBisnis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AdminGudangUmumService
{
    public function __construct(
        private readonly ?OperasionalGudangUmumService $operasionalService = null,
    ) {}

    public function getDashboardData(
        UnitBisnis $unit,
        string $chartStartDate,
        string $chartEndDate,
        string $chartPeriod,
    ): array {
        $cacheKey = "dashboard_admin_gu_v4_{$unit->id}_{$chartStartDate}_{$chartEndDate}_{$chartPeriod}";

        return Cache::remember($cacheKey, 30, function () use ($unit, $chartStartDate, $chartEndDate, $chartPeriod): array {
            $stockData = $this->getStockData($unit);
            $pendingReceiptCount = $this->getPendingStoreReceiptCount($unit);
            $draftReceiptCount = Penerimaan::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('status', 'draft')
                ->count();
            $pendingIssueCount = $this->getPendingIssueCount($unit);
            $pendingReturnCount = $this->getPendingReturnCount($unit);
            $pendingOpnameCount = $this->getPendingOpnameCount($unit);
            $openPhysicalReportCount = ($this->operasionalService ?? app(OperasionalGudangUmumService::class))->countOpenReports($unit);
            $todaySummary = $this->getTodaySummary($unit);

            return [
                'stats' => [
                    ...$stockData['stats'],
                    'pending_receipt_count' => $pendingReceiptCount,
                    'draft_receipt_count' => $draftReceiptCount,
                    'pending_issue_count' => $pendingIssueCount,
                    'pending_return_count' => $pendingReturnCount,
                    'pending_opname_count' => $pendingOpnameCount,
                    'open_physical_report_count' => $openPhysicalReportCount,
                    'pending_follow_up_count' => $pendingReceiptCount + $draftReceiptCount + $pendingIssueCount + $pendingReturnCount + $pendingOpnameCount,
                ],
                'todaySummary' => $todaySummary,
                'pendingStoreReceiptQueue' => $this->getPendingStoreReceiptQueue($unit),
                'draftReceiptQueue' => $this->getDraftReceiptQueue($unit),
                'pendingIssueQueue' => $this->getPendingIssueQueue($unit),
                'pendingReturnQueue' => $this->getPendingReturnQueue($unit),
                'pendingOpnameQueue' => $this->getPendingOpnameQueue($unit),
                'lowStockItems' => $stockData['lowStockItems'],
                'operationalStatus' => [
                    'kwh' => $this->getKwhStatus($unit),
                    'opname' => $this->getOpnameStatus($unit),
                ],
                'chartData' => $this->getDashboardChartData(
                    $unit,
                    $chartStartDate,
                    $chartEndDate,
                    $chartPeriod,
                ),
            ];
        });
    }

    public function getMovementChartData(
        UnitBisnis $unit,
        string $startDate,
        string $endDate,
        string $period,
    ): array {
        $cacheKey = "dashboard_admin_gu_chart_v2_{$unit->id}_{$startDate}_{$endDate}_{$period}";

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
            ->limit(3)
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
            ->limit(3)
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
                    default => 'Siap dicatat',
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
            ->limit(3)
            ->get([
                'id',
                'nomor_pengeluaran',
                'dicatat_oleh',
                'tanggal_pengeluaran',
                'status',
            ])
            ->map(static fn (Pengeluaran $issue): array => [
                'document' => (string) $issue->nomor_pengeluaran,
                'recorder' => (string) ($issue->pencatat?->name ?? 'Belum diketahui'),
                'items_count' => (int) $issue->details_count,
                'date' => $issue->tanggal_pengeluaran?->format('d/m/Y') ?? '-',
                'task' => $issue->status === 'menunggu_rekonsiliasi'
                    ? 'Periksa rekonsiliasi'
                    : 'Lanjutkan draft',
            ])
            ->all();
    }

    private function getPendingReturnCount(UnitBisnis $unit): int
    {
        return Pengembalian::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('status', ['draft', 'diperiksa'])
            ->count();
    }

    private function getPendingOpnameCount(UnitBisnis $unit): int
    {
        return StokOpname::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'diajukan')
            ->count();
    }

    private function getPendingOpnameQueue(UnitBisnis $unit): array
    {
        return StokOpname::query()
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'diajukan')
            ->orderByDesc('diajukan_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get(['id', 'nomor_opname', 'periode', 'diajukan_at'])
            ->map(static fn (StokOpname $opname): array => [
                'document' => (string) $opname->nomor_opname,
                'period' => $opname->periode?->locale('id')->translatedFormat('F Y') ?? '-',
                'items_count' => (int) $opname->details_count,
                'date' => $opname->diajukan_at?->format('d/m/Y') ?? '-',
            ])
            ->all();
    }

    private function getPendingReturnQueue(UnitBisnis $unit): array
    {
        return Pengembalian::query()
            ->with('pengeluaranAsal:id,nomor_pengeluaran')
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('status', ['draft', 'diperiksa'])
            ->orderByDesc('tanggal_pengembalian')
            ->orderByDesc('id')
            ->limit(3)
            ->get([
                'id',
                'nomor_pengembalian',
                'pengeluaran_asal_id',
                'tanggal_pengembalian',
                'status',
            ])
            ->map(static fn (Pengembalian $return): array => [
                'document' => (string) $return->nomor_pengembalian,
                'source' => (string) ($return->pengeluaranAsal?->nomor_pengeluaran ?? 'Pengeluaran asal'),
                'items_count' => (int) $return->details_count,
                'date' => $return->tanggal_pengembalian?->format('d/m/Y') ?? '-',
                'task' => $return->status === 'draft'
                    ? 'Periksa pengembalian'
                    : 'Menunggu otorisasi',
            ])
            ->all();
    }

    private function getTodaySummary(UnitBisnis $unit): array
    {
        $today = today()->toDateString();

        $receipt = DB::table('penerimaans as h')
            ->join('detail_penerimaans as d', 'd.penerimaan_id', '=', 'h.id')
            ->where('h.unit_bisnis_id', $unit->id)
            ->where('h.status', 'posted')
            ->whereDate('h.tanggal_penerimaan', $today)
            ->selectRaw('COUNT(DISTINCT h.id) AS doc_count')
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_qty')
            ->selectRaw('COALESCE(SUM(COALESCE(NULLIF(d.total_netto, 0), COALESCE(d.qty_real, 0) * COALESCE(d.cost, 0))), 0) AS total_value')
            ->first();

        $issue = DB::table('pengeluarans as h')
            ->join('detail_pengeluarans as d', 'd.pengeluaran_id', '=', 'h.id')
            ->where('h.unit_bisnis_id', $unit->id)
            ->where('h.status', 'posted')
            ->whereDate('h.tanggal_pengeluaran', $today)
            ->selectRaw('COUNT(DISTINCT h.id) AS doc_count')
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty, 0)), 0) AS total_qty')
            ->selectRaw('COALESCE(SUM(COALESCE(d.nilai_pengeluaran, 0)), 0) AS total_value')
            ->first();

        return [
            'date' => $today,
            'receipt_docs' => (int) ($receipt->doc_count ?? 0),
            'receipt_qty' => round((float) ($receipt->total_qty ?? 0), 4),
            'receipt_value' => round((float) ($receipt->total_value ?? 0), 2),
            'issue_docs' => (int) ($issue->doc_count ?? 0),
            'issue_qty' => round((float) ($issue->total_qty ?? 0), 4),
            'issue_value' => round((float) ($issue->total_value ?? 0), 2),
        ];
    }

    private function getKwhStatus(UnitBisnis $unit): array
    {
        $status = DB::table('kwh_records')
            ->where('unit_bisnis_id', $unit->id)
            ->where('tanggal_catat', today()->toDateString())
            ->value('status');

        return match ($status) {
            'posted' => [
                'state' => 'complete',
                'label' => 'Sudah dicatat',
            ],
            'draft' => [
                'state' => 'draft',
                'label' => 'Perlu diselesaikan',
            ],
            default => [
                'state' => 'missing',
                'label' => 'Belum dicatat',
            ],
        };
    }

    private function getOpnameStatus(UnitBisnis $unit): array
    {
        $period = today()->startOfMonth()->toDateString();
        $opname = StokOpname::query()
            ->withCount([
                'details as counted_details_count' => static fn (Builder $query): Builder => $query
                    ->whereNotNull('qty_fisik'),
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->where('periode', $period)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first(['id', 'status']);

        if ($opname === null) {
            return [
                'state' => 'missing',
                'label' => 'Belum dimulai',
            ];
        }

        return match ($opname->status) {
            'draft' => [
                'state' => 'draft',
                'label' => (int) $opname->counted_details_count > 0 ? 'Sedang berjalan' : 'Belum dimulai',
            ],
            'diajukan' => [
                'state' => 'pending',
                'label' => 'Menunggu keputusan',
            ],
            'ditolak' => [
                'state' => 'rejected',
                'label' => 'Perlu perbaikan',
            ],
            'disetujui', 'selesai', 'diterapkan' => [
                'state' => 'complete',
                'label' => 'Selesai',
            ],
            default => [
                'state' => 'draft',
                'label' => 'Perlu diperiksa',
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

        $receiptRows = DB::table('penerimaans')
            ->join('detail_penerimaans as details', 'details.penerimaan_id', '=', 'penerimaans.id')
            ->where('penerimaans.unit_bisnis_id', $unit->id)
            ->where('penerimaans.status', 'posted')
            ->where('penerimaans.tanggal_penerimaan', '>=', $periodStart->toDateString())
            ->where('penerimaans.tanggal_penerimaan', '<', $periodEndExclusive)
            ->select('penerimaans.tanggal_penerimaan as movement_date')
            ->selectRaw('SUM(COALESCE(details.qty_real, 0)) AS total_qty')
            ->selectRaw('SUM(COALESCE(NULLIF(details.total_netto, 0), COALESCE(details.qty_real, 0) * COALESCE(details.cost, 0))) AS total_value')
            ->groupBy('penerimaans.tanggal_penerimaan')
            ->get();

        $receiptQuantitiesByDate = $receiptRows
            ->mapWithKeys(static fn (object $row): array => [
                Carbon::parse((string) $row->movement_date)->toDateString() => round((float) $row->total_qty, 4),
            ]);
        $receiptValuesByDate = $receiptRows
            ->mapWithKeys(static fn (object $row): array => [
                Carbon::parse((string) $row->movement_date)->toDateString() => round((float) $row->total_value, 2),
            ]);

        $outgoingRows = DB::table('pengeluarans')
            ->join('detail_pengeluarans as details', 'details.pengeluaran_id', '=', 'pengeluarans.id')
            ->where('pengeluarans.unit_bisnis_id', $unit->id)
            ->where('pengeluarans.status', 'posted')
            ->where('pengeluarans.tanggal_pengeluaran', '>=', $periodStart->toDateString())
            ->where('pengeluarans.tanggal_pengeluaran', '<', $periodEndExclusive)
            ->select('pengeluarans.tanggal_pengeluaran as movement_date')
            ->selectRaw('SUM(COALESCE(details.qty, 0)) AS total_qty')
            ->selectRaw('SUM(COALESCE(details.nilai_pengeluaran, 0)) AS total_value')
            ->groupBy('pengeluarans.tanggal_pengeluaran')
            ->get();

        $outgoingQuantitiesByDate = $outgoingRows
            ->mapWithKeys(static fn (object $row): array => [
                Carbon::parse((string) $row->movement_date)->toDateString() => round((float) $row->total_qty, 4),
            ]);
        $outgoingValuesByDate = $outgoingRows
            ->mapWithKeys(static fn (object $row): array => [
                Carbon::parse((string) $row->movement_date)->toDateString() => round((float) $row->total_value, 2),
            ]);

        $incomingQuantities = $dateRange
            ->map(static fn (Carbon $date): float => (float) $receiptQuantitiesByDate->get($date->toDateString(), 0))
            ->all();
        $outgoingQuantities = $dateRange
            ->map(static fn (Carbon $date): float => (float) $outgoingQuantitiesByDate->get($date->toDateString(), 0))
            ->all();
        $incomingValues = $dateRange
            ->map(static fn (Carbon $date): float => (float) $receiptValuesByDate->get($date->toDateString(), 0))
            ->all();
        $outgoingValues = $dateRange
            ->map(static fn (Carbon $date): float => (float) $outgoingValuesByDate->get($date->toDateString(), 0))
            ->all();
        $incomingTotal = round(array_sum($incomingQuantities), 4);
        $outgoingTotal = round(array_sum($outgoingQuantities), 4);
        $incomingValueTotal = round(array_sum($incomingValues), 2);
        $outgoingValueTotal = round(array_sum($outgoingValues), 2);

        return [
            'labels' => $dateRange
                ->map(static fn (Carbon $date): string => $period === 'week'
                    ? ucfirst($date->locale('id')->translatedFormat('l'))
                    : $date->format('d/m'))
                ->all(),
            'incoming' => $incomingQuantities,
            'outgoing' => $outgoingQuantities,
            'incoming_value' => $incomingValues,
            'outgoing_value' => $outgoingValues,
            'incoming_total' => $incomingTotal,
            'outgoing_total' => $outgoingTotal,
            'incoming_value_total' => $incomingValueTotal,
            'outgoing_value_total' => $outgoingValueTotal,
            'has_data' => $incomingTotal + $outgoingTotal > 0,
            'has_value_data' => $incomingValueTotal + $outgoingValueTotal > 0,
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
}
