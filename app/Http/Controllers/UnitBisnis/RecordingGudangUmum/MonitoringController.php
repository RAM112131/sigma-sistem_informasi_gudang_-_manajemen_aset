<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\RecordingGudangUmum;

use App\Http\Controllers\Controller;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\RecordingMonitoringService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MonitoringController extends Controller
{
    public function __construct(
        private readonly RecordingMonitoringService $monitoringService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $canReadPenerimaan = PermissionAccess::allows($user, 'recording_gu.penerimaan.read');
        $canReadSemuaPengeluaran = PermissionAccess::allows($user, 'recording_gu.pengeluaran.read');
        $canReadProduksi = PermissionAccess::allows($user, 'recording_gu.produksi.read');
        $canReadPengeluaran = $canReadSemuaPengeluaran || $canReadProduksi;
        $tab = $request->query('tab');
        $allowedTabs = array_values(array_filter([
            $canReadPenerimaan ? 'penerimaan' : null,
            $canReadPengeluaran ? 'pengeluaran' : null,
        ]));
        abort_if($allowedTabs === [], 403);
        $tab = is_string($tab) && in_array($tab, $allowedTabs, true) ? $tab : $allowedTabs[0];

        $kategoriPenggunaan = $request->query('kategori_penggunaan');
        if ($tab === 'pengeluaran') {
            if (! $canReadSemuaPengeluaran) {
                $kategoriPenggunaan = 'produksi';
            } else {
                $kategoriPenggunaan = $kategoriPenggunaan === 'produksi' ? 'produksi' : null;
            }
        } else {
            $kategoriPenggunaan = null;
        }

        return view('unit-bisnis.recording-gudang-umum.monitoring.index', [
            'unit' => $unit,
            'tab' => $tab,
            'kategoriPenggunaan' => $kategoriPenggunaan,
            'canReadPenerimaan' => $canReadPenerimaan,
            'canReadPengeluaran' => $canReadPengeluaran,
            'canReportPhysical' => PermissionAccess::allows($user, 'recording_gu.operasional.report'),
            'penerimaans' => $canReadPenerimaan
                ? $this->monitoringService->getPenerimaanMonitoring($unit)
                : null,
            'pengeluarans' => $canReadPengeluaran
                ? $this->monitoringService->getPengeluaranMonitoring($unit, $user, $kategoriPenggunaan)
                : null,
        ]);
    }
}
