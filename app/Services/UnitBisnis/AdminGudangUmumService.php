<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\UnitBisnis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AdminGudangUmumService
{
    public function getDashboardData(
        UnitBisnis $unit,
        string $chartStartDate,
        string $chartEndDate,
        string $chartPeriod,
        bool $canViewWorksheet,
    ): array {
        $unitId = (int) $unit->getKey();
        $cacheKey = "dashboard_admin_gu_{$unitId}_{$chartStartDate}_{$chartEndDate}_{$chartPeriod}_worksheet_".(int) $canViewWorksheet;

        return Cache::remember($cacheKey, 30, function () use ($unit, $unitId, $chartStartDate, $chartEndDate, $chartPeriod, $canViewWorksheet): array {
            $stocks = Stok::query()
                ->with(['barang.satuan:id_satuan,nama'])
                ->forUnitBisnis($unitId)
                ->aktif()
                ->whereHas('barang', static fn (Builder $query): Builder => $query->where('is_aktif', true))
                ->get(['id', 'unit_bisnis_id', 'barang_id', 'qty', 'nilai_persediaan', 'hpp_terakhir', 'minimum_stok']);
            $lowStockItems = [];
            $minimumConfiguredSkuCount = 0;
            $unpricedSkuCount = 0;
            $estimatedInventoryValue = 0.0;

            foreach ($stocks as $stockRow) {
                $barang = $stockRow->barang;
                if (! $barang instanceof Barang) {
                    continue;
                }

                $stock = max(0.0, (float) $stockRow->qty);
                $minimumStock = (float) $stockRow->minimum_stok;

                if ($minimumStock > 0) {
                    $minimumConfiguredSkuCount++;
                }

                if ($stock > 0 && (float) $stockRow->hpp_terakhir <= 0) {
                    $unpricedSkuCount++;
                } else {
                    $estimatedInventoryValue += (float) $stockRow->nilai_persediaan;
                }

                if ($minimumStock > 0 && $stock <= $minimumStock) {
                    $lowStockItems[] = [
                        'kode' => (string) $barang->kode,
                        'nama' => (string) $barang->nama,
                        'stok_aktual' => $stock,
                        'minimum_stok' => $minimumStock,
                        'satuan' => $barang->satuan?->nama,
                    ];
                }
            }

            usort($lowStockItems, static fn (array $first, array $second): int => ($first['stok_aktual'] <=> $second['stok_aktual'])
                ?: ($second['minimum_stok'] <=> $first['minimum_stok'])
                ?: strcmp($first['nama'], $second['nama']));

            $pendingReceiptCount = Pengeluaran::query()
                ->where('jenis_penerima', 'unit_bisnis')
                ->where('unit_tujuan_id', $unitId)
                ->where('status', 'posted')
                ->whereHas('details', static function (Builder $detailQuery) use ($unitId): void {
                    $detailQuery->whereRaw(
                        'detail_pengeluarans.qty > COALESCE((SELECT SUM(dp.qty_real) FROM detail_penerimaans dp INNER JOIN penerimaans p ON p.id = dp.penerimaan_id WHERE dp.detail_pengeluaran_id = detail_pengeluarans.id AND p.unit_bisnis_id = ? AND p.status IN (?, ?)), 0)',
                        [$unitId, 'draft', 'posted'],
                    );
                })
                ->count();

            return [
                'unit' => $unit,
                'stats' => [
                    'pending_receipt_count' => $pendingReceiptCount,
                    'low_stock_count' => count($lowStockItems),
                    'active_sku_count' => $stocks->count(),
                    'minimum_configured_sku_count' => $minimumConfiguredSkuCount,
                    'incoming_today_count' => Penerimaan::query()
                        ->where('unit_bisnis_id', $unitId)
                        ->where('status', 'posted')
                        ->whereDate('tanggal_penerimaan', today())
                        ->count(),
                    'outgoing_today_count' => Pengeluaran::query()
                        ->where('unit_bisnis_id', $unitId)
                        ->where('status', 'posted')
                        ->whereDate('tanggal_pengeluaran', today())
                        ->count(),
                    'draft_receipt_count' => $canViewWorksheet
                        ? Penerimaan::query()
                            ->where('unit_bisnis_id', $unitId)
                            ->where('status', 'draft')
                            ->whereHas('details')
                            ->count()
                        : 0,
                    'estimated_inventory_value' => $stocks->isNotEmpty() && $unpricedSkuCount === 0
                        ? round($estimatedInventoryValue, 2)
                        : null,
                    'unpriced_sku_count' => $unpricedSkuCount,
                ],
                'draftReceipts' => $canViewWorksheet ? $this->getDraftReceipts($unitId) : [],
                'lowStockItems' => $lowStockItems,
                'chartData' => $this->getDashboardChartData(
                    $chartStartDate,
                    $chartEndDate,
                    $chartPeriod,
                    $unitId,
                ),
                'activity' => $canViewWorksheet ? $this->getDashboardActivity($unitId) : [],
            ];
        });
    }

    private function getDraftReceipts(int $unitId): array
    {
        $queue = collect();

        Penerimaan::query()
            ->where('status', 'draft')
            ->where('unit_bisnis_id', $unitId)
            ->whereHas('details')
            ->with(['details:id,penerimaan_id,cost', 'supplier:id_supplier,nama'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'nomor_penerimaan', 'supplier_id', 'sumber_penerimaan', 'created_at'])
            ->each(static function (Penerimaan $receipt) use ($queue): void {
                $needsPurchasePrice = $receipt->details->contains(
                    static fn (DetailPenerimaan $detail): bool => (float) $detail->cost <= 0,
                );

                $queue->push([
                    'document' => (string) $receipt->nomor_penerimaan,
                    'source' => $receipt->supplier?->nama ?? match ($receipt->sumber_penerimaan) {
                        'supplier' => 'Supplier',
                        'store' => 'Store',
                        'lainnya' => 'Lainnya',
                        default => (string) $receipt->sumber_penerimaan,
                    },
                    'task' => $needsPurchasePrice ? 'Periksa cost penerimaan' : 'Siap ditinjau dan diposting',
                    'sort_timestamp' => $receipt->created_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $receipt->getKey(),
                ]);
            });

        $items = $queue->all();
        usort($items, static fn (array $first, array $second): int => ($second['sort_timestamp'] <=> $first['sort_timestamp'])
            ?: ($second['sort_id'] <=> $first['sort_id']));

        return collect($items)
            ->take(10)
            ->map(static function (array $item): array {
                unset($item['sort_timestamp'], $item['sort_id']);

                return $item;
            })
            ->values()
            ->all();
    }

    private function getDashboardActivity(int $unitId): array
    {
        $activity = collect();

        Penerimaan::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->whereDate('posted_at', today())
            ->with([
                'details:id,penerimaan_id,barang_id,qty_real,satuan_id',
                'details.barang:id,nama',
                'details.satuan:id_satuan,nama',
            ])
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'nomor_penerimaan', 'posted_at'])
            ->each(static function (Penerimaan $receipt) use ($activity): void {
                $impact = $receipt->details
                    ->map(static fn (DetailPenerimaan $detail): string => '+'.self::formatQuantity((float) $detail->qty_real)
                        .' '.($detail->satuan?->nama ?? 'unit')
                        .($detail->barang?->nama !== null ? ' — '.$detail->barang->nama : ''))
                    ->implode('; ');

                $activity->push([
                    'occurred_at' => $receipt->posted_at?->format('d M Y, H:i') ?? 'Waktu tidak tersedia',
                    'sort_timestamp' => $receipt->posted_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $receipt->getKey(),
                    'reference' => (string) $receipt->nomor_penerimaan,
                    'type' => 'Penerimaan',
                    'impact' => $impact !== '' ? $impact : 'Rincian barang belum tersedia',
                    'status' => 'Stok bertambah',
                ]);
            });

        Pengeluaran::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->whereDate('posted_at', today())
            ->with(['details.barang:id,nama', 'details.satuan:id_satuan,nama'])
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'nomor_pengeluaran', 'posted_at'])
            ->each(static function (Pengeluaran $issue) use ($activity): void {
                $impact = $issue->details
                    ->map(static function (DetailPengeluaran $detail): string {
                        $hpp = (float) $detail->hpp_unit_saat_transaksi;
                        $hppLabel = $detail->hpp_unit_saat_transaksi === null
                            ? ' | HPP belum tercatat'
                            : ' | HPP Rp '.number_format($hpp, 0, ',', '.');

                        return '-'.self::formatQuantity((float) $detail->qty)
                            .' '.($detail->satuan?->nama ?? 'unit')
                            .($detail->barang?->nama !== null ? ' — '.$detail->barang->nama : '')
                            .$hppLabel;
                    })
                    ->implode('; ');

                $activity->push([
                    'occurred_at' => $issue->posted_at?->format('d M Y, H:i') ?? 'Waktu tidak tersedia',
                    'sort_timestamp' => $issue->posted_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $issue->getKey(),
                    'reference' => (string) $issue->nomor_pengeluaran,
                    'type' => 'Pengeluaran',
                    'impact' => $impact !== '' ? $impact : 'Rincian barang belum tersedia',
                    'status' => 'Stok berkurang',
                ]);
            });

        return $activity
            ->sort(static fn (array $first, array $second): int => ($second['sort_timestamp'] <=> $first['sort_timestamp'])
                ?: ($second['sort_id'] <=> $first['sort_id']))
            ->take(20)
            ->map(static function (array $item): array {
                unset($item['sort_timestamp'], $item['sort_id']);

                return $item;
            })
            ->values()
            ->all();
    }

    private function getDashboardChartData(
        string $startDate,
        string $endDate,
        string $period,
        int $unitId,
    ): array {
        $periodStart = Carbon::parse($startDate)->startOfDay();
        $periodEnd = Carbon::parse($endDate)->startOfDay();
        $periodEndExclusive = $periodEnd->copy()->addDay()->toDateString();
        $dateRange = collect();

        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $dateRange->push($date->copy());
        }

        $supplierReceiptCountsByDate = DB::table('penerimaans')
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->where('sumber_penerimaan', '!=', 'store')
            ->where('tanggal_penerimaan', '>=', $periodStart->toDateString())
            ->where('tanggal_penerimaan', '<', $periodEndExclusive)
            ->selectRaw('DATE(tanggal_penerimaan) AS movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupByRaw('DATE(tanggal_penerimaan)')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->movement_date => (int) $row->total]);

        $storeReceiptCountsByDate = DB::table('penerimaans')
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->where('sumber_penerimaan', 'store')
            ->where('tanggal_penerimaan', '>=', $periodStart->toDateString())
            ->where('tanggal_penerimaan', '<', $periodEndExclusive)
            ->selectRaw('DATE(tanggal_penerimaan) AS movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupByRaw('DATE(tanggal_penerimaan)')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->movement_date => (int) $row->total]);

        $outgoingTransactionCountsByDate = DB::table('pengeluarans')
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->where('tanggal_pengeluaran', '>=', $periodStart->toDateString())
            ->where('tanggal_pengeluaran', '<', $periodEndExclusive)
            ->selectRaw('DATE(tanggal_pengeluaran) AS movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupByRaw('DATE(tanggal_pengeluaran)')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->movement_date => (int) $row->total]);

        $incomingTransactionCounts = $dateRange
            ->map(static fn ($date): int => (int) $supplierReceiptCountsByDate->get($date->toDateString(), 0)
                + (int) $storeReceiptCountsByDate->get($date->toDateString(), 0))
            ->all();
        $outgoingTransactionCounts = $dateRange
            ->map(static fn ($date): int => (int) $outgoingTransactionCountsByDate->get($date->toDateString(), 0))
            ->all();
        $incomingTotal = array_sum($incomingTransactionCounts);
        $outgoingTotal = array_sum($outgoingTransactionCounts);
        $dayCount = max(1, $dateRange->count());
        $averageOutgoingTransactionsPerDay = round($outgoingTotal / $dayCount, 1);
        $divisionCounts = DB::table('detail_pengeluarans AS details')
            ->join('pengeluarans AS issues', 'issues.id', '=', 'details.pengeluaran_id')
            ->leftJoin('divisi_pemintas AS divisions', static function (JoinClause $join) use ($unitId): void {
                $join->on('divisions.id_divisi_peminta', '=', 'details.divisi_peminta_id')
                    ->where('divisions.unit_bisnis_id', '=', $unitId);
            })
            ->where('issues.status', 'posted')
            ->where('issues.unit_bisnis_id', $unitId)
            ->selectRaw("COALESCE(NULLIF(TRIM(divisions.nama), ''), 'Tanpa divisi') AS division")
            ->selectRaw('COUNT(DISTINCT issues.id) AS total')
            ->groupByRaw("COALESCE(NULLIF(TRIM(divisions.nama), ''), 'Tanpa divisi')")
            ->orderByDesc('total')
            ->orderBy('division')
            ->limit(5)
            ->get();

        return [
            'movements' => [
                'labels' => $dateRange
                    ->map(static fn (Carbon $date): string => $period === 'week'
                        ? ucfirst($date->locale('id')->translatedFormat('l'))
                        : $date->format('d/m'))
                    ->all(),
                'incoming' => $incomingTransactionCounts,
                'outgoing' => $outgoingTransactionCounts,
                'incoming_total' => $incomingTotal,
                'outgoing_total' => $outgoingTotal,
                'average_outgoing_transactions_per_day' => $averageOutgoingTransactionsPerDay,
                'incoming_ratio' => $outgoingTotal > 0
                    ? round((($incomingTotal - $outgoingTotal) / $outgoingTotal) * 100, 1)
                    : null,
                'has_data' => $incomingTotal + $outgoingTotal > 0,
            ],
            'divisions' => [
                'labels' => $divisionCounts->pluck('division')->all(),
                'values' => $divisionCounts->pluck('total')
                    ->map(static fn (mixed $total): int => (int) $total)
                    ->all(),
                'has_data' => $divisionCounts->isNotEmpty(),
            ],
        ];
    }

    private static function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, ',', '.'), '0'), ',');
    }
}
