<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\DetailPermintaan;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\PermintaanBarang;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use App\Services\Store\PengeluaranStoreService;
use App\Services\Store\StokService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminGudangUmumService
{
    public function __construct(
        private readonly PengeluaranStoreService $pengeluaranStoreService,
        private readonly StokService $stokService,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * @return array{
     *     stats: array{
     *         pending_receipt_count: int,
     *         low_stock_count: int,
     *         active_sku_count: int,
     *         minimum_configured_sku_count: int,
     *         received_today_count: int,
     *         estimated_inventory_value: ?float,
     *         unpriced_sku_count: int
     *     },
     *     verificationQueue: array<int, array{document: string, type: string, source: string, task: string}>,
     *     lowStockItems: array<int, array{kode: string, nama: string, stok_aktual: float, minimum_stok: int, satuan: ?string}>,
     *     chartData: array{
     *         movements: array{
     *             labels: array<int, string>,
     *             incoming: array<int, int>,
     *             outgoing: array<int, int>,
     *             incoming_total: int,
     *             outgoing_total: int,
     *             average_outgoing_transactions_per_day: float,
     *             incoming_ratio: ?float,
     *             has_data: bool
     *         },
     *         divisions: array{labels: array<int, string>, values: array<int, int>, has_data: bool}
     *     },
     *     verificationHistory: array<int, array{occurred_at: string, reference: string, type: string, impact: string, status: string}>
     * }
     */
    public function getDashboardData(
        string $chartStartDate,
        string $chartEndDate,
        string $chartPeriod,
    ): array {
        $cacheKey = "dashboard_admin_gu_{$chartStartDate}_{$chartEndDate}_{$chartPeriod}";

        return Cache::remember($cacheKey, 30, function () use ($chartStartDate, $chartEndDate, $chartPeriod): array {
            $barangs = Barang::query()
                ->with(['satuan:id,nama', 'kategori:id,nama'])
                ->where('is_aktif', true)
                ->get(['id', 'kode', 'nama', 'minimum_stok', 'satuan_id', 'kategori_id', 'harga_satuan']);
            $stockTotals = $this->stokService->totals($barangs->modelKeys(), 'unit_bisnis');
            $lowStockItems = [];
            $minimumConfiguredSkuCount = 0;
            $unpricedSkuCount = 0;
            $estimatedInventoryValue = 0.0;

            foreach ($barangs as $barang) {
                $stock = max(
                    0.0,
                    (float) ($stockTotals['awal'][$barang->getKey()] ?? 0)
                        + (float) ($stockTotals['masuk'][$barang->getKey()] ?? 0)
                        - (float) ($stockTotals['keluar'][$barang->getKey()] ?? 0),
                );
                $minimumStock = (int) $barang->minimum_stok;

                if ($minimumStock > 0) {
                    $minimumConfiguredSkuCount++;
                }

                if ($stock > 0 && (float) ($barang->harga_satuan ?? 0) <= 0) {
                    $unpricedSkuCount++;
                } else {
                    $estimatedInventoryValue += $stock * (float) ($barang->harga_satuan ?? 0);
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

            $pendingTransferQuery = TransferStok::query()
                ->whereIn('status', ['DIKIRIM', 'dikirim']);

            return [
                'stats' => [
                    'pending_receipt_count' => (clone $pendingTransferQuery)->count(),
                    'low_stock_count' => count($lowStockItems),
                    'active_sku_count' => $barangs->count(),
                    'minimum_configured_sku_count' => $minimumConfiguredSkuCount,
                    'received_today_count' => TransferStok::query()
                        ->whereIn('status', ['DITERIMA', 'diterima'])
                        ->whereDate('diterima_at', today())
                        ->count(),
                    'estimated_inventory_value' => $barangs->isNotEmpty() && $unpricedSkuCount === 0
                        ? round($estimatedInventoryValue, 2)
                        : null,
                    'unpriced_sku_count' => $unpricedSkuCount,
                ],
                'verificationQueue' => $this->getVerificationQueue(),
                'lowStockItems' => $lowStockItems,
                'chartData' => $this->getDashboardChartData(
                    $chartStartDate,
                    $chartEndDate,
                    $chartPeriod,
                ),
                'verificationHistory' => $this->getDashboardVerificationHistory(),
            ];
        });
    }

    /**
     * @return array<int, array{document: string, type: string, source: string, task: string}>
     */
    private function getVerificationQueue(): array
    {
        $queue = collect();

        Penerimaan::query()
            ->where('status', 'draft')
            ->whereHas('details')
            ->with(['details:id,penerimaan_id,cost', 'supplier:id,nama'])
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
                    'type' => 'Penerimaan',
                    'source' => $receipt->supplier?->nama ?? $receipt->sumber_penerimaan,
                    'task' => $needsPurchasePrice ? 'Input Cost Beli' : 'Siap Posting Admin GU',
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

    /**
     * @return array{
     *     movements: array{
     *         labels: array<int, string>,
     *         incoming: array<int, int>,
     *         outgoing: array<int, int>,
     *         incoming_total: int,
     *         outgoing_total: int,
     *         average_outgoing_transactions_per_day: float,
     *         incoming_ratio: ?float,
     *         has_data: bool
     *     },
     *     divisions: array{labels: array<int, string>, values: array<int, int>, has_data: bool}
     * }
     */
    private function getDashboardChartData(
        string $startDate,
        string $endDate,
        string $period,
    ): array {
        $periodStart = Carbon::parse($startDate)->startOfDay();
        $periodEnd = Carbon::parse($endDate)->startOfDay();
        $dateRange = collect();

        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $dateRange->push($date->copy());
        }

        $supplierReceiptCountsByDate = DB::table('penerimaans')
            ->where('status', 'posted')
            ->where('sumber_penerimaan', '!=', 'transfer_store')
            ->whereBetween('tanggal_penerimaan', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->select('tanggal_penerimaan as movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('tanggal_penerimaan')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->movement_date => (int) $row->total]);

        $transferReceiptCountsByDate = DB::table('penerimaans')
            ->where('status', 'posted')
            ->where('sumber_penerimaan', 'transfer_store')
            ->whereBetween('tanggal_penerimaan', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->select('tanggal_penerimaan as movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('tanggal_penerimaan')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->movement_date => (int) $row->total]);

        $outgoingTransactionCountsByDate = DB::table('pengeluarans')
            ->where('status', 'posted')
            ->whereBetween('tanggal_pengeluaran', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->select('tanggal_pengeluaran as movement_date')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('tanggal_pengeluaran')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->movement_date => (int) $row->total]);

        $incomingTransactionCounts = $dateRange
            ->map(static fn ($date): int => (int) $supplierReceiptCountsByDate->get($date->toDateString(), 0)
                + (int) $transferReceiptCountsByDate->get($date->toDateString(), 0))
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
            ->leftJoin('divisi_pemintas AS divisions', 'divisions.id', '=', 'details.divisi_peminta_id')
            ->where('issues.status', 'posted')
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

    /**
     * @return array<int, array{occurred_at: string, reference: string, type: string, impact: string, status: string}>
     */
    private function getDashboardVerificationHistory(): array
    {
        $history = collect();

        Pengeluaran::query()
            ->where('status', 'posted')
            ->whereDate('posted_at', today())
            ->with(['details.barang:id,kode,nama,harga_satuan', 'details.satuan:id,nama'])
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->each(static function (Pengeluaran $issue) use ($history): void {
                $impact = $issue->details
                    ->map(static function (DetailPengeluaran $detail): string {
                        $hpp = (float) $detail->hpp_unit_saat_transaksi > 0
                            ? (float) $detail->hpp_unit_saat_transaksi
                            : (float) ($detail->barang?->harga_satuan ?? 0);

                        return '-'.self::formatQuantity((float) $detail->qty).' '.($detail->satuan?->nama ?? '')
                            .' | HPP Rp '.number_format($hpp, 0, ',', '.');
                    })
                    ->implode('; ');

                $history->push([
                    'occurred_at' => $issue->posted_at?->format('d M Y, H:i') ?? 'Waktu tidak tersedia',
                    'reference' => (string) $issue->nomor_pengeluaran,
                    'type' => 'Pengeluaran',
                    'impact' => $impact !== '' ? $impact : 'Dampak stok belum tersedia',
                    'status' => 'Posted Admin GU',
                    'sort_timestamp' => $issue->posted_at?->getTimestamp() ?? 0,
                    'sort_id' => (int) $issue->getKey(),
                ]);
            });

        $items = $history->all();
        usort($items, static fn (array $first, array $second): int => ($second['sort_timestamp'] <=> $first['sort_timestamp'])
            ?: ($second['sort_id'] <=> $first['sort_id']));

        return collect($items)
            ->take(20)
            ->map(static function (array $item): array {
                unset($item['sort_timestamp'], $item['sort_id']);

                return $item;
            })
            ->values()
            ->all();
    }

    private static function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, ',', '.'), '0'), ',');
    }

    /**
     * @param  array{status?: ?string, search?: ?string}  $filters
     * @return array{
     *     permintaans: LengthAwarePaginator,
     *     barangs: EloquentCollection<int, Barang>,
     *     stokStoreTersedia: Collection<int|string, int>,
     *     status: string,
     *     search: string,
     *     nextNomorPr: string
     * }
     */
    public function getPermintaanPageData(array $filters): array
    {
        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? '');

        $query = PermintaanBarang::query()
            ->with([
                'unitBisnis:id,nama',
                'details' => fn ($details) => $details
                    ->with(['barang:id,kode,nama,satuan_id', 'barang.satuan:id,nama'])
                    ->orderBy('id'),
            ]);

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->apply($query, 'permintaan_barangs', $search);
        }

        $permintaans = $query
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $barangs = Barang::query()
            ->where('is_aktif', true)
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);
        $stokStoreTersedia = $this->pengeluaranStoreService->availableStock($barangs->modelKeys());

        $nextNomorPr = PermintaanBarang::generateNomorPr('UNIT');

        return compact('permintaans', 'barangs', 'stokStoreTersedia', 'status', 'search', 'nextNomorPr');
    }

    /**
     * @return Collection<int, array{id: int, kode: string, nama: string, kategori: ?string, satuan: ?string, stok_tersedia: int}>
     */
    public function searchPermintaanBarang(string $search): Collection
    {
        return $this->pengeluaranStoreService->searchBarang(
            trim($search),
            limit: 10,
        );
    }

    /**
     * @param  array{catatan?: ?string, items: array<int, array{barang_id: int, qty_diminta: int, catatan?: ?string}>}  $validated
     */
    public function createPermintaanBarang(User $user, array $validated): PermintaanBarang
    {
        $barangIds = collect($validated['items'])->pluck('barang_id')->unique()->values();
        $barangs = Barang::query()
            ->where('is_aktif', true)
            ->whereIn('id', $barangIds)
            ->get(['id', 'satuan_id'])
            ->keyBy('id');

        if ($barangIds->count() !== count($validated['items']) || $barangs->count() !== $barangIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Pilih barang aktif yang tersedia pada katalog.',
            ]);
        }

        $nomorPr = ! empty($validated['nomor_pr'])
            ? trim((string) $validated['nomor_pr'])
            : PermintaanBarang::generateNomorPr('UNIT');

        if (PermintaanBarang::where('nomor_permintaan', $nomorPr)->exists()) {
            $nomorPr = PermintaanBarang::generateNomorPr('UNIT');
        }

        return DB::transaction(function () use ($validated, $user, $nomorPr): PermintaanBarang {
            $unit = UnitBisnis::query()->whereRaw("LOWER(nama) NOT LIKE '%store%'")->orderBy('id')->first()
                ?? UnitBisnis::query()->orderBy('id')->firstOrFail();

            $permintaan = PermintaanBarang::create([
                'nomor_permintaan' => $nomorPr,
                'unit_bisnis_id' => $unit->id,
                'tanggal_permintaan' => now(),
                'jenis_permintaan' => 'kebutuhan_internal',
                'alasan' => $validated['catatan'] ?? null,
                'status' => 'diajukan',
                'dibuat_oleh' => $user->getKey(),
            ]);

            foreach ($validated['items'] as $item) {
                DetailPermintaan::create([
                    'permintaan_id' => $permintaan->getKey(),
                    'barang_id' => $item['barang_id'],
                    'qty_diminta' => $item['qty_diminta'],
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $permintaan;
        });
    }

    public function getTransferListing(string $status, ?UnitBisnis $unit = null): LengthAwarePaginator
    {
        return TransferStok::query()
            ->with([
                'pembelian:id,nomor_po',
                'unitAsal:id,nama',
                'unitTujuan:id,nama',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id,nama',
            ])
            ->when(
                $unit instanceof UnitBisnis,
                static fn (Builder $query): Builder => $query->where('unit_tujuan_id', $unit->id),
            )
            ->whereRaw('LOWER(status) = ?', [strtolower($status)])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * @return array{gudang: ?UnitBisnis, transfers: LengthAwarePaginator, v07Transfers: Collection<int, TransferStok>, status: string}
     */
    public function getTransferPageData(?string $status, ?UnitBisnis $unit = null): array
    {
        $status ??= 'dikirim';

        $v07Transfers = $unit instanceof UnitBisnis
            ? TransferStok::query()
                ->with(['unitAsal:id,nama', 'pembelian:id,nomor_po', 'details.barang:id,kode,nama'])
                ->where('unit_tujuan_id', $unit->id)
                ->latest('tanggal')
                ->limit(25)
                ->get()
            : collect();

        return [
            'gudang' => $unit,
            'transfers' => $this->getTransferListing($status, $unit),
            'v07Transfers' => $v07Transfers,
            'status' => $status,
        ];
    }
}
