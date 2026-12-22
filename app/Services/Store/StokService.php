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

    public function getListingData(array $filters, string $scope = 'store', int $perPage = 15, ?int $unitBisnisId = null): array
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        $barangs = $unit instanceof UnitBisnis
            ? $this->paginateFromStoks($unit, $filters, $scope, $perPage)
            : $this->paginateLegacyBarangs($filters, $scope, $perPage, $unitBisnisId);

        $kategoris = Cache::remember(
            'ref:kategoris:active',
            300,
            static fn (): array => KategoriBarang::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_kategori', 'nama'])
                ->map(static fn (KategoriBarang $item): array => $item->getAttributes())
                ->all(),
        );
        $satuans = Cache::remember(
            'ref:satuans:active',
            300,
            static fn (): array => Satuan::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_satuan', 'nama', 'nama_panjang'])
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

    public function getStockSummary(string $scope = 'store', ?int $unitBisnisId = null): array
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        $cacheKey = $unit instanceof UnitBisnis ? "stock_summary:{$scope}:{$unit->id}" : "stock_summary:{$scope}";

        return Cache::remember($cacheKey, 30, function () use ($scope, $unit): array {
            if ($unit instanceof UnitBisnis) {
                $row = DB::table('barangs')
                    ->join('stoks', function ($join) use ($unit): void {
                        $join->on('stoks.barang_id', '=', 'barangs.id')
                            ->where('stoks.unit_bisnis_id', '=', $unit->id);
                    })
                    ->whereNull('barangs.deleted_at')
                    ->where('barangs.is_aktif', true)
                    ->where('stoks.is_aktif', true)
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

            if ($scope === 'store' && ! $unit instanceof UnitBisnis) {
                return ['total_barang' => 0, 'stok_menipis' => 0, 'stok_habis' => 0];
            }

            $barangs = Barang::query()
                ->where('is_aktif', true)
                ->get(['id', 'minimum_stok']);

            if ($barangs->isEmpty()) {
                return ['total_barang' => 0, 'stok_menipis' => 0, 'stok_habis' => 0];
            }

            $totals = $this->totals($barangs->modelKeys(), $scope, null, $unit instanceof UnitBisnis ? $unit->id : null);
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
                ->get(['id_kategori', 'nama']),
            'satuanList' => Satuan::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_satuan', 'nama', 'nama_panjang']),
            'lokasiList' => $unit instanceof UnitBisnis
                ? LokasiPenyimpanan::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('is_aktif', true)
                    ->orderBy('kode')
                    ->get(['id', 'unit_bisnis_id', 'kode', 'nama'])
                : collect(),
        ];
    }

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
            : (float) ($existingStok?->hpp_terakhir ?? 0);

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

            if ($unit instanceof UnitBisnis && $this->masterBarangService->hasOperationalTransactions([(int) $barang->id], (int) $unit->id)) {
                $blockers[] = 'masih memiliki stok atau riwayat transaksi di unit ini sehingga akses tidak dapat dicabut';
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

        $stokTotals = $this->totals($barangs->modelKeys(), $scope, null, $unitBisnisId);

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
            'hpp_terakhir' => 0.0,
            'nilai_persediaan' => 0.0,
            'status_text' => $statusText,
            'badge' => $badge,
        ];
    }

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

    public function analyzeImportFile(
        UploadedFile $file,
        int $sheetIndex,
        int $headingRow,
        array $mapping,
        string $scope = 'store',
        ?int $unitBisnisId = null,
    ): array {
        return $this->importService()->analyzeImportFile($file, $sheetIndex, $headingRow, $mapping, $scope, $unitBisnisId);
    }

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
        Cache::forget("import_catalog:{$scope}");
        if ($unitBisnisId !== null) {
            Cache::forget("stock_summary:{$scope}:{$unitBisnisId}");
            Cache::forget("import_catalog:{$scope}:{$unitBisnisId}");
        }
        Cache::forget("dashboard_store_{$scope}");
        Cache::forget('dashboard_store');
        if ($unitBisnisId !== null) {
            Cache::forget("dashboard_store_summary:{$unitBisnisId}");
        }
    }

    private function importService(): StockImportService
    {
        return $this->stockImportService ?? new StockImportService($this->masterBarangService);
    }

    public function totals(
        Collection|array $barangIds,
        string $scope = 'store',
        ?Carbon $cutoff = null,
        ?int $unitBisnisId = null,
    ): array {
        $ids = collect($barangIds)->filter()->values();
        $cutoffAt = $cutoff?->copy()->endOfDay();

        if ($ids->isEmpty() || ($scope === 'store' && $unitBisnisId === null)) {
            return ['awal' => collect(), 'masuk' => collect(), 'keluar' => collect()];
        }

        $sources = [
            DB::table('mutasi_stoks')
                ->join('unit_bisnis AS initial_units', 'initial_units.id', '=', 'mutasi_stoks.unit_bisnis_id')
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->whereIn('barang_id', $ids)
                ->when(
                    $scope === 'store',
                    static fn (QueryBuilder $query): QueryBuilder => $query->where('mutasi_stoks.unit_bisnis_id', $unitBisnisId),
                    static fn (QueryBuilder $query): QueryBuilder => $query
                        ->whereRaw("LOWER(initial_units.nama) NOT LIKE '%store%'")
                        ->when(
                            $unitBisnisId !== null,
                            static fn (QueryBuilder $inner): QueryBuilder => $inner->where('mutasi_stoks.unit_bisnis_id', $unitBisnisId),
                        ),
                )
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('tanggal', '<=', $cutoffAt->toDateString()))
                ->select('mutasi_stoks.barang_id')
                ->selectRaw('SUM(mutasi_stoks.qty_perubahan) AS awal, CAST(NULL AS NUMERIC) AS masuk, CAST(NULL AS NUMERIC) AS keluar')
                ->groupBy('mutasi_stoks.barang_id'),
        ];

        if ($scope === 'store') {
            $sources[] = DB::table('detail_penerimaans AS details')
                ->join('penerimaans AS headers', 'headers.id', '=', 'details.penerimaan_id')
                ->where('headers.unit_bisnis_id', $unitBisnisId)
                ->where('headers.status', 'posted')
                ->whereIn('details.barang_id', $ids)
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.tanggal_penerimaan', '<=', $cutoffAt->toDateString()))
                ->select('details.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, SUM(details.qty_real) AS masuk, CAST(NULL AS NUMERIC) AS keluar')
                ->groupBy('details.barang_id');
            $sources[] = DB::table('detail_transfer_stoks AS dts')
                ->join('transfer_stoks AS ts', 'ts.id', '=', 'dts.transfer_stok_id')
                ->where('ts.unit_asal_id', $unitBisnisId)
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
                ->when(
                    $unitBisnisId !== null,
                    static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.unit_bisnis_id', $unitBisnisId),
                )
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.tanggal_penerimaan', '<=', $cutoffAt->toDateString()))
                ->select('details.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, SUM(details.qty_real) AS masuk, CAST(NULL AS NUMERIC) AS keluar')
                ->groupBy('details.barang_id');
            $sources[] = DB::table('detail_pengeluarans AS details')
                ->join('pengeluarans AS headers', 'headers.id', '=', 'details.pengeluaran_id')
                ->where('headers.status', 'posted')
                ->whereIn('details.barang_id', $ids)
                ->when(
                    $unitBisnisId !== null,
                    static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.unit_bisnis_id', $unitBisnisId),
                )
                ->when($cutoffAt, static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.tanggal_pengeluaran', '<=', $cutoffAt->toDateString()))
                ->select('details.barang_id')
                ->selectRaw('CAST(NULL AS NUMERIC) AS awal, CAST(NULL AS NUMERIC) AS masuk, SUM(details.qty) AS keluar')
                ->groupBy('details.barang_id');
            $sources[] = DB::table('detail_stok_opname AS details')
                ->join('stok_opnames AS headers', 'headers.id', '=', 'details.stok_opname_id')
                ->whereIn('headers.status', ['disetujui', 'selesai'])
                ->whereIn('details.barang_id', $ids)
                ->when(
                    $unitBisnisId !== null,
                    static fn (QueryBuilder $query): QueryBuilder => $query->where('headers.unit_bisnis_id', $unitBisnisId),
                )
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

    public function saldo(Barang $barang, ?string $scope = null, ?int $unitBisnisId = null): array
    {
        $resolvedScope = $scope ?? $this->inferScopeForUnitId($unitBisnisId);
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

        $totals = $this->totals([$barang->id], $resolvedScope, null, $unit?->id);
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

    public function mutations(Barang $barang, ?string $scope = null, ?int $unitBisnisId = null): Collection
    {
        $resolvedScope = $scope ?? $this->inferScopeForUnitId($unitBisnisId);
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
                    'nilai_mutasi',
                    'saldo_nilai_setelah',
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
                        'nilai_mutasi' => (float) $mutasi->nilai_mutasi,
                        'saldo_nilai_setelah' => (float) $mutasi->saldo_nilai_setelah,
                        'petugas' => $mutasi->creator?->name ?? 'Sistem',
                    ];
                })->values();
            }
        }

        $initial = collect();

        if ($resolvedScope === 'store' && $unit instanceof UnitBisnis) {
            $details = DetailPenerimaan::query()
                ->with(['penerimaan:id,unit_bisnis_id,supplier_id,dicatat_oleh,tanggal_penerimaan,nomor_penerimaan', 'penerimaan.supplier:id_supplier,nama', 'penerimaan.pencatat:id,name'])
                ->where('barang_id', $barang->id)
                ->whereHas('penerimaan', static fn (Builder $q): Builder => $q
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('status', 'posted'))
                ->get(['id', 'penerimaan_id', 'qty_real', 'cost', 'total_netto'])
                ->map(fn (DetailPenerimaan $detail) => [
                    'tanggal' => $detail->penerimaan->tanggal_penerimaan,
                    'jenis' => 'BARANG MASUK',
                    'badge' => 'badge-success',
                    'ref' => $detail->penerimaan->nomor_penerimaan,
                    'pihak' => $detail->penerimaan->supplier?->nama ?? 'Supplier',
                    'masuk' => (float) $detail->qty_real,
                    'keluar' => 0.0,
                    'harga_satuan' => (float) ($detail->cost ?? 0),
                    'nilai_mutasi' => (float) ($detail->total_netto ?? 0),
                    'petugas' => $detail->penerimaan->pencatat?->name ?? 'Admin Store',
                ]);

            $transfers = DetailTransferStok::query()
                ->with(['transferStok:id,nomor_sj,supir_pengantar,dikirim_at,tanggal,created_at,unit_tujuan_id', 'transferStok.unitTujuan:id,nama'])
                ->where('barang_id', $barang->id)
                ->whereHas('transferStok', static fn (Builder $q): Builder => $q
                    ->where('unit_asal_id', $unit->id)
                    ->whereIn('status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima']))
                ->get(['id', 'transfer_stok_id', 'qty_dikirim', 'hpp_asal_snapshot'])
                ->map(fn (DetailTransferStok $detail) => [
                    'tanggal' => $detail->transferStok->dikirim_at ?? $detail->transferStok->tanggal ?? $detail->transferStok->created_at,
                    'jenis' => 'BARANG KELUAR',
                    'badge' => 'badge-critical',
                    'ref' => $detail->transferStok->nomor_sj,
                    'pihak' => $detail->transferStok->unitTujuan?->nama ?? 'Unit Bisnis',
                    'masuk' => 0.0,
                    'keluar' => (float) $detail->qty_dikirim,
                    'harga_satuan' => (float) ($detail->hpp_asal_snapshot ?? 0),
                    'nilai_mutasi' => round((float) $detail->qty_dikirim * (float) ($detail->hpp_asal_snapshot ?? 0), 4),
                    'petugas' => $detail->transferStok->supir_pengantar ?? 'Driver Armada',
                ]);

            $merged = $initial->merge($details)->merge($transfers);
        } elseif ($unit instanceof UnitBisnis) {
            $transfersIn = DetailTransferStok::query()
                ->with(['transferStok:id,nomor_sj,status,supir_pengantar,diterima_at,dikirim_at,tanggal,created_at'])
                ->where('barang_id', $barang->id)
                ->whereHas('transferStok', static fn (Builder $q): Builder => $q
                    ->where('unit_tujuan_id', $unit->id)
                    ->whereIn('status', ['DIKIRIM', 'DITERIMA', 'dikirim', 'diterima']))
                ->get(['id', 'transfer_stok_id', 'qty_dikirim', 'qty_diterima', 'hpp_asal_snapshot'])
                ->map(fn (DetailTransferStok $detail) => [
                    'tanggal' => $detail->transferStok->diterima_at ?? $detail->transferStok->dikirim_at ?? $detail->transferStok->tanggal ?? $detail->transferStok->created_at,
                    'jenis' => 'KIRIMAN DARI STORE',
                    'badge' => 'badge-success',
                    'ref' => $detail->transferStok->nomor_sj,
                    'pihak' => 'Gudang Store',
                    'masuk' => (float) ($detail->qty_diterima > 0 ? $detail->qty_diterima : $detail->qty_dikirim),
                    'keluar' => 0.0,
                    'harga_satuan' => (float) ($detail->hpp_asal_snapshot ?? 0),
                    'nilai_mutasi' => round((float) ($detail->qty_diterima > 0 ? $detail->qty_diterima : $detail->qty_dikirim) * (float) ($detail->hpp_asal_snapshot ?? 0), 4),
                    'petugas' => $detail->transferStok->supir_pengantar ?? 'Driver Ekspedisi',
                ]);

            $opnameAdjustments = DetailStokOpname::query()
                ->with(['stokOpname:id,nomor_opname,posted_by,periode,tanggal_opname', 'stokOpname.postedBy:id,name'])
                ->where('barang_id', $barang->id)
                ->whereHas('stokOpname', static fn (Builder $query): Builder => $query
                    ->where('unit_bisnis_id', $unit->id)
                    ->whereIn('status', ['disetujui', 'selesai']))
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
        } else {
            $merged = $initial;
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
        $hargaPerUnit = (float) ($stok?->hpp_terakhir ?? 0);
        $nilaiPersediaan = $stok instanceof Stok && (float) $stok->nilai_persediaan > 0
            ? (float) $stok->nilai_persediaan
            : round((float) ($stok?->qty ?? 0) * $hargaPerUnit, 2);

        return [
            'barang' => [
                'nama' => $barang->nama,
                'kode' => $barang->kode,
                'kategori' => $barang->kategori?->nama ?? 'Umum',
                'satuan' => $barang->satuan?->nama ?? '—',
                'minimum_stok' => (int) ($stok?->minimum_stok ?? $barang->minimum_stok),
                'harga_satuan' => $hargaPerUnit,
                'nilai_persediaan' => $nilaiPersediaan,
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

    private function buildStokListingQuery(UnitBisnis $unit, array $filters, string $scope): Builder
    {
        $searchKey = $filters['search_key'] ?? 'search';
        $search = trim((string) ($filters[$searchKey] ?? ''));
        $kategoriId = $filters['kategori_id'] ?? null;
        $lokasiId = $filters['lokasi_id'] ?? null;
        $statusFilter = $filters['status'] ?? null;

        $query = Barang::query()
            ->where('barangs.is_aktif', true)
            ->join('stoks', function ($join) use ($unit): void {
                $join->on('stoks.barang_id', '=', 'barangs.id')
                    ->where('stoks.unit_bisnis_id', '=', $unit->id)
                    ->where('stoks.is_aktif', true);
            })
            ->leftJoin('lokasi_penyimpanan as lok', 'lok.id', '=', 'stoks.lokasi_id')
            ->select([
                'barangs.*',
                'stoks.id as stok_row_id',
                'stoks.qty as stok_row_qty',
                'stoks.nilai_persediaan as stok_row_nilai',
                'stoks.minimum_stok as stok_row_min',
                'stoks.hpp_terakhir as stok_row_hpp',
                'stoks.lokasi_id as stok_row_lokasi_id',
            ])
            ->with([
                'kategori:id_kategori,nama',
                'satuan:id_satuan,nama',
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
            : $this->totals($missingStokBarangIds, $scope, null, $unit->id);

        return $collection->map(static function (Barang $barang) use ($movementTotals, $lokasiById, $legacyTotals): array {
            $hasStokRow = $barang->getAttribute('stok_row_id') !== null;
            $agg = $movementTotals->get($barang->id);

            if ($hasStokRow) {
                $stokAktual = max(0.0, (float) $barang->getAttribute('stok_row_qty'));
                $minimumStok = (float) ($barang->getAttribute('stok_row_min') ?? $barang->minimum_stok ?? 0);
                $hppRow = (float) ($barang->getAttribute('stok_row_hpp') ?? 0);
                $nilaiRow = $barang->getAttribute('stok_row_nilai');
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
                $nilaiRow = null;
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

            $hppTerakhir = $hppRow > 0 ? $hppRow : 0.0;
            $nilaiPersediaan = $nilaiRow !== null && (float) $nilaiRow > 0
                ? (float) $nilaiRow
                : round($stokAktual * $hppTerakhir, 2);

            return [
                'model' => $barang,
                'stok' => null,
                'lokasi' => $lokasi,
                'stok_aktual' => $stokAktual,
                'total_masuk' => $totalMasuk,
                'total_keluar' => $totalKeluar,
                'total_stok_awal' => $totalStokAwal,
                'hpp_terakhir' => $hppTerakhir,
                'nilai_persediaan' => $nilaiPersediaan,
                'minimum_stok' => (int) $minimumStok,
                'status_text' => $statusText,
                'badge' => $badge,
            ];
        })->values();
    }

    private function paginateLegacyBarangs(array $filters, string $scope, int $perPage, ?int $unitBisnisId = null): LengthAwarePaginator
    {
        $query = $this->listingQuery($filters, $scope);
        $statusFilter = $filters['status'] ?? null;

        if (in_array($statusFilter, ['aman', 'warning', 'kritis', 'critical'], true)) {
            $allBarangs = (clone $query)->orderBy('nama')->get(['id', 'minimum_stok']);
            $stokTotals = $this->totals($allBarangs->modelKeys(), $scope, null, $unitBisnisId);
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
                    ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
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
        $stokTotals = $this->totals($barangsRaw->getCollection()->pluck('id'), $scope, null, $unitBisnisId);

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
        if ($unitBisnisId === null) {
            return null;
        }

        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))
            ->resolve(null, $scope, $unitBisnisId);
    }

    public function getImportCatalogItems(string $scope = 'store', ?int $unitBisnisId = null): array
    {
        $cacheKey = $unitBisnisId !== null
            ? "import_catalog:{$scope}:{$unitBisnisId}"
            : "import_catalog:{$scope}";

        return Cache::remember(
            $cacheKey,
            120,
            fn (): array => $this->importService()->getCatalogSnapshot($scope, $unitBisnisId),
        );
    }

    public function searchImportCatalog(string $scope, string $search, ?string $field = null, int $limit = 8, ?int $unitBisnisId = null): array
    {
        return $this->importService()->searchCatalog($scope, $search, $field, $limit, $unitBisnisId);
    }

    public function readStoreImportExcelRows(UploadedFile $file): array
    {
        return $this->importService()->readStoreExcelRows($file);
    }

    public function readUnitImportExcelRows(UploadedFile $file): array
    {
        return $this->importService()->readUnitExcelRows($file);
    }

    public function parseImportExcelRows(UploadedFile $file): array
    {
        return $this->importService()->parseExcelRows($file);
    }

    public function analyzeImportRows(array $rows, string $scope = 'store', ?int $unitBisnisId = null): array
    {
        return $this->importService()->analyzeImportRows($rows, $scope, $unitBisnisId);
    }

    public function getAvailableBarangsForInitialStock(string $scope = 'store', ?int $unitBisnisId = null): Collection
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        if (! $unit instanceof UnitBisnis) {
            return collect();
        }

        return Barang::query()
            ->where('is_aktif', true)
            ->whereHas('stoks', static fn (Builder $query): Builder => $query
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true))
            ->with([
                'satuan:id_satuan,nama',
                'kategori:id_kategori,nama',
                'stoks' => static fn ($query) => $query
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('is_aktif', true)
                    ->select(['id', 'unit_bisnis_id', 'barang_id', 'lokasi_id', 'qty', 'minimum_stok', 'hpp_terakhir', 'is_aktif']),
            ])
            ->orderBy('nama')
            ->get($scope === 'store'
                ? ['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok']
                : ['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'minimum_stok', 'harga_satuan']);
    }

    public function importRows(array $rows, string $scope, int $userId, string $tanggalAcuan, ?string $catatanUmum = null, ?int $unitBisnisId = null): array
    {
        return $this->importService()->importRows($rows, $scope, $userId, $tanggalAcuan, $catatanUmum, $unitBisnisId);
    }
}
