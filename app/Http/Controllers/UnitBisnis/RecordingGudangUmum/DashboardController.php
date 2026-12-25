<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\RecordingGudangUmum;

use App\Http\Controllers\Controller;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\OperasionalGudangUmumService;
use App\Services\UnitBisnis\RecordingMonitoringService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly RecordingMonitoringService $monitoringService,
        private readonly OperasionalGudangUmumService $operasionalService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function __invoke(Request $request): View
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        return view('unit-bisnis.recording-gudang-umum.dashboard', [
            ...$this->monitoringService->getDashboardData($unit),
            'pendingPhysicalReports' => $this->operasionalService->countOpenReports($unit),
        ]);
    }
}
