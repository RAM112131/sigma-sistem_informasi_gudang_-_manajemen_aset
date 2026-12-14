<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailStokOpname;
use App\Models\DetailTransferStok;
use App\Models\KategoriBarang;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\Inventory\StockImportService;
use App\Services\Inventory\StockLedgerService;
use App\Services\MasterData\MasterBarangService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class StokService
{
    public function __construct(
        private readonly MasterBarangService $masterBarangService,
        private readonly ?StockImportService $stockImportService = null,
        private readonly ?SemanticSearchService $semanticSearch = null,
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    /**
     * @param  array{search?: ?string, q?: ?string, search_key?: string, kategori_id?: string|int|null, status?: ?string, lokasi_id?: string|int|null}  $filters
     * @return array{
     *     barangs: LengthAwarePaginator,
     *     kategoriList: \Illuminate\Database\Eloquent\Collection,
     *     satuanList: \Illuminate\Database\Eloquent\Collection,
     *     lokasiList: \Illuminate\Database\Eloquent\Collection,
     *     activeUnit: ?UnitBisnis
     * }
     */
    public function getListingData(array $filters, string $scope = 'store', int $perPage = 15, ?int $unitBisnisId = null): array
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        $barangs = $unit instanceof UnitBisnis
            ? $this->paginateFromStoks($unit, $filters, $scope, $perPage)
            : $this->paginateLegacyBarangs($filters, $scope, $perPage);

        $kategoris = Cache::remember(
            'ref:kategoris:active',
            300,
            static fn (): array => KategoriBarang::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'nama'])
                ->map(static fn (KategoriBarang $item): array => $item->getAttributes())
                ->all(),
        );
        $satuans = Cache::remember(
            'ref:satuans:active',
            300,
            static fn (): array => Satuan::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama'])
                ->map(static fn (Satuan $item): array => $item->getAttributes())
                ->all(),
        );
        $lokasiList = $unit instanceof UnitBisnis
            ? LokasiPenyimpanan::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true)
                ->orderBy('kode')
                ->get(['id', 'unit_bisnis_id', 'kode', 'nama', 'is_aktif'])
            : collect();

        return [
            'barangs' => $barangs,
            'kategoriList' => KategoriBarang::hydrate($kategoris),
            'satuanList' => Satuan::hydrate($satuans),
            'lokasiList' => $lokasiList,
            'activeUnit' => $unit,
        ];
    }

    /**
     * @return array{total_barang: int, stok_menipis: int, stok_habis: int}
     */
    public function getStockSummary(string $scope = 'store', ?int $unitBisnisId = null): array
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        $cacheKey = $unit instanceof UnitBisnis ? "stock_summary:{$scope}:{$unit->id}" : "stock_summary:{$scope}";

        return Cache::remember($cacheKey, 30, function () use ($scope, $unit): array {
            if ($unit instanceof UnitBisnis) {
                $row = DB::table('barangs')
                    ->leftJoin('stoks', function ($join) use ($unit): void {
                        $join->on('stoks.barang_id', '=', 'barangs.id')
                            ->where('stoks.unit_bisnis_id', '=', $unit->id);
                    })
                    ->whereNull('barangs.deleted_at')
                    ->where('barangs.scope', $scope)
                    ->where('barangs.is_aktif', true)
                    ->where(static function ($q): void {
                        $q->whereNull('stoks.id')
                            ->orWhere('stoks.is_aktif', true);
                    })
                    ->selectRaw('COUNT(*) AS total_barang')
                    ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(stoks.qty, 0) <= 0 THEN 1 ELSE 0 END), 0) AS stok_habis')
                    ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(stoks.qty, 0) > 0 AND COALESCE(stoks.qty, 0) <= COALESCE(stoks.minimum_stok, barangs.minimum_stok) THEN 1 ELSE 0 END), 0) AS stok_menipis')
                    ->first();

                return [
                    'total_barang' => (int) ($row->total_barang ?? 0),
                    'stok_menipis' => (int) ($row->stok_menipis ?? 0),
                    'stok_habis' => (int) ($row->stok_habis ?? 0),
                ];
            }

            $barangs = Barang::query()
                ->where('is_aktif', true)
                ->get(['id', 'minimum_stok']);

            if ($barangs->isEmpty()) {
                return ['total_barang' => 0, 'stok_menipis' => 0, 'stok_habis' => 0];
            }

            $totals = $this->totals($barangs->modelKeys(), $scope);
            $menipis = 0;
            $habis = 0;

            foreach ($barangs as $barang) {
                $saldo = max(
                    0.0,
                    (float) ($totals['awal'][$barang->id] ?? 0)
                        + (float) ($totals['masuk'][$barang->id] ?? 0)
                        - (float) ($totals['keluar'][$barang->id] ?? 0)
                );

                if ($saldo <= 0) {
                    $habis++;
                } elseif ($saldo <= (float) $barang->minimum_stok) {
                    $menipis++;
                }
            }

            return [
                'total_barang' => $barangs->count(),
                'stok_menipis' => $menipis,
                'stok_habis' => $habis,
            ];
        });
    }

    /**
     * @return array{
     *     barang: Barang,
     *     stok: ?Stok,
     *     kategoriList: \Illuminate\Database\Eloquent\Collection,
     *     satuanList: \Illuminate\Database\Eloquent\Collection,
     *     lokasiList: \Illuminate\Database\Eloquent\Collection
     * }
     */
    public function getEditPageData(Barang $barang, ?int $unitBisnisId = null): array
    {
        $scope = $this->inferScopeForUnitId($unitBisnisId);
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        $barang->loadMissing(['kategori', 'satuan']);
        $stok = $unit instanceof UnitBisnis
            ? Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->first()
            : null;

        return [
            'barang' => $barang,
            'stok' => $stok,
            'kategoriList' => KategoriBarang::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'nama']),
            'satuanList' => Satuan::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'nama']),
            'lokasiList' => $unit instanceof UnitBisnis
                ? LokasiPenyimpanan::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('is_aktif', true)
                    ->orderBy('kode')
                    ->get(['id', 'unit_bisnis_id', 'kode', 'nama'])
                : collect(),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateUnitBarang(Barang $barang, array $attributes, ?int $unitBisnisId = null, ?int $userId = null): void
    {
        $scope = $this->inferScopeForUnitId($unitBisnisId);
        $unit = $this->resolveUnit($scope, $unitBisnisId);

        $barangAttributes = array_intersect_key(
            $attributes,
            array_flip(['kode', 'nama', 'kategori_id', 'satuan_id', 'deskripsi']),
        );

        if (! $unit instanceof UnitBisnis) {
            DB::transaction(static fn () => $barang->update($attributes));
            self::clearWarehouseCache($scope);

            return;
        }

        if ($barangAttributes !== []) {
            DB::transaction(static fn () => $barang->update($barangAttributes));
        }

        $existingStok = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->first(['lokasi_id', 'minimum_stok', 'hpp_terakhir']);

        $lokasiId = array_key_exists('lokasi_id', $attributes)
            ? (filled($attributes['lokasi_id']) ? (int) $attributes['lokasi_id'] : null)
            : $existingStok?->lokasi_id;

        $minimumStok = array_key_exists('minimum_stok', $attributes)
            ? (float) $attributes['minimum_stok']
            : (float) ($existingStok?->minimum_stok ?? $barang->minimum_stok ?? 0);

        $hppTerakhir = array_key_exists('harga_satuan', $attributes)
            ? (float) ($attributes['harga_satuan'] ?? 0)
            : (float) ($existingStok?->hpp_terakhir ?? $barang->harga_satuan ?? 0);

        app(StockLedgerService::class)->updateWarehouseParameters(
            unit: $unit,
            barang: $barang,
            lokasiId: $lokasiId,
            minimumStok: $minimumStok,
            userId: $userId ?? 0,
            hppTerakhir: $hppTerakhir,
            scope: $scope,
        );
    }

    public function deleteUnitBarang(Barang $barang, string $scope = 'unit_bisnis', ?int $unitBisnisId = null): void
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);

        DB::transaction(function () use ($barang, $scope, $unit): void {
            $barang = Barang::query()
                ->whereKey($barang->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $saldo = $this->saldo($barang, $scope, $unit?->id)['saldo'];
            $pendingTransactions = $this->pendingUnitTransactions($barang);
            $blockers = [];

            if ($pendingTransactions !== []) {
                $transactions = collect($pendingTransactions)
                    ->map(static fn (array $references, string $type): string => $type.': '.implode(', ', $references))
                    ->implode('; ');
                $blockers[] = "masih ada transaksi yang belum selesai ({$transactions})";
            }

            if ($saldo > 0) {
                $blockers[] = 'saldo fisik masih '.number_format((float) $saldo, 3, ',', '.').' (saldo harus nol)';
            }

            if ($blockers !== []) {
                throw ValidationException::withMessages([
                    'barang' => "Barang '{$barang->nama}' belum dapat dihapus karena ".implode('; ', $blockers).'.',
                ]);
            }

            if ($unit instanceof UnitBisnis) {
                Stok::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('barang_id', $barang->id)
                    ->update(['is_aktif' => false]);
            }

            $hasOtherActiveUnitStock = Stok::query()
                ->where('barang_id', $barang->id)
                ->where('is_aktif', true)
                ->exists();

            if (! $hasOtherActiveUnitStock) {
                $barang->delete();
            }
        });

        self::clearWarehouseCache($scope, $unit?->id);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function pendingUnitTransactions(Barang $barang): array
    {
        $barangId = (int) $barang->getKey();
        $transactions = [
            'Penerimaan' => $this->transactionReferences(
                DB::table('detail_penerimaans as details')
                    ->join('penerimaans as headers', 'headers.id', '=', 'details.penerimaan_id')
                    ->where('details.barang_id', $barangId)
                    ->where('headers.status', '!=', 'posted'),
                'headers.nomor_penerimaan',
            ),
            'Pengeluaran' => $this->transactionReferences(
                DB::table('detail_pengeluarans as details')
                    ->join('pengeluarans as headers', 'headers.id', '=', 'details.pengeluaran_id')
                    ->where('details.barang_id', $barangId)
                    ->where('headers.status', '!=', 'posted'),
                'headers.nomor_pengeluaran',
            ),
            'Permintaan barang' => $this->transactionReferences(
                DB::table('detail_permintaans as details')
                    ->join('permintaan_barangs as headers', 'headers.id', '=', 'details.permintaan_id')
                    ->where('details.barang_id', $barangId)
                    ->whereNotIn('headers.status', ['selesai', 'ditolak', 'batal']),
                'headers.nomor_permintaan',
            ),
            'Transfer stok' => $this->transactionReferences(
                DB::table('detail_transfer_stoks as details')
                    ->join('transfer_stoks as headers', 'headers.id', '=', 'details.transfer_stok_id')
                    ->where('details.barang_id', $barangId)
                    ->whereNotIn('headers.status', ['DITERIMA', 'diterima', 'batal']),
                'headers.nomor_sj',
            ),
            'Stok opname' => $this->transactionReferences(
                DB::table('detail_stok_opname as details')
                    ->join('stok_opnames as headers', 'headers.id', '=', 'details.stok_opname_id')
                    ->where('details.barang_id', $barangId)
                    ->whereNotIn('headers.status', ['selesai', 'ditolak']),
                'headers.nomor_opname',
            ),
        ];

        return array_filter($transactions, static fn (array $references): bool => $references !== []);
    }

    /**
     * @return array<int, string>
     */
    private function transactionReferences(QueryBuilder $query, string $column): array
    {
        return $query
            ->select($column)
            ->distinct()
            ->orderBy($column)
            ->limit(3)
            ->pluck($column)
            ->map(static fn (mixed $reference): string => (string) $reference)
            ->all();
    }

    /**
     * @param  array{search?: ?string, q?: ?string, search_key?: string, kategori_id?: string|int|null, status?: ?string, lokasi_id?: string|int|null}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function getExportRows(array $filters, string $scope = 'store', ?int $unitBisnisId = null): Collection
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        if ($unit instanceof UnitBisnis) {
            $collection = $this->buildStokListingQuery($unit, $filters, $scope)
                ->orderBy('barangs.nama')
                ->get();

            return $this->presentStokCollection($unit, $collection, $scope);
        }

        $barangs = $this->listingQuery($filters, $scope)
            ->with(['kategori', 'satuan'])
            ->orderBy('nama')
            ->get();

        $stokTotals = $this->totals($barangs->modelKeys(), $scope);

        $rows = $barangs->map(
            fn (Barang $barang): array => $this->presentStockItem($barang, $stokTotals)
        );
        $statusFilter = $filters['status'] ?? null;

        if ($statusFilter === null || $statusFilter === '') {
            return $rows;
        }

        return $rows->filter(
            fn (array $item): bool => $this->matchesStatus($item, $statusFilter)
        )->values();
    }

    /**
     * @param  array{awal: Collection<int|string, float>, masuk: Collection<int|string, float>, keluar: Collection<int|string, float>}  $stokTotals
     * @return array{model: Barang, stok_aktual: float, total_masuk: float, total_keluar: float, total_stok_awal: float, status_text: string, badge: string}
     */
    private function presentStockItem(Barang $barang, array $stokTotals): array
    {
        $totalStokAwal = (float) ($stokTotals['awal'][$barang->id] ?? 0);
        $totalMasuk = $totalStokAwal + (float) ($stokTotals['masuk'][$barang->id] ?? 0);
        $totalKeluar = (float) ($stokTotals['keluar'][$barang->id] ?? 0);
        $stokAktual = max(0.0, $totalMasuk - $totalKeluar);

        [$statusText, $badge] = match (true) {
            $stokAktual <= 0 => ['Habis', 'badge-critical'],
            $stokAktual <= $barang->minimum_stok => ['Menipis', 'badge-warning'],
            default => ['Aman', 'badge-success'],
        };

        return [
            'model' => $barang,
            'stok_aktual' => $stokAktual,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'total_stok_awal' => $totalStokAwal,
            'status_text' => $statusText,
            'badge' => $badge,
        ];
    }

    /**
     * @param  array{model: Barang, stok_aktual: float, total_masuk: float, total_keluar: float, total_stok_awal: float, status_text: string, badge: string}  $item
     */
    private function matchesStatus(array $item, string $status): bool
    {
        return match ($status) {
            'kritis' => $item['stok_aktual'] <= 0,
            'warning' => $item['stok_aktual'] > 0
                && $item['stok_aktual'] <= $item['model']->minimum_stok,
            'aman' => $item['stok_aktual'] > $item['model']->minimum_stok,
            'critical' => $item['stok_aktual'] <= $item['model']->minimum_stok,
            default => true,
        };
    }

    /**
     * @param  array{search?: ?string, q?: ?string, search_key?: string, kategori_id?: string|int|null}  $filters
     */
    private function listingQuery(array $filters, string $scope = 'store'): Builder
    {
        $searchKey = $filters['search_key'] ?? 'search';
        $search = trim($filters[$searchKey] ?? '');

        $query = Barang::query()
            ->where('is_aktif', true);

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))->apply($query, 'barangs', $search);
        }

        if (! empty($filters['kategori_id'])) {
            $query->where('kategori_id', $filters['kategori_id']);
        }

        return $query;
    }

    /**
     * @param  array<string, int|string>  $mapping
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function analyzeImportFile(
        UploadedFile $file,
        int $sheetIndex,
        int $headingRow,
        array $mapping,
        string $scope = 'store',
    ): array {
        return $this->importService()->analyzeImportFile($file, $sheetIndex, $headingRow, $mapping, $scope);
    }

    /**
     * Process bounded chunks so each transaction has a predictable scope.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{success_count:int, created_count:int, skipped_count:int, error_rows:array<int, array<string, mixed>>}
     */
    public function importRowsInChunks(
        array $rows,
        string $scope,
        int $userId,
        string $tanggalAcuan,
        ?string $catatanUmum = null,
        ?int $unitBisnisId = null,
    ): array {
        $result = $this->importService()->importRowsInChunks($rows, $scope, $userId, $tanggalAcuan, $catatanUmum, $unitBisnisId);
        self::clearWarehouseCache($scope, $unitBisnisId);

        return $result;
    }

    public static function clearWarehouseCache(string $scope = 'store', ?int $unitBisnisId = null): void
    {
        Cache::forget("stock_summary:{$scope}");
        if ($unitBisnisId !== null) {
            Cache::forget("stock_summary:{$scope}:{$unitBisnisId}");
        }
        Cache::forget("import_catalog:{$scope}");
        Cache::forget("dashboard_store_{$scope}");
        Cache::forget('dashboard_store');
    }

    private function importService(): StockImportService
    {
        return $this->stockImportService ?? new StockImportService($this->masterBarangService);
    }

    /**
     * Return aggregated stock components for a set of warehouse items.
     * A cutoff date limits each movement to its effective date.
     *
     * @param  Collection<int, int>|array<int, int>  $barangIds
     * @return array{awal: Collection<int|string, float>, masuk: Collection<int|string, float>, keluar: Collection<int|string, float>}
     */
    public function totals(Collection|array $barangIds, string $scope = 'store', ?Carbon $cutoff = null): array
    {
        $ids = collect($barangIds)->filter()->values();
        $cutoffAt = $cutoff?->copy()->endOfDay();

        if ($ids->isEmpty()) {
            return ['awal' => collect(), 'masuk' => collect(), 'keluar' => collect()];
        }

        $sources = [
            DB::table('mutasi_stoks')
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->whereIn('barang_id', $ids)
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('tanggal', '<=', $cutoffAt->toDateString()))
                ->select('barang_id')
                ->selectRaw('SUM(qty_perubahan) AS awal, CAST(NULL AS NUMERIC) AS masuk, CAST(NULL AS NUMERIC) AS keluar')
                ->groupBy('barang_id'),
        ];

        if ($scope === 'store') {
            $sources[] = DB::table('detail_penerimaans AS details')
                ->join('penerimaans AS headers', 'headers.id', '=', 'details.penerimaan_id')
                ->join('unit_bisnis AS ub', 'ub.id', '=', 'headers.unit_bisnis_id')
                ->whereRaw("LOWER(ub.nama) LIKE '%store%'")
                ->where('headers.status', 'posted')
                ->whereIn('details.barang_id', $ids)
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.tanggal_penerimaan', '<=', $cutoffAt->toDateString()))
                ->select('details.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, SUM(details.qty_real) AS masuk, CAST(NULL AS NUMERIC) AS keluar')
                ->groupBy('details.barang_id');
            $sources[] = DB::table('detail_transfer_stoks AS dts')
                ->join('transfer_stoks AS ts', 'ts.id', '=', 'dts.transfer_stok_id')
                ->whereIn('dts.barang_id', $ids)
                ->whereIn('ts.status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima'])
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->whereRaw(
                    'COALESCE(ts.dikirim_at, ts.created_at) <= ?',
                    [$cutoffAt],
                ))
                ->select('dts.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, CAST(NULL AS NUMERIC) AS masuk, SUM(dts.qty_dikirim) AS keluar')
                ->groupBy('dts.barang_id');
        } else {
            $sources[] = DB::table('detail_penerimaans AS details')
                ->join('penerimaans AS headers', 'headers.id', '=', 'details.penerimaan_id')
                ->join('unit_bisnis AS ub', 'ub.id', '=', 'headers.unit_bisnis_id')
                ->whereRaw("LOWER(ub.nama) NOT LIKE '%store%'")
                ->where('headers.status', 'posted')
                ->whereIn('details.barang_id', $ids)
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.tanggal_penerimaan', '<=', $cutoffAt->toDateString()))
                ->select('details.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, SUM(details.qty_real) AS masuk, CAST(NULL AS NUMERIC) AS keluar')
                ->groupBy('details.barang_id');
            $sources[] = DB::table('detail_pengeluarans AS details')
                ->join('pengeluarans AS headers', 'headers.id', '=', 'details.pengeluaran_id')
                ->where('headers.status', 'posted')
                ->whereIn('details.barang_id', $ids)
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.tanggal_pengeluaran', '<=', $cutoffAt->toDateString()))
                ->select('details.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, CAST(NULL AS NUMERIC) AS masuk, SUM(details.qty) AS keluar')
                ->groupBy('details.barang_id');
            $sources[] = DB::table('detail_stok_opname AS details')
                ->join('stok_opnames AS headers', 'headers.id', '=', 'details.stok_opname_id')
                ->whereIn('headers.status', ['disetujui', 'selesai'])
                ->whereIn('details.barang_id', $ids)
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->whereRaw(
                    'DATE(headers.tanggal_opname) <= ?',
                    [$cutoffAt->toDateString()],
                ))
                ->select('details.barang_id')
                ->selectRaw(
                    'CAST(NULL AS NUMERIC) AS awal, '.
                    'SUM(CASE WHEN details.qty_fisik > details.qty_sistem THEN details.qty_fisik - details.qty_sistem ELSE 0 END) AS masuk, '.
                    'SUM(CASE WHEN details.qty_fisik < details.qty_sistem THEN details.qty_sistem - details.qty_fisik ELSE 0 END) AS keluar',
                )
                ->groupBy('details.barang_id');
        }

        $sourceQuery = $sources[0];
        foreach (array_slice($sources, 1) as $source) {
            $sourceQuery->unionAll($source);
        }

        $rows = DB::query()
            ->fromSub($sourceQuery, 'stock_sources')
            ->select('barang_id')
            ->selectRaw('SUM(awal) AS awal, SUM(masuk) AS masuk, SUM(keluar) AS keluar')
            ->groupBy('barang_id')
            ->get();

        $awal = $rows
            ->filter(static fn (stdClass $row): bool => $row->awal !== null)
            ->mapWithKeys(static fn (stdClass $row): array => [(int) $row->barang_id => (float) $row->awal]);
        $masuk = $rows
            ->filter(static fn (stdClass $row): bool => $row->masuk !== null)
            ->mapWithKeys(static fn (stdClass $row): array => [(int) $row->barang_id => (float) $row->masuk]);
        $keluar = $rows
            ->filter(static fn (stdClass $row): bool => $row->keluar !== null)
            ->mapWithKeys(static fn (stdClass $row): array => [(int) $row->barang_id => (float) $row->keluar]);

        return compact('awal', 'masuk', 'keluar');
    }

    /**
     * @return array{awal:float, masuk:float, keluar:float, saldo:float}
     */
    public function saldo(Barang $barang, ?string $scope = null, ?int $unitBisnisId = null): array
    {
        $resolvedScope = $scope ?? ($barang->scope ?: 'store');
        $unit = $this->resolveUnit($resolvedScope, $unitBisnisId);

        if ($unit instanceof UnitBisnis) {
            $stok = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->first(['id', 'qty']);

            if ($stok instanceof Stok) {
                $agg = DB::table('mutasi_stoks')
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('barang_id', $barang->id)
                    ->selectRaw('COALESCE(SUM(CASE WHEN jenis_mutasi = ? THEN qty_perubahan ELSE 0 END), 0) AS awal', [MutasiStok::JENIS_STOK_AWAL])
                    ->selectRaw('COALESCE(SUM(CASE WHEN jenis_mutasi <> ? AND qty_perubahan > 0 THEN qty_perubahan ELSE 0 END), 0) AS masuk', [MutasiStok::JENIS_STOK_AWAL])
                    ->selectRaw('COALESCE(SUM(CASE WHEN qty_perubahan < 0 THEN ABS(qty_perubahan) ELSE 0 END), 0) AS keluar')
                    ->first();

                return [
                    'awal' => (float) ($agg->awal ?? 0),
                    'masuk' => (float) ($agg->masuk ?? 0),
                    'keluar' => (float) ($agg->keluar ?? 0),
                    'saldo' => max(0.0, (float) $stok->qty),
                ];
            }
        }

        $totals = $this->totals([$barang->id], $resolvedScope);
        $awal = (float) ($totals['awal'][$barang->id] ?? 0);
        $masuk = (float) ($totals['masuk'][$barang->id] ?? 0);
        $keluar = (float) ($totals['keluar'][$barang->id] ?? 0);

        return [
            'awal' => $awal,
            'masuk' => $masuk,
            'keluar' => $keluar,
            'saldo' => max(0.0, $awal + $masuk - $keluar),
        ];
    }

    /**
     * Build chronological mutations and cumulative balances for a Store or Unit Bisnis item.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function mutations(Barang $barang, ?string $scope = null, ?int $unitBisnisId = null): Collection
    {
        $resolvedScope = $scope ?? ($barang->scope ?: 'store');
        $unit = $this->resolveUnit($resolvedScope, $unitBisnisId);

        if ($unit instanceof UnitBisnis) {
            $ledgerMutations = MutasiStok::query()
                ->with(['lokasi:id,kode,nama', 'creator:id,name'])
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get([
                    'id',
                    'unit_bisnis_id',
                    'barang_id',
                    'lokasi_id',
                    'tanggal',
                    'jenis_mutasi',
                    'referensi_type',
                    'referensi_id',
                    'qty_perubahan',
                    'saldo_sebelum',
                    'saldo_sesudah',
                    'harga_satuan',
                    'keterangan',
                    'created_by',
                ]);

            if ($ledgerMutations->isNotEmpty()) {
                return $ledgerMutations->map(static function (MutasiStok $mutasi): array {
                    [$label, $badge] = match ($mutasi->jenis_mutasi) {
                        MutasiStok::JENIS_STOK_AWAL => ['STOK AWAL', 'badge-neutral'],
                        MutasiStok::JENIS_MASUK => ['BARANG MASUK', 'badge-success'],
                        MutasiStok::JENIS_TRANSFER_MASUK => ['TERIMA TRANSFER', 'badge-success'],
                        MutasiStok::JENIS_TRANSFER_KELUAR, MutasiStok::JENIS_KELUAR => ['BARANG KELUAR', 'badge-critical'],
                        MutasiStok::JENIS_PINDAH_LOKASI => ['PINDAH RAK', 'badge-neutral'],
                        MutasiStok::JENIS_OPNAME => ['STOK OPNAME', (float) $mutasi->qty_perubahan < 0 ? 'badge-critical' : 'badge-success'],
                        MutasiStok::JENIS_RETUR => ['PENGEMBALIAN', 'badge-warning'],
                        default => [strtoupper($mutasi->jenis_mutasi), 'badge-neutral'],
                    };

                    $delta = (float) $mutasi->qty_perubahan;

                    return [
                        'tanggal' => $mutasi->tanggal,
                        'jenis' => $label,
                        'badge' => $badge,
                        'ref' => strtoupper($mutasi->jenis_mutasi).'-'.$mutasi->id,
                        'pihak' => $mutasi->keterangan ?: ($mutasi->lokasi ? "Rak {$mutasi->lokasi->kode}" : 'Gudang'),
                        'lokasi' => $mutasi->lokasi ? "{$mutasi->lokasi->kode} — {$mutasi->lokasi->nama}" : null,
                        'masuk' => max(0.0, $delta),
                        'keluar' => max(0.0, -$delta),
                        'saldo' => (float) $mutasi->saldo_sesudah,
                        'harga_satuan' => (float) $mutasi->harga_satuan,
                        'petugas' => $mutasi->creator?->name ?? 'Sistem',
                    ];
                })->values();
            }
        }

        $initial = collect();

        if ($resolvedScope === 'store') {
            $details = DetailPenerimaan::query()
                ->with(['penerimaan:id,unit_bisnis_id,supplier_id,dicatat_oleh,tanggal_penerimaan,nomor_penerimaan', 'penerimaan.supplier:id,nama', 'penerimaan.pencatat:id,name'])
                ->where('barang_id', $barang->id)
                ->whereHas('penerimaan', static fn (Builder $q): Builder => $q->where('status', 'posted'))
                ->get(['id', 'penerimaan_id', 'qty_real'])
                ->map(fn (DetailPenerimaan $detail) => [
                    'tanggal' => $detail->penerimaan->tanggal_penerimaan,
                    'jenis' => 'BARANG MASUK',
                    'badge' => 'badge-success',
                    'ref' => $detail->penerimaan->nomor_penerimaan,
                    'pihak' => $detail->penerimaan->supplier?->nama ?? 'Supplier',
                    'masuk' => (float) $detail->qty_real,
                    'keluar' => 0.0,
                    'petugas' => $detail->penerimaan->pencatat?->name ?? 'Admin Store',
                ]);

            $transfers = DetailTransferStok::query()
                ->with(['transferStok:id,nomor_sj,supir_pengantar,dikirim_at,tanggal,created_at,unit_tujuan_id', 'transferStok.unitTujuan:id,nama'])
                ->where('barang_id', $barang->id)
                ->whereHas('transferStok', static fn (Builder $q): Builder => $q->whereIn('status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima']))
                ->get(['id', 'transfer_stok_id', 'qty_dikirim'])
                ->map(fn (DetailTransferStok $detail) => [
                    'tanggal' => $detail->transferStok->dikirim_at ?? $detail->transferStok->tanggal ?? $detail->transferStok->created_at,
                    'jenis' => 'BARANG KELUAR',
                    'badge' => 'badge-critical',
                    'ref' => $detail->transferStok->nomor_sj,
                    'pihak' => $detail->transferStok->unitTujuan?->nama ?? 'Unit Bisnis',
                    'masuk' => 0.0,
                    'keluar' => (float) $detail->qty_dikirim,
                    'petugas' => $detail->transferStok->supir_pengantar ?? 'Driver Armada',
                ]);

            $merged = $initial->merge($details)->merge($transfers);
        } else {
            $transfersIn = DetailTransferStok::query()
                ->with(['transferStok:id,nomor_sj,status,supir_pengantar,diterima_at,dikirim_at,tanggal,created_at'])
                ->where('barang_id', $barang->id)
                ->whereHas('transferStok', static fn (Builder $q): Builder => $q->whereIn('status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima']))
                ->get(['id', 'transfer_stok_id', 'qty_dikirim', 'qty_diterima'])
                ->map(fn (DetailTransferStok $detail) => [
                    'tanggal' => $detail->transferStok->diterima_at ?? $detail->transferStok->dikirim_at ?? $detail->transferStok->tanggal ?? $detail->transferStok->created_at,
                    'jenis' => 'KIRIMAN DARI STORE',
                    'badge' => 'badge-success',
                    'ref' => $detail->transferStok->nomor_sj,
                    'pihak' => 'Gudang Store',
                    'masuk' => (float) ($detail->qty_diterima > 0 ? $detail->qty_diterima : $detail->qty_dikirim),
                    'keluar' => 0.0,
                    'petugas' => $detail->transferStok->supir_pengantar ?? 'Driver Ekspedisi',
                ]);

            $opnameAdjustments = DetailStokOpname::query()
                ->with(['stokOpname:id,nomor_opname,posted_by,periode,tanggal_opname', 'stokOpname.postedBy:id,name'])
                ->where('barang_id', $barang->id)
                ->whereHas('stokOpname', static fn (Builder $query): Builder => $query->whereIn('status', ['disetujui', 'selesai']))
                ->get(['id', 'stok_opname_id', 'qty_fisik', 'qty_sistem'])
                ->map(static function (DetailStokOpname $detail): array {
                    $selisih = (float) ($detail->qty_fisik ?? $detail->qty_sistem) - (float) $detail->qty_sistem;
                    $opname = $detail->stokOpname;

                    return [
                        'tanggal' => $opname->tanggal_opname,
                        'jenis' => 'PENYESUAIAN STOK OPNAME',
                        'badge' => $selisih < 0 ? 'badge-critical' : 'badge-success',
                        'ref' => $opname->nomor_opname,
                        'pihak' => 'Stok Opname Bulanan',
                        'masuk' => max(0.0, $selisih),
                        'keluar' => max(0.0, -$selisih),
                        'petugas' => $opname->postedBy?->name ?? 'Admin Gudang Umum',
                    ];
                });

            $merged = $initial->merge($transfersIn)->merge($opnameAdjustments);
        }

        $saldo = 0.0;

        return $merged
            ->sortBy('tanggal')
            ->values()
            ->map(function (array $mutation) use (&$saldo): array {
                $saldo += $mutation['masuk'] - $mutation['keluar'];
                $mutation['saldo'] = max(0.0, $saldo);

                return $mutation;
            });
    }

    /**
     * @return array{
     *     barang: array{nama: string, kode: string, kategori: string, satuan: string, minimum_stok: int, harga_satuan: float},
     *     gudang: string,
     *     mutasi: Collection<int, array<string, mixed>>
     * }
     */
    public function getStockCardData(Barang $barang, string $scope = 'store', ?int $unitBisnisId = null): array
    {
        abort_unless($barang->is_aktif, 404);

        $barang->loadMissing(['kategori', 'satuan']);
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        $stok = $unit instanceof UnitBisnis
            ? Stok::query()
                ->with('lokasi:id,kode,nama')
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->first()
            : null;

        return [
            'barang' => [
                'nama' => $barang->nama,
                'kode' => $barang->kode,
                'kategori' => $barang->kategori?->nama ?? 'Umum',
                'satuan' => $barang->satuan?->nama ?? '—',
                'minimum_stok' => (int) ($stok?->minimum_stok ?? $barang->minimum_stok),
                'harga_satuan' => (float) ($stok?->hpp_terakhir > 0 ? $stok->hpp_terakhir : ($barang->harga_satuan ?? 0)),
                'lokasi' => $stok?->lokasi ? "{$stok->lokasi->kode} — {$stok->lokasi->nama}" : null,
            ],
            'gudang' => $unit?->nama ?? ($scope === 'store' ? 'Gudang Store' : 'Unit Bisnis'),
            'mutasi' => $this->mutations($barang, $scope, $unit?->id)
                ->map(fn (array $mutation): array => [
                    ...$mutation,
                    'tanggal' => Carbon::parse($mutation['tanggal'])->toIso8601String(),
                ])
                ->values(),
        ];
    }

    /**
     * @param  array{search?: ?string, q?: ?string, search_key?: string, kategori_id?: string|int|null, status?: ?string, lokasi_id?: string|int|null}  $filters
     */
    private function paginateFromStoks(UnitBisnis $unit, array $filters, string $scope, int $perPage): LengthAwarePaginator
    {
        $paginated = $this->buildStokListingQuery($unit, $filters, $scope)
            ->orderBy('barangs.nama')
            ->paginate($perPage)
            ->withQueryString();

        $presentedById = $this->presentStokCollection($unit, $paginated->getCollection(), $scope)
            ->keyBy(static fn (array $item): int => (int) $item['model']->id);

        return $paginated->through(
            static fn (Barang $barang): array => $presentedById->get((int) $barang->id)
        );
    }

    /**
     * @param  array{search?: ?string, q?: ?string, search_key?: string, kategori_id?: string|int|null, status?: ?string, lokasi_id?: string|int|null}  $filters
     */
    private function buildStokListingQuery(UnitBisnis $unit, array $filters, string $scope): Builder
    {
        $searchKey = $filters['search_key'] ?? 'search';
        $search = trim((string) ($filters[$searchKey] ?? ''));
        $kategoriId = $filters['kategori_id'] ?? null;
        $lokasiId = $filters['lokasi_id'] ?? null;
        $statusFilter = $filters['status'] ?? null;

        $query = Barang::query()
            ->where('barangs.is_aktif', true)
            ->leftJoin('stoks', function ($join) use ($unit): void {
                $join->on('stoks.barang_id', '=', 'barangs.id')
                    ->where('stoks.unit_bisnis_id', '=', $unit->id);
            })
            ->where(static function (Builder $q): void {
                $q->whereNull('stoks.id')
                    ->orWhere('stoks.is_aktif', true);
            })
            ->leftJoin('lokasi_penyimpanan as lok', 'lok.id', '=', 'stoks.lokasi_id')
            ->select([
                'barangs.*',
                'stoks.id as stok_row_id',
                'stoks.qty as stok_row_qty',
                'stoks.minimum_stok as stok_row_min',
                'stoks.hpp_terakhir as stok_row_hpp',
                'stoks.lokasi_id as stok_row_lokasi_id',
            ])
            ->with([
                'kategori:id,nama',
                'satuan:id,nama',
            ]);

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))->applyTextSearchColumns(
                $query,
                $search,
                ['barangs.kode', 'barangs.nama', 'lok.kode', 'lok.nama'],
            );
        }

        if (! empty($kategoriId)) {
            $query->where('barangs.kategori_id', (int) $kategoriId);
        }

        if ($lokasiId === 'none') {
            $query->whereNull('stoks.lokasi_id');
        } elseif (! empty($lokasiId)) {
            $query->where('stoks.lokasi_id', (int) $lokasiId);
        }

        match ($statusFilter) {
            'kritis' => $query->whereRaw('COALESCE(stoks.qty, 0) <= 0'),
            'warning' => $query->whereRaw('COALESCE(stoks.qty, 0) > 0 AND COALESCE(stoks.qty, 0) <= COALESCE(stoks.minimum_stok, barangs.minimum_stok)'),
            'aman' => $query->whereRaw('COALESCE(stoks.qty, 0) > COALESCE(stoks.minimum_stok, barangs.minimum_stok)'),
            'critical' => $query->whereRaw('COALESCE(stoks.qty, 0) <= COALESCE(stoks.minimum_stok, barangs.minimum_stok)'),
            default => null,
        };

        return $query;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Barang>  $collection
     * @return Collection<int, array<string, mixed>>
     */
    private function presentStokCollection(UnitBisnis $unit, Collection $collection, string $scope): Collection
    {
        $visibleBarangIds = $collection->pluck('id')->filter()->values();
        $missingStokBarangIds = $collection
            ->filter(static fn (Barang $barang): bool => $barang->getAttribute('stok_row_id') === null)
            ->pluck('id')
            ->filter()
            ->values();

        $lokasiIds = $collection->pluck('stok_row_lokasi_id')->filter()->unique()->values();
        $lokasiById = $lokasiIds->isEmpty()
            ? collect()
            : LokasiPenyimpanan::query()
                ->whereIn('id', $lokasiIds)
                ->get(['id', 'unit_bisnis_id', 'kode', 'nama'])
                ->keyBy('id');

        $movementTotals = $visibleBarangIds->isEmpty()
            ? collect()
            : DB::table('mutasi_stoks')
                ->where('unit_bisnis_id', $unit->id)
                ->whereIn('barang_id', $visibleBarangIds)
                ->select('barang_id')
                ->selectRaw('COALESCE(SUM(CASE WHEN jenis_mutasi = ? THEN qty_perubahan ELSE 0 END), 0) AS awal', [MutasiStok::JENIS_STOK_AWAL])
                ->selectRaw('COALESCE(SUM(CASE WHEN qty_perubahan > 0 THEN qty_perubahan ELSE 0 END), 0) AS masuk')
                ->selectRaw('COALESCE(SUM(CASE WHEN qty_perubahan < 0 THEN ABS(qty_perubahan) ELSE 0 END), 0) AS keluar')
                ->groupBy('barang_id')
                ->get()
                ->keyBy('barang_id');

        $legacyTotals = $missingStokBarangIds->isEmpty()
            ? null
            : $this->totals($missingStokBarangIds, $scope);

        return $collection->map(static function (Barang $barang) use ($movementTotals, $lokasiById, $legacyTotals): array {
            $hasStokRow = $barang->getAttribute('stok_row_id') !== null;
            $agg = $movementTotals->get($barang->id);

            if ($hasStokRow) {
                $stokAktual = max(0.0, (float) $barang->getAttribute('stok_row_qty'));
                $minimumStok = (float) ($barang->getAttribute('stok_row_min') ?? $barang->minimum_stok ?? 0);
                $hppRow = (float) ($barang->getAttribute('stok_row_hpp') ?? 0);
                $totalMasuk = (float) ($agg->masuk ?? $stokAktual);
                $totalKeluar = (float) ($agg->keluar ?? 0);
                $totalStokAwal = (float) ($agg->awal ?? 0);
            } else {
                $awal = (float) ($legacyTotals['awal'][$barang->id] ?? 0);
                $masuk = (float) ($legacyTotals['masuk'][$barang->id] ?? 0);
                $keluar = (float) ($legacyTotals['keluar'][$barang->id] ?? 0);
                $stokAktual = max(0.0, $awal + $masuk - $keluar);
                $minimumStok = (float) ($barang->minimum_stok ?? 0);
                $hppRow = 0.0;
                $totalMasuk = $awal + $masuk;
                $totalKeluar = $keluar;
                $totalStokAwal = $awal;
            }

            $lokasiId = $barang->getAttribute('stok_row_lokasi_id');
            $lokasi = $lokasiId ? $lokasiById->get((int) $lokasiId) : null;

            [$statusText, $badge] = match (true) {
                $stokAktual <= 0 => ['Habis', 'badge-critical'],
                $stokAktual <= $minimumStok => ['Menipis', 'badge-warning'],
                default => ['Aman', 'badge-success'],
            };

            $hppTerakhir = $hppRow > 0 ? $hppRow : (float) ($barang->harga_satuan ?? 0);

            return [
                'model' => $barang,
                'stok' => null,
                'lokasi' => $lokasi,
                'stok_aktual' => $stokAktual,
                'total_masuk' => $totalMasuk,
                'total_keluar' => $totalKeluar,
                'total_stok_awal' => $totalStokAwal,
                'hpp_terakhir' => $hppTerakhir,
                'nilai_persediaan' => round($stokAktual * $hppTerakhir, 2),
                'minimum_stok' => (int) $minimumStok,
                'status_text' => $statusText,
                'badge' => $badge,
            ];
        })->values();
    }

    /**
     * @param  array{search?: ?string, q?: ?string, search_key?: string, kategori_id?: string|int|null, status?: ?string}  $filters
     */
    private function paginateLegacyBarangs(array $filters, string $scope, int $perPage): LengthAwarePaginator
    {
        $query = $this->listingQuery($filters, $scope);
        $statusFilter = $filters['status'] ?? null;

        if (in_array($statusFilter, ['aman', 'warning', 'kritis', 'critical'], true)) {
            $allBarangs = (clone $query)->orderBy('nama')->get(['id', 'minimum_stok']);
            $stokTotals = $this->totals($allBarangs->modelKeys(), $scope);
            $filteredIds = $allBarangs
                ->filter(fn (Barang $barang): bool => $this->matchesStatus(
                    $this->presentStockItem($barang, $stokTotals),
                    $statusFilter,
                ))
                ->modelKeys();
            $currentPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
            $pageIds = collect($filteredIds)->forPage($currentPage, $perPage)->values();
            $pageBarangs = $pageIds->isEmpty()
                ? collect()
                : (clone $query)
                    ->with(['kategori:id,nama', 'satuan:id,nama'])
                    ->whereKey($pageIds)
                    ->get()
                    ->keyBy('id');
            $pageItems = $pageIds
                ->map(fn (int|string $id): ?array => ($barang = $pageBarangs->get($id)) instanceof Barang
                    ? $this->presentStockItem($barang, $stokTotals)
                    : null)
                ->filter()
                ->values();

            $barangs = new \Illuminate\Pagination\LengthAwarePaginator(
                $pageItems,
                count($filteredIds),
                $perPage,
                $currentPage,
                ['path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath()]
            );
            $barangs->withQueryString();

            return $barangs;
        }

        $barangsRaw = $query->with(['kategori', 'satuan'])->orderBy('nama')->paginate($perPage)->withQueryString();
        $stokTotals = $this->totals($barangsRaw->getCollection()->pluck('id'), $scope);

        return $barangsRaw->through(
            fn (Barang $barang): array => $this->presentStockItem($barang, $stokTotals)
        );
    }

    private function inferScopeForUnitId(?int $unitBisnisId): string
    {
        if ($unitBisnisId === null) {
            return 'unit_bisnis';
        }

        $unitName = strtolower((string) UnitBisnis::query()->whereKey($unitBisnisId)->value('nama'));

        return str_contains($unitName, 'store') ? 'store' : 'unit_bisnis';
    }

    private function resolveUnit(string $scope, ?int $unitBisnisId = null): ?UnitBisnis
    {
        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))
            ->resolve(null, $scope, $unitBisnisId);
    }

    /**
     * Load active warehouse & master catalog items for instant 0ms import autocomplete.
     *
     * @return array<int, array{
     *     kode_barang: string,
     *     nama_barang: string,
     *     kategori: string,
     *     satuan: string,
     *     satuan_nama: string,
     *     source: string,
     *     stok_awal_exists: bool
     * }>
     */
    public function getImportCatalogItems(string $scope = 'store'): array
    {
        return Cache::remember(
            "import_catalog:{$scope}",
            120,
            fn (): array => $this->importService()->getCatalogSnapshot($scope),
        );
    }

    /**
     * Search active warehouse & master catalog items for import autocomplete using vector search.
     *
     * @return array<int, array{
     *     kode_barang: string,
     *     nama_barang: string,
     *     kategori: string,
     *     satuan: string,
     *     satuan_nama: string,
     *     source: string,
     *     stok_awal_exists: bool
     * }>
     */
    public function searchImportCatalog(string $scope, string $search, ?string $field = null, int $limit = 8): array
    {
        return $this->importService()->searchCatalog($scope, $search, $field, $limit);
    }

    /**
     * @return list<array<string, string>>
     */
    public function readStoreImportExcelRows(UploadedFile $file): array
    {
        return $this->importService()->readStoreExcelRows($file);
    }

    /**
     * @return list<array<string, string>>
     */
    public function readUnitImportExcelRows(UploadedFile $file): array
    {
        return $this->importService()->readUnitExcelRows($file);
    }

    /**
     * @return array{rows: list<array<string, string>>}
     */
    public function parseImportExcelRows(UploadedFile $file): array
    {
        return $this->importService()->parseExcelRows($file);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array{total:int, ok:int, duplicate:int, skip:int, error:int, new_barang:int}
     * }
     */
    public function analyzeImportRows(array $rows, string $scope = 'store'): array
    {
        return $this->importService()->analyzeImportRows($rows, $scope);
    }

    /**
     * @return Collection<int, Barang>
     */
    public function getAvailableBarangsForInitialStock(string $scope = 'store', ?int $unitBisnisId = null): Collection
    {
        return Barang::query()
            ->where('is_aktif', true)
            ->with(['satuan:id,nama,kode', 'kategori:id,nama'])
            ->when(
                $unitBisnisId !== null,
                fn (Builder $q) => $q->with([
                    'stoks' => fn ($sq) => $sq->where('unit_bisnis_id', $unitBisnisId)->select(['id', 'unit_bisnis_id', 'barang_id', 'lokasi_id', 'qty', 'minimum_stok', 'hpp_terakhir']),
                ])
            )
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok', 'harga_satuan', 'scope']);
    }

    /**
     * Process validated import rows in a transaction. Intended to be called by a queue job.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{success_count:int, created_count:int, skipped_count:int, error_rows:array<int, array<string, mixed>>}
     */
    public function importRows(array $rows, string $scope, int $userId, string $tanggalAcuan, ?string $catatanUmum = null, ?int $unitBisnisId = null): array
    {
        return $this->importService()->importRows($rows, $scope, $userId, $tanggalAcuan, $catatanUmum, $unitBisnisId);
    }
}
