<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Exports\UnitBisnis\UnitStockImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\FilterUnitStockRequest;
use App\Http\Requests\UnitBisnis\RecordingGudangUmum\AnalyzeUnitStockImportRequest;
use App\Http\Requests\UnitBisnis\RecordingGudangUmum\ParseUnitStockExcelRequest;
use App\Http\Requests\UnitBisnis\RecordingGudangUmum\ProcessUnitStockImportRequest;
use App\Http\Requests\UnitBisnis\RecordingGudangUmum\SearchUnitStockImportRequest;
use App\Http\Requests\UnitBisnis\StoreInitialUnitStockRequest;
use App\Http\Requests\UnitBisnis\UpdateUnitStockRequest;
use App\Models\Barang;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\StokService;
use App\Services\UnitBisnis\DailyHppCalculationService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StokController extends Controller
{
    public function __construct(
        protected readonly StokService $stokService,
        private readonly StockLedgerService $stockLedgerService,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly DailyHppCalculationService $dailyHppService,
    ) {}

    public function index(FilterUnitStockRequest $request): View
    {
        $filters = $request->validated();
        $user = $request->user();
        $unit = $this->resolveActiveUnit($request);

        $search = trim($filters['search'] ?? '');
        $searchInputKey = 'search';
        if ($search === '') {
            $search = trim($filters['q'] ?? '');
            $searchInputKey = 'q';
        }
        $kategoriId = $filters['kategori_id'] ?? null;
        $statusFilter = $filters['status'] ?? null;
        $activeTab = $filters['tab'] ?? 'stok_saat_ini';

        $listingData = $this->stokService->getListingData([
            'search' => $filters['search'] ?? null,
            'q' => $filters['q'] ?? null,
            'search_key' => $searchInputKey,
            'kategori_id' => is_scalar($kategoriId) ? $kategoriId : null,
            'status' => is_string($statusFilter) ? $statusFilter : null,
        ], 'unit_bisnis', 15, $unit?->id);

        $isLiveFilter = $request->ajax() && ! $request->hasHeader('X-Turbo-Request-Id');

        return view('unit-bisnis.stok.index', [
            ...$listingData,
            'search' => $search,
            'kategoriId' => $kategoriId,
            'statusFilter' => $statusFilter,
            'activeTab' => $activeTab,
            'canViewValuation' => $this->canViewValuation($user instanceof User ? $user : null),
            'stockSummary' => $isLiveFilter ? [] : $this->stokService->getStockSummary('unit_bisnis', $unit?->id),
            'initialStockBarangs' => $isLiveFilter ? collect() : $this->stokService->getAvailableBarangsForInitialStock('unit_bisnis', $unit?->id),
        ]);
    }

    public function storeInitialStock(StoreInitialUnitStockRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->resolveActiveUnit($request);
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis tidak ditemukan.');

        $validated = $request->validated();
        $barang = $this->stockLedgerService->findBarangForUnitInitialStock((int) $validated['barang_id'], $unit);

        DB::transaction(function () use ($unit, $barang, $validated, $user): void {
            $tanggalAcuan = (string) $validated['tanggal_acuan'];

            $this->stockLedgerService->recordInitialStock(
                unit: $unit,
                barang: $barang,
                qty: (float) $validated['qty'],
                hargaAwal: (float) $validated['harga_awal'],
                tanggalAcuan: $tanggalAcuan,
                minimumStok: isset($validated['minimum_stok']) ? (float) $validated['minimum_stok'] : null,
                catatan: $validated['catatan'] ?? 'Input stok awal unit bisnis',
                userId: $user?->id,
                sumber: 'manual',
            );

            $this->dailyHppService->recalculateDailyBucket(
                $unit,
                (int) $barang->id,
                $tanggalAcuan,
                $user?->id,
            );
        });

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "Stok awal '{$barang->nama}' berhasil ditambahkan ke {$unit->nama}.");
    }

    public function edit(Request $request, Barang $barang): View
    {
        $this->authorizeStockMutation(
            $request,
            $barang,
            'admin_gu.stok.update',
        );

        $unit = $this->resolveActiveUnit($request);

        return view('unit-bisnis.stok.edit', $this->stokService->getEditPageData($barang, $unit?->id));
    }

    public function update(UpdateUnitStockRequest $request, Barang $barang): RedirectResponse
    {
        $this->authorizeStockMutation(
            $request,
            $barang,
            'admin_gu.stok.update',
        );

        $validated = $request->validated();
        $user = $request->user();
        $unit = $this->resolveActiveUnit($request);

        $this->stokService->updateUnitBarang($barang, $validated, $unit?->id, $user?->id);

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "Data barang {$barang->nama} berhasil diperbarui. Saldo fisik tidak berubah.");
    }

    public function destroy(Request $request, Barang $barang): RedirectResponse
    {
        $this->authorizeStockMutation(
            $request,
            $barang,
            'admin_gu.stok.delete',
        );

        $user = $request->user();
        $unit = $this->resolveActiveUnit($request);

        $this->stokService->deleteUnitBarang($barang, 'unit_bisnis', $unit?->id);

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "{$barang->nama} berhasil dihapus dari daftar stok. Riwayat transaksi tetap disimpan.");
    }

    public function downloadImportTemplate(): BinaryFileResponse
    {
        return Excel::download(new UnitStockImportTemplateExport, 'template_import_stok_awal_unit.xlsx');
    }

    public function parseImportExcel(ParseUnitStockExcelRequest $request): JsonResponse
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422, 'Pilih file Excel atau CSV yang valid.');

        $unit = $this->resolveActiveUnit($request);
        $rows = $this->stokService->readUnitImportExcelRows($file);
        $analysis = $this->stokService->analyzeImportRows($rows, 'unit_bisnis', $unit?->id);

        return response()->json([
            ...$analysis,
            'file_name' => $file->getClientOriginalName(),
        ]);
    }

    public function searchImportCatalog(SearchUnitStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $unit = $this->resolveActiveUnit($request);

        $items = $this->stokService->searchImportCatalog(
            'unit_bisnis',
            $validated['q'],
            $validated['field'] ?? null,
            8,
            $unit?->id,
        );

        return response()->json([
            'items' => $items,
        ]);
    }

    public function analyzeImport(AnalyzeUnitStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $unit = $this->resolveActiveUnit($request);

        return response()->json(
            $this->stokService->analyzeImportRows(
                $validated['rows'],
                'unit_bisnis',
                $unit?->id,
            )
        );
    }

    public function processImport(ProcessUnitStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $unit = $this->resolveActiveUnit($request);
        $analysis = $this->stokService->analyzeImportRows($validated['rows'], 'unit_bisnis', $unit?->id);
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

        $result = $this->stokService->importRowsInChunks(
            $validated['rows'],
            'unit_bisnis',
            (int) Auth::id(),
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
        $unit = $this->resolveActiveUnit($request);

        return response()->json($this->stokService->getStockCardData($barang, 'unit_bisnis', $unit?->id));
    }

    private function authorizeStockMutation(
        Request $request,
        Barang $barang,
        string $permission,
    ): void {
        $user = $request->user();
        $authorized = $user instanceof User && PermissionAccess::allows($user, $permission);

        abort_unless($authorized, 403);
        abort_unless($barang->is_aktif, 404);
    }

    private function resolveActiveUnit(Request $request): ?UnitBisnis
    {
        $user = $request->user();

        return $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
    }

    private function canViewValuation(?User $user): bool
    {
        return $user instanceof User && PermissionAccess::allows($user, [
            'admin_gu.stok.read',
            'admin_gu.stok.update',
            'admin_gu.laporan.read',
        ]);
    }
}
