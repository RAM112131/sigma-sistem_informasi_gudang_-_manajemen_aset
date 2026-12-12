<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Exports\Store\StoreStockTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetActiveUnitBisnis;
use App\Http\Requests\Store\AnalyzeStoreStockImportRequest;
use App\Http\Requests\Store\FilterStokStoreRequest;
use App\Http\Requests\Store\ImportStoreStockExcelRequest;
use App\Http\Requests\Store\ProcessStoreStockImportRequest;
use App\Http\Requests\Store\StoreInitialStoreStockRequest;
use App\Http\Requests\Store\UpdateStoreStokLokasiRequest;
use App\Models\Barang;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\LokasiPenyimpananService;
use App\Services\Store\StokService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StokStoreController extends Controller
{
    public function __construct(
        private readonly StokService $stokService,
        private readonly StockLedgerService $stockLedgerService,
        private readonly LokasiPenyimpananService $lokasiService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    private function activeUnitId(Request $request): ?int
    {
        $unit = $request->attributes->get('activeUnitBisnis');
        if ($unit instanceof UnitBisnis) {
            return $unit->id;
        }

        $session = $request->session()->get(SetActiveUnitBisnis::SESSION_KEY);

        return is_numeric($session) ? (int) $session : null;
    }

    public function index(FilterStokStoreRequest $request): View
    {
        $filters = $request->validated();
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store', $this->activeUnitId($request));

        $search = trim($filters['search'] ?? '');
        $searchInputKey = 'search';
        if ($search === '') {
            $search = trim($filters['q'] ?? '');
            $searchInputKey = 'q';
        }
        $kategoriId = $filters['kategori_id'] ?? null;
        $lokasiId = $filters['lokasi_id'] ?? null;
        $statusFilter = $filters['status'] ?? null;
        $activeTab = $filters['tab'] ?? 'stok_saat_ini';

        $listingData = $this->stokService->getListingData([
            'search' => $filters['search'] ?? null,
            'q' => $filters['q'] ?? null,
            'search_key' => $searchInputKey,
            'kategori_id' => is_scalar($kategoriId) ? $kategoriId : null,
            'lokasi_id' => is_scalar($lokasiId) ? $lokasiId : null,
            'status' => is_string($statusFilter) ? $statusFilter : null,
        ], 'store', 15, $storeUnit?->id);

        $lokasiAllList = $storeUnit instanceof UnitBisnis
            ? $this->lokasiService->listForUnit($storeUnit->id)
            : collect();

        return view('store.stok.index', [
            ...$listingData,
            'search' => $search,
            'kategoriId' => $kategoriId,
            'lokasiId' => $lokasiId,
            'statusFilter' => $statusFilter,
            'activeTab' => $activeTab,
            'lokasiAllList' => $lokasiAllList,
            'stockSummary' => $this->stokService->getStockSummary('store', $storeUnit?->id),
            'initialStockBarangs' => $this->stokService->getAvailableBarangsForInitialStock('store', $storeUnit?->id),
        ]);
    }

    public function storeInitialStock(StoreInitialStoreStockRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store', $this->activeUnitId($request));
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis Store tidak ditemukan.');

        $validated = $request->validated();
        $barang = $this->stockLedgerService->findScopedBarang((int) $validated['barang_id'], 'store');

        $this->stockLedgerService->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: (float) $validated['qty'],
            hargaAwal: 0.0,
            tanggalAcuan: (string) $validated['tanggal_acuan'],
            lokasiId: isset($validated['lokasi_id']) ? (int) $validated['lokasi_id'] : null,
            minimumStok: isset($validated['minimum_stok']) ? (float) $validated['minimum_stok'] : null,
            catatan: $validated['catatan'] ?? 'Input stok awal Store',
            userId: $user?->id,
            sumber: 'manual',
        );

        return redirect()
            ->route('store.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "Stok awal '{$barang->nama}' berhasil ditambahkan ke {$unit->nama}.");
    }

    public function updateLokasi(UpdateStoreStokLokasiRequest $request, Barang $barang): RedirectResponse
    {
        abort_unless(($barang->scope ?: 'store') === 'store', 404);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $unit = $this->unitResolver->resolve($user, 'store', $this->activeUnitId($request));
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis Store tidak ditemukan.');

        $validated = $request->validated();

        $this->stockLedgerService->updateStoreLocationAndMinimum(
            unit: $unit,
            barang: $barang,
            lokasiId: isset($validated['lokasi_id']) ? (int) $validated['lokasi_id'] : null,
            minimumStok: isset($validated['minimum_stok']) ? (float) $validated['minimum_stok'] : null,
            userId: (int) $user->id,
        );

        return redirect()
            ->route('store.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "Parameter stok dan rak untuk '{$barang->nama}' berhasil diperbarui.");
    }

    /**
     * Download Excel template for Import Stok Awal Store.
     */
    public function downloadImportTemplate(): BinaryFileResponse
    {
        return Excel::download(
            new StoreStockTemplateExport,
            'template_import_stok_awal_store.xlsx',
        );
    }

    /**
     * Parse uploaded Excel/CSV file via Laravel Excel and return analyzed grid rows.
     */
    public function parseImportExcel(ImportStoreStockExcelRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $rows = $this->stokService->readStoreImportExcelRows($file);
        $analysis = $this->stokService->analyzeImportRows($rows, 'store');

        return response()->json([
            ...$analysis,
            'file_name' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * Analyze the current grid rows without writing to the database.
     */
    public function analyzeImport(AnalyzeStoreStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json(
            $this->stokService->analyzeImportRows(
                $validated['rows'],
                'store',
            )
        );
    }

    /**
     * Process validated import rows directly into stoks + mutasi_stoks.
     */
    public function processImport(ProcessStoreStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $analysis = $this->stokService->analyzeImportRows($validated['rows'], 'store');
        $hasBlockedRows = collect($analysis['rows'])->contains(
            static fn (array $row): bool => ! in_array($row['status'] ?? 'error', ['ok', 'new'], true)
        );

        if ($hasBlockedRows) {
            return response()->json([
                'message' => 'Masih ada baris dengan status Sudah ada atau Perlu diperbaiki. Perbaiki atau hapus baris tersebut sebelum menyimpan.',
                ...$analysis,
            ], 422);
        }

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store', $this->activeUnitId($request));

        $result = $this->stokService->importRowsInChunks(
            $validated['rows'],
            'store',
            (int) ($user?->id ?? 0),
            $validated['tanggal_acuan'],
            $validated['catatan_umum'] ?? null,
            $unit?->id,
        );

        return response()->json([
            'success' => true,
            'queued' => false,
            ...$result,
        ]);
    }

    /**
     * Display Kartu Stok mutasi per barang.
     */
    public function kartuStok(Request $request, Barang $barang): JsonResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store', $this->activeUnitId($request));

        return response()->json($this->stokService->getStockCardData($barang, 'store', $unit?->id));
    }
}
