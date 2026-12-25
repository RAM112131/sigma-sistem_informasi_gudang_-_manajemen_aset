<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\RecordingGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\Pengeluaran;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\RecordingMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class PengeluaranController extends Controller
{
    public function __construct(
        private readonly RecordingMonitoringService $monitoringService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Pengeluaran::class);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        return view('unit-bisnis.recording-gudang-umum.pengeluaran.index', [
            'unit' => $unit,
            'pengeluarans' => $this->monitoringService->getPengeluaranMonitoring($unit, $user),
            'canReport' => $user->can('recording_gu.operasional.report'),
        ]);
    }
}
