<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Exports\AdminGu\WarehouseMonthlyReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminGu\ReportFilterRequest;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\AdminGuReportService;
use App\Services\Shared\UnitBisnisContextResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ReportController extends Controller
{
    public function __construct(
        private readonly AdminGuReportService $reportService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(ReportFilterRequest $request): View
    {
        $unit = $this->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.reports.index', $this->reportService->pageData(
            $unit,
            $request->validated(),
        ));
    }

    public function exportExcel(ReportFilterRequest $request): BinaryFileResponse
    {
        $unit = $this->resolveUnit($request);
        $data = $this->reportService->exportData(
            $unit,
            $request->validated(),
        );

        return Excel::download(
            new WarehouseMonthlyReportExport($data['report'], $data['filters']),
            'laporan-gudang-umum-'.$data['filters']['period'].'-'.$data['filters']['tab'].'.xlsx',
        );
    }

    public function exportPdf(ReportFilterRequest $request): Response
    {
        $unit = $this->resolveUnit($request);
        $data = $this->reportService->exportData(
            $unit,
            $request->validated(),
        );

        return Pdf::loadView('unit-bisnis.admin-gudang-umum.reports.pdf.monthly-report', $data)
            ->setPaper('a4', 'landscape')
            ->download('laporan-gudang-umum-'.$data['filters']['period'].'-'.$data['filters']['tab'].'.pdf');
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
