<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Exports\AdminGu\DailyHppReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\FilterDailyHppRequest;
use App\Http\Requests\UnitBisnis\RecalculateDailyHppRequest;
use App\Http\Requests\UnitBisnis\SearchDailyHppRequest;
use App\Models\AuditLog;
use App\Models\KategoriBarang;
use App\Models\PrintExportProfile;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\ReportCache;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\DailyHppCalculationService;
use App\Services\UnitBisnis\DailyHppReportService;
use App\Services\UnitBisnis\PrintExportSettingsService;
use App\Support\Authorization\PermissionAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DailyHppController extends Controller
{
    public function __construct(
        private readonly DailyHppReportService $reportService,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly DailyHppCalculationService $calculationService,
        private readonly PrintExportSettingsService $printExportSettings,
        private readonly ?ReportCache $reportCache = null,
    ) {}

    public function index(FilterDailyHppRequest $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $context = $this->resolveViewContext($request, (int) $unit->getKey());

        return view('unit-bisnis.stok.hpp-harian', [
            'activeUnit' => $unit,
            'canRecalculate' => $user instanceof User
                && PermissionAccess::allows($user, ['admin_gu.stok.update']),
            'unsyncedStock' => $this->reportService->unsyncedStockSummary((int) $unit->getKey()),
            ...$context,
        ]);
    }

    public function search(SearchDailyHppRequest $request): JsonResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $query = (string) $request->validated('q');
        $data = $this->reportService->suggestItems((int) $unit->getKey(), $query);

        return response()->json([
            'query' => $query,
            'data' => $data,
            'message' => $data === [] ? "Tidak ditemukan barang yang cocok untuk \"{$query}\"." : null,
        ]);
    }

    public function exportExcel(FilterDailyHppRequest $request): BinaryFileResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $context = $this->resolveExportContext($request, (int) $unit->getKey());
        $suffix = $context['mode'] === 'bulanan'
            ? 'bulanan-'.$context['bulan']
            : $context['tanggal'];

        $filename = 'hpp-harian-'.$suffix.'.xlsx';
        AuditLog::query()->create([
            'causer_type' => $user instanceof User ? User::class : null,
            'causer_id' => $user instanceof User ? $user->getKey() : null,
            'action' => 'report.exported',
            'subject_type' => UnitBisnis::class,
            'subject_id' => $unit->getKey(),
            'description' => "Ekspor HPP ({$context['mode']}) XLSX — {$filename}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'changes' => [
                'unit_bisnis_id' => (int) $unit->getKey(),
                'report_type' => 'hpp-'.$context['mode'],
                'format' => 'xlsx',
                'filename' => $filename,
            ],
        ]);

        return Excel::download(
            new DailyHppReportExport(
                $context['mode'],
                $context['payload'],
                $this->printExportSettings->excelSettingsForUnitId((int) $unit->getKey()),
            ),
            $filename,
        );
    }

    public function exportPdf(FilterDailyHppRequest $request): Response
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $context = $this->resolveExportContext($request, (int) $unit->getKey());
        $periodLabel = Carbon::createFromFormat('Y-m-d', $context['bulan'].'-01')
            ->locale('id')
            ->translatedFormat('F Y');
        $suffix = $context['mode'] === 'bulanan'
            ? 'bulanan-'.$context['bulan']
            : $context['tanggal'];

        $filename = 'hpp-harian-'.$suffix.'.pdf';
        AuditLog::query()->create([
            'causer_type' => $user instanceof User ? User::class : null,
            'causer_id' => $user instanceof User ? $user->getKey() : null,
            'action' => 'report.exported',
            'subject_type' => UnitBisnis::class,
            'subject_id' => $unit->getKey(),
            'description' => "Ekspor HPP ({$context['mode']}) PDF — {$filename}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'changes' => [
                'unit_bisnis_id' => (int) $unit->getKey(),
                'report_type' => 'hpp-'.$context['mode'],
                'format' => 'pdf',
                'filename' => $filename,
            ],
        ]);

        $printProfile = PrintExportProfile::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('is_aktif', true)
            ->first();
        $orientation = $printProfile?->orientasi === 'portrait' ? 'portrait' : 'landscape';

        return Pdf::loadView('unit-bisnis.stok.pdf.hpp-harian', [
            'activeUnit' => $unit,
            'periodLabel' => $periodLabel,
            'printProfile' => $printProfile,
            ...$context,
        ])
            ->setPaper('a4', $orientation)
            ->download($filename);
    }

    public function recalculate(RecalculateDailyHppRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $validated = $request->validated();
        $barangId = (int) $validated['barang_id'];
        $tanggalKalkulasi = $validated['tanggal'];

        abort_unless(
            $this->reportService->hasHistoryOnDate((int) $unit->getKey(), $barangId, $tanggalKalkulasi),
            404,
            'Riwayat HPP barang pada unit dan tanggal tersebut tidak ditemukan.',
        );

        $history = $this->calculationService->recalculateDailyBucket(
            $unit,
            $barangId,
            $tanggalKalkulasi,
            $user instanceof User ? (int) $user->getKey() : null,
        );

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit((int) $unit->getKey());

        return redirect()
            ->route('unit-bisnis.stok.hpp-harian', ['tanggal' => $validated['tanggal_tampilan']])
            ->with('success', "HPP berhasil dihitung ulang. Versi kalkulasi terbaru: v{$history->versi_kalkulasi}.");
    }

    public function syncMissing(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $result = $this->calculationService->syncMissingHistories(
            $unit,
            $user instanceof User ? (int) $user->getKey() : null,
        );

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit((int) $unit->getKey());

        $redirectParams = [];
        $tanggal = $request->input('tanggal');
        if (is_string($tanggal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) === 1) {
            $redirectParams['tanggal'] = $tanggal;
        }

        if ($result['errors'] !== []) {
            $preview = implode(' | ', array_slice($result['errors'], 0, 3));

            return redirect()
                ->route('unit-bisnis.stok.hpp-harian', $redirectParams)
                ->with(
                    'error',
                    "Sinkronisasi selesai sebagian: {$result['synced']} barang berhasil, ".count($result['errors'])." gagal ({$preview}).",
                );
        }

        if ($result['synced'] === 0) {
            return redirect()
                ->route('unit-bisnis.stok.hpp-harian', $redirectParams)
                ->with('success', 'Semua barang bermutasi di unit ini sudah tersinkron ke riwayat HPP.');
        }

        return redirect()
            ->route('unit-bisnis.stok.hpp-harian', $redirectParams)
            ->with('success', "{$result['synced']} barang berhasil disinkronkan dari mutasi ke riwayat HPP.");
    }

    private function resolveViewContext(FilterDailyHppRequest $request, int $unitId): array
    {
        $filters = $request->validated();
        $mode = (string) ($filters['mode'] ?? 'harian');
        $tanggal = $filters['tanggal'] ?? now()->toDateString();
        $bulan = (string) ($filters['bulan'] ?? substr($tanggal, 0, 7));
        $normalizedFilters = [
            'q' => trim((string) ($filters['q'] ?? '')),
            'kategori_id' => isset($filters['kategori_id']) && $filters['kategori_id'] !== ''
                ? (int) $filters['kategori_id']
                : null,
            'tampilan' => (string) ($filters['tampilan'] ?? 'semua'),
        ];

        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama']);

        return [
            'mode' => $mode,
            'tanggal' => $tanggal,
            'bulan' => $bulan,
            'filters' => $normalizedFilters,
            'categories' => $categories,
            'histories' => $mode === 'harian'
                ? $this->reportService->forDate($unitId, $tanggal, $normalizedFilters)
                : null,
            'summary' => $mode === 'harian'
                ? $this->reportService->summaryForDate($unitId, $tanggal, $normalizedFilters)
                : null,
            'monthlyReport' => $mode === 'bulanan'
                ? $this->reportService->monthlySummary($unitId, $bulan, $normalizedFilters)
                : null,
        ];
    }

    private function resolveExportContext(FilterDailyHppRequest $request, int $unitId): array
    {
        $filters = $request->validated();
        $mode = (string) ($filters['mode'] ?? 'harian');
        $tanggal = $filters['tanggal'] ?? now()->toDateString();
        $bulan = (string) ($filters['bulan'] ?? substr($tanggal, 0, 7));
        $normalizedFilters = [
            'q' => trim((string) ($filters['q'] ?? '')),
            'kategori_id' => isset($filters['kategori_id']) && $filters['kategori_id'] !== ''
                ? (int) $filters['kategori_id']
                : null,
            'tampilan' => (string) ($filters['tampilan'] ?? 'semua'),
        ];

        $payload = $mode === 'bulanan'
            ? $this->reportService->monthlySummary($unitId, $bulan, $normalizedFilters)
            : ['rows' => $this->reportService->forDateAll($unitId, $tanggal, $normalizedFilters)];

        return [
            'mode' => $mode,
            'tanggal' => $tanggal,
            'bulan' => $bulan,
            'payload' => $payload,
        ];
    }
}
