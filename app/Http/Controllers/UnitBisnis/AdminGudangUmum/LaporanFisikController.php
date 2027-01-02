<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\UpdateLaporanFisikStatusRequest;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\OperasionalGudangUmumService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

final class LaporanFisikController extends Controller
{
    public function __construct(
        private readonly OperasionalGudangUmumService $laporanFisikService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $filters = $request->only(['jenis_filter', 'status', 'search']);
        $filters['jenis'] = $filters['jenis_filter'] ?? null;
        unset($filters['jenis_filter']);

        return view('unit-bisnis.admin-gudang-umum.operasional.laporan-fisik', [
            'unit' => $unit,
            'canUpdateStatus' => PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create'),
            'buktiOperasionals' => $this->laporanFisikService->getReports($unit, $filters),
        ]);
    }

    public function updateStatus(
        UpdateLaporanFisikStatusRequest $request,
        int $reportId,
    ): RedirectResponse {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $user instanceof User || $unit === null, 403);

        try {
            $this->laporanFisikService->updateReportStatus($unit, $user, $reportId, $request->validated());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $returnFilters = array_filter(
            $request->only(['jenis_filter', 'status_filter', 'search']),
            static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        );
        if (isset($returnFilters['status_filter'])) {
            $returnFilters['status'] = $returnFilters['status_filter'];
            unset($returnFilters['status_filter']);
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.laporan-fisik.index', $returnFilters)
            ->with('success', 'Tindak lanjut laporan bukti fisik berhasil disimpan.');
    }
}
