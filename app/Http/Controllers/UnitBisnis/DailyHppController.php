<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\FilterDailyHppRequest;
use App\Http\Requests\UnitBisnis\RecalculateDailyHppRequest;
use App\Models\KategoriBarang;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\DailyHppCalculationService;
use App\Services\UnitBisnis\DailyHppReportService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class DailyHppController extends Controller
{
    public function __construct(
        private readonly DailyHppReportService $reportService,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly DailyHppCalculationService $calculationService,
    ) {}

    public function index(FilterDailyHppRequest $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $filters = $request->validated();
        $mode = (string) ($filters['mode'] ?? 'harian');
        $latestCalculatedDate = $this->reportService->latestCalculatedDate((int) $unit->getKey());
        $tanggal = $filters['tanggal'] ?? $latestCalculatedDate ?? now()->toDateString();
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

        $monthlyReport = $mode === 'bulanan'
            ? $this->reportService->monthlySummary((int) $unit->getKey(), $bulan, $normalizedFilters)
            : null;

        return view('unit-bisnis.stok.hpp-harian', [
            'activeUnit' => $unit,
            'mode' => $mode,
            'tanggal' => $tanggal,
            'bulan' => $bulan,
            'filters' => $normalizedFilters,
            'categories' => $categories,
            'latestCalculatedDate' => $latestCalculatedDate,
            'canRecalculate' => $user instanceof User
                && PermissionAccess::allows($user, ['admin_gu.stok.update']),
            'histories' => $mode === 'harian'
                ? $this->reportService->forDate((int) $unit->getKey(), $tanggal, $normalizedFilters)
                : null,
            'summary' => $mode === 'harian'
                ? $this->reportService->summaryForDate((int) $unit->getKey(), $tanggal, $normalizedFilters)
                : null,
            'monthlyReport' => $monthlyReport,
        ]);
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

        return redirect()
            ->route('unit-bisnis.stok.hpp-harian', ['tanggal' => $validated['tanggal_tampilan']])
            ->with('success', "HPP berhasil dihitung ulang. Versi kalkulasi terbaru: v{$history->versi_kalkulasi}.");
    }
}
