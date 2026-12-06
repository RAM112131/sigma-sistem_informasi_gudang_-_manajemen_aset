<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\AnalyzeStoreStockImportRequest;
use App\Http\Requests\Store\FilterStokStoreRequest;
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
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StokStoreController extends Controller
{
    public function __construct(
        private readonly StokService $stokService,
        private readonly StockLedgerService $stockLedgerService,
        private readonly LokasiPenyimpananService $lokasiService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(FilterStokStoreRequest $request): View
    {
        $filters = $request->validated();
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');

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
        $unassignedRackCount = $storeUnit instanceof UnitBisnis
            ? $this->stokService->getUnassignedRackCount($storeUnit->id)
            : 0;

        return view('store.stok.index', [
            ...$listingData,
            'search' => $search,
            'kategoriId' => $kategoriId,
            'lokasiId' => $lokasiId,
            'statusFilter' => $statusFilter,
            'activeTab' => $activeTab,
            'lokasiAllList' => $lokasiAllList,
            'unassignedRackCount' => $unassignedRackCount,
            'stockSummary' => $this->stokService->getStockSummary('store', $storeUnit?->id),
            'initialStockBarangs' => $this->stokService->getAvailableBarangsForInitialStock('store', $storeUnit?->id),
        ]);
    }

    public function storeInitialStock(StoreInitialStoreStockRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis Store tidak ditemukan.');

        $validated = $request->validated();
        $barang = Barang::query()
            ->whereKey((int) $validated['barang_id'])
            ->where('scope', 'store')
            ->firstOrFail();

        $this->stockLedgerService->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: (float) $validated['qty'],
            hargaAwal: (float) ($validated['harga_awal'] ?? 0),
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

        $unit = $this->unitResolver->resolve($user, 'store');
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
            ->with('success', "Lokasi rak untuk '{$barang->nama}' berhasil diperbarui.");
    }

    /**
     * Download CSV template for Import Data Awal.
     */
    public function downloadImportTemplate(): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="template_import_stok_awal_store.csv"',
        ];

        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['kode_barang', 'nama_barang', 'kategori', 'satuan', 'qty', 'harga_satuan', 'minimum_stok', 'lokasi', 'catatan']);
            fputcsv($handle, ['STR-001', 'Kardus Box Store 30x20', 'Kemasan Store', 'pcs', '250', '5000', '20', 'RAK-B', 'Stok fisik opname awal']);
            fputcsv($handle, ['STR-002', 'Plastik HD Bening Roll', 'Kemasan Store', 'roll', '40', '18000', '10', 'RAK-B', 'Stok fisik opname awal']);
            fclose($handle);
        }, 200, $headers);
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
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');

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
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');

        return response()->json($this->stokService->getStockCardData($barang, 'store', $unit?->id));
    }
}
