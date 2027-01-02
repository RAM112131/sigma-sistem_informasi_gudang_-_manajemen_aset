<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Exports\AdminGu\WarehouseMonthlyReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminGu\ReportFilterRequest;
use App\Models\AuditLog;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\PrintExportProfile;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\AdminGuReportService;
use App\Services\AdminGu\Reports\OutboundDailyMatrixReportService;
use App\Services\Shared\UnitBisnisContextResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ReportController extends Controller
{
    public function __construct(
        private readonly AdminGuReportService $reportService,
        private readonly OutboundDailyMatrixReportService $outboundMatrixService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(ReportFilterRequest $request): Response
    {
        $unit = $this->resolveUnit($request);

        return response()
            ->view('unit-bisnis.admin-gudang-umum.reports.index', $this->reportService->pageData(
                $unit,
                $request->validated(),
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function pengeluaranDrilldown(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        $validated = $request->validate([
            'barang_id' => ['required', 'integer', 'min:1'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'division_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $barang = Barang::query()->find((int) $validated['barang_id'], ['id', 'kode', 'nama']);
        abort_if(! $barang instanceof Barang, 404, 'Barang tidak ditemukan.');

        $rows = $this->outboundMatrixService->drillDown(
            (int) $unit->getKey(),
            (int) $barang->getKey(),
            (string) $validated['tanggal'],
            isset($validated['division_id']) ? (int) $validated['division_id'] : null,
        );

        return response()->json([
            'barang' => [
                'id' => (int) $barang->getKey(),
                'kode' => $barang->kode,
                'nama' => $barang->nama,
            ],
            'tanggal' => $validated['tanggal'],
            'rows' => $rows,
        ]);
    }

    public function exportCenter(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        $unitId = (int) $unit->getKey();
        $categories = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama']);
        $barangs = Barang::query()
            ->where('is_aktif', true)
            ->whereHas('stoks', static fn ($q) => $q->where('unit_bisnis_id', $unitId)->where('is_aktif', true))
            ->orderBy('kode')
            ->get(['id', 'kode', 'nama']);

        $history = AuditLog::query()
            ->with('causer:id,name')
            ->where('action', 'report.exported')
            ->where('subject_type', UnitBisnis::class)
            ->where('subject_id', $unitId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('unit-bisnis.admin-gudang-umum.reports.export-center', [
            'activeUnit' => $unit,
            'defaultPeriod' => now()->format('Y-m'),
            'defaultDate' => now()->toDateString(),
            'categories' => $categories,
            'barangs' => $barangs,
            'history' => $history,
        ]);
    }

    public function exportExcel(ReportFilterRequest $request): BinaryFileResponse
    {
        $unit = $this->resolveUnit($request);
        $data = $this->reportService->exportData(
            $unit,
            $request->validated(),
        );
        $tabSuffix = $data['filters']['tab'].($data['filters']['tab'] === 'pemasukan' && ($data['filters']['view'] ?? 'dokumen') !== 'dokumen' ? '-'.$data['filters']['view'] : '');
        $filename = 'laporan-gudang-umum-'.$data['filters']['period'].'-'.$tabSuffix.'.xlsx';

        $this->recordExport($request, $unit, 'xlsx', $tabSuffix, $filename, $data['filters']);

        return Excel::download(
            new WarehouseMonthlyReportExport($data['report'], $data['filters']),
            $filename,
        );
    }

    public function exportPdf(ReportFilterRequest $request): Response
    {
        $unit = $this->resolveUnit($request);
        $data = $this->reportService->exportData(
            $unit,
            $request->validated(),
        );
        $tabSuffix = $data['filters']['tab'].($data['filters']['tab'] === 'pemasukan' && ($data['filters']['view'] ?? 'dokumen') !== 'dokumen' ? '-'.$data['filters']['view'] : '');
        $filename = 'laporan-gudang-umum-'.$data['filters']['period'].'-'.$tabSuffix.'.pdf';

        $printProfile = PrintExportProfile::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('is_aktif', true)
            ->first();
        $orientation = $printProfile?->orientasi === 'portrait' ? 'portrait' : 'landscape';

        $this->recordExport($request, $unit, 'pdf', $tabSuffix, $filename, $data['filters']);

        return Pdf::loadView('unit-bisnis.admin-gudang-umum.reports.pdf.monthly-report', [
            ...$data,
            'printProfile' => $printProfile,
        ])
            ->setPaper('a4', $orientation)
            ->download($filename);
    }

    private function recordExport(Request $request, UnitBisnis $unit, string $format, string $reportKey, string $filename, array $filters): void
    {
        $user = $request->user();
        AuditLog::query()->create([
            'causer_type' => $user instanceof User ? User::class : null,
            'causer_id' => $user instanceof User ? $user->getKey() : null,
            'action' => 'report.exported',
            'subject_type' => UnitBisnis::class,
            'subject_id' => $unit->getKey(),
            'description' => "Ekspor laporan {$reportKey} (".strtoupper($format).") — {$filename}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'changes' => [
                'unit_bisnis_id' => (int) $unit->getKey(),
                'report_type' => $reportKey,
                'format' => $format,
                'filename' => $filename,
                'filters' => array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== ''),
            ],
        ]);
    }

    private function resolveUnit(ReportFilterRequest $request): UnitBisnis
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
