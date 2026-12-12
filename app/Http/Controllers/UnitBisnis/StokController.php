<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Exports\UnitBisnis\UnitStockImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetActiveUnitBisnis;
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
use App\Services\Store\LokasiPenyimpananService;
use App\Services\Store\StokService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StokController extends Controller
{
    public function __construct(
        protected readonly StokService $stokService,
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

    public function index(FilterUnitStockRequest $request): View
    {
        $filters = $request->validated();
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));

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
        ], 'unit_bisnis', 15, $unit?->id);

        $lokasiAllList = $unit instanceof UnitBisnis
            ? $this->lokasiService->listForUnit($unit->id)
            : collect();

        $stockEditSatuanList = $listingData['satuanList']->values();
        $canViewValuation = $user instanceof User && PermissionAccess::allows($user, [
            'admin_gu.stok.read',
            'admin_gu.stok.update',
            'admin_gu.laporan.read',
        ]);

        return view('unit-bisnis.stok.index', [
            ...$listingData,
            'search' => $search,
            'kategoriId' => $kategoriId,
            'lokasiId' => $lokasiId,
            'statusFilter' => $statusFilter,
            'activeTab' => $activeTab,
            'lokasiAllList' => $lokasiAllList,
            'canViewValuation' => $canViewValuation,
            'importCatalogItems' => $this->stokService->getImportCatalogItems('unit_bisnis'),
            'stockSummary' => $this->stokService->getStockSummary('unit_bisnis', $unit?->id),
            'stockEditSatuanList' => $stockEditSatuanList,
            'initialStockBarangs' => $this->stokService->getAvailableBarangsForInitialStock('unit_bisnis', $unit?->id),
        ]);
    }

    public function storeInitialStock(StoreInitialUnitStockRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis tidak ditemukan.');

        $validated = $request->validated();
        $barang = $this->stockLedgerService->findScopedBarang((int) $validated['barang_id'], 'unit_bisnis');

        $this->stockLedgerService->recordInitialStock(
            unit: $unit,
            barang: $barang,
            qty: (float) $validated['qty'],
            hargaAwal: (float) ($validated['harga_awal'] ?? 0),
            tanggalAcuan: (string) $validated['tanggal_acuan'],
            lokasiId: isset($validated['lokasi_id']) ? (int) $validated['lokasi_id'] : null,
            minimumStok: isset($validated['minimum_stok']) ? (float) $validated['minimum_stok'] : null,
            catatan: $validated['catatan'] ?? 'Input stok awal unit bisnis',
            userId: $user?->id,
            sumber: 'manual',
        );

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

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));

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
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));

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
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));

        $this->stokService->deleteUnitBarang($barang, 'unit_bisnis', $unit?->id);

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini'])
            ->with('success', "{$barang->nama} berhasil dihapus dari daftar stok. Riwayat transaksi tetap disimpan.");
    }

    public function downloadExport(FilterUnitStockRequest $request): StreamedResponse
    {
        $filters = $request->validated();
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));
        $canViewValuation = $user instanceof User && PermissionAccess::allows($user, [
            'admin_gu.stok.read',
            'admin_gu.stok.update',
            'admin_gu.laporan.read',
        ]);
        $searchInputKey = trim($filters['search'] ?? '') === '' ? 'q' : 'search';
        $rows = $this->stokService->getExportRows([
            ...$filters,
            'search_key' => $searchInputKey,
        ], 'unit_bisnis', $unit?->id);

        return response()->streamDownload(static function () use ($rows, $canViewValuation): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                throw new \RuntimeException('Tidak dapat membuka output ekspor stok.');
            }

            fwrite($handle, "\xEF\xBB\xBF");
            $headers = ['Kode Barang', 'Nama Barang', 'Kategori', 'Satuan', 'Lokasi / Rak', 'Saldo Fisik', 'Stok Minimum'];
            if ($canViewValuation) {
                $headers[] = 'HPP Saat Ini';
                $headers[] = 'Nilai Persediaan';
            }
            $headers[] = 'Status';
            fputcsv($handle, $headers);

            foreach ($rows as $item) {
                $barang = $item['model'];
                $lokasi = $item['lokasi'] ?? null;
                $values = [
                    $barang->kode,
                    $barang->nama,
                    $barang->kategori?->nama ?? 'Umum',
                    $barang->satuan?->nama ?? '-',
                    $lokasi ? $lokasi->nama : 'Belum ditentukan',
                    $item['stok_aktual'],
                    $item['minimum_stok'] ?? $barang->minimum_stok,
                ];
                if ($canViewValuation) {
                    $values[] = $item['hpp_terakhir'] ?? $barang->harga_satuan;
                    $values[] = $item['nilai_persediaan'] ?? 0;
                }
                $values[] = $item['status_text'];

                fputcsv($handle, array_map(
                    static fn (mixed $value): string|int|float|null => self::escapeCsvCell($value),
                    $values
                ));
            }

            fclose($handle);
        }, 'stok-unit-bisnis-'.now()->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Download Excel template for Import Data Awal Gudang Unit.
     */
    public function downloadImportTemplate(): BinaryFileResponse
    {
        return Excel::download(new UnitStockImportTemplateExport, 'template_import_stok_awal_unit.xlsx');
    }

    /**
     * Parse uploaded Excel/CSV file into analyzed grid rows for Import Data Awal.
     */
    public function parseImportExcel(ParseUnitStockExcelRequest $request): JsonResponse
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422, 'Pilih file Excel atau CSV yang valid.');

        $rows = $this->stokService->readUnitImportExcelRows($file);
        $analysis = $this->stokService->analyzeImportRows($rows, 'unit_bisnis');

        return response()->json([
            ...$analysis,
            'file_name' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * Search warehouse & master catalog items via vector search for import grid autocomplete.
     */
    public function searchImportCatalog(SearchUnitStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $items = $this->stokService->searchImportCatalog(
            'unit_bisnis',
            $validated['q'],
            $validated['field'] ?? null,
        );

        return response()->json([
            'items' => $items,
        ]);
    }

    /**
     * Analyze uploaded rows before inserting.
     */
    public function analyzeImport(AnalyzeUnitStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json(
            $this->stokService->analyzeImportRows(
                $validated['rows'],
                'unit_bisnis',
            )
        );
    }

    /**
     * Import validated rows into database.
     */
    public function processImport(ProcessUnitStockImportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $analysis = $this->stokService->analyzeImportRows($validated['rows'], 'unit_bisnis');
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
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));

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

    /**
     * Display Kartu Stok mutasi chronological for this item.
     */
    public function kartuStok(Request $request, Barang $barang): JsonResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis', $this->activeUnitId($request));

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
        abort_unless(
            ($barang->scope ?: 'store') === 'unit_bisnis' && $barang->is_aktif,
            404,
        );
    }

    private static function escapeCsvCell(mixed $value): string|int|float|null
    {
        if (! is_string($value) || preg_match('/^\s*[=+\-@]/u', $value) !== 1) {
            return $value;
        }

        return "'".$value;
    }
}
