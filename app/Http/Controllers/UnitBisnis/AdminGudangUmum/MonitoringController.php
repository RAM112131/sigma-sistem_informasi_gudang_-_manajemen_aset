<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\IndexMonitoringRequest;
use App\Models\Gudang;
use App\Services\AdminGu\MonitoringService;
use App\Services\Shared\ActiveGudangResolver;
use Illuminate\View\View;

final class MonitoringController extends Controller
{
    public function __construct(
        private readonly MonitoringService $service,
        private readonly ActiveGudangResolver $gudangResolver,
    ) {}

    public function penerimaan(IndexMonitoringRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return $this->render($gudang, 'penerimaan', $this->service->receipts($gudang, $request->validated()));
    }

    public function pengeluaran(IndexMonitoringRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return $this->render($gudang, 'pengeluaran', $this->service->issues($gudang, $request->validated()));
    }

    public function pengiriman(IndexMonitoringRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return $this->render($gudang, 'pengiriman', $this->service->shipments($gudang, $request->validated()));
    }

    public function stokMinimum(IndexMonitoringRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return $this->render($gudang, 'stok-minimum', $this->service->minimumStock($gudang, $request->validated()));
    }

    private function render(Gudang $gudang, string $page, array $data): View
    {
        return view('unit-bisnis.admin-gudang-umum.monitoring.'.$page, [
            'activeGudang' => $gudang,
            ...$data,
        ]);
    }
}
