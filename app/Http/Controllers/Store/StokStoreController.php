<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Exports\Store\StoreStockTemplateExport;
use App\Http\Controllers\Controller;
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

        $isLiveFilter = $request->ajax() && ! $request->hasHeader('X-Turbo-Request-Id');

        $lokasiAllList = (! $isLiveFilter && $storeUnit instanceof UnitBisnis)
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
            'stockSummary' => $isLiveFilter ? [] : $this->stokService->getStockSummary('store', $storeUnit?->id),
            'initialStockBarangs' => $isLiveFilter ? collect() : $this->stokService->getAvailableBarangsForInitialStock('store', $storeUnit?->id),
        ]);
    }

    public function storeInitialStock(StoreInitialStoreStockRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis Store tidak ditemukan.');

        $validated = $request->validated();
        $barang = $this->stockLedgerService->findBarangForUnitInitialStock((int) $validated['barang_id'], $unit);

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
        abort_unless($barang->is_aktif, 404);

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
            hppTerakhir: array_key_exists('harga_satuan', $validated) && $validated['harga_satuan'] !== null
                ? (float) $validated['harga_satuan']
                : null,
        );

        return redirect()
            ->route('store.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "Parameter stok dan rak untuk '{$barang->nama}' berhasil diperbarui.");
    }

    public function downloadImportTemplate(): BinaryFileResponse
    {
        return Excel::download(
            new StoreStockTemplateExport,
            'template_import_stok_awal_store.xlsx',
        );
    }

    public function parseImportExcel(ImportStoreStockExcelRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $storeUnit = $this->unitResolver->resolve($request->user() instanceof User ? $request->user() : null, 'store');
        $rows = $this->stokService->readStoreImportExcelRows($file);
        $analysis = $this->stokService->analyzeImportRows($rows, 'store', $storeUnit?->id);

        return response()->json([
            ...$analysis,
            'file_name' => $file->getClientOriginalName(),
        ]);
    }

    public function analyzeImport(AnalyzeStoreStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $storeUnit = $this->unitResolver->resolve($request->user() instanceof User ? $request->user() : null, 'store');

        return response()->json(
            $this->stokService->analyzeImportRows(
                $validated['rows'],
                'store',
                $storeUnit?->id,
            )
        );
    }

    public function processImport(ProcessStoreStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');
        $analysis = $this->stokService->analyzeImportRows($validated['rows'], 'store', $storeUnit?->id);
        $hasBlockedRows = collect($analysis['rows'])->contains(
            static fn (array $row): bool => ! in_array($row['status'] ?? 'error', ['ok', 'new'], true)
        );

        if ($hasBlockedRows) {
            return response()->json([
                'message' => 'Masih ada baris dengan status Sudah ada atau Perlu diperbaiki. Perbaiki atau hapus baris tersebut sebelum menyimpan.',
                ...$analysis,
            ], 422);
        }

        $unit = $storeUnit;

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

    public function kartuStok(Request $request, Barang $barang): JsonResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');

        return response()->json($this->stokService->getStockCardData($barang, 'store', $unit?->id));
    }
}
