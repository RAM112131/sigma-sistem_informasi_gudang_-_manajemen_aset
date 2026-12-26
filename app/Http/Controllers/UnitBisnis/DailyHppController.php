<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\FilterDailyHppRequest;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\DailyHppReportService;
use Illuminate\View\View;

final class DailyHppController extends Controller
{
    public function __construct(
        private readonly DailyHppReportService $reportService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(FilterDailyHppRequest $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit bisnis tidak ditemukan.');

        $filters = $request->validated();
        $tanggal = $filters['tanggal'];

        return view('unit-bisnis.stok.hpp-harian', [
            'activeUnit' => $unit,
            'tanggal' => $tanggal,
            'histories' => $this->reportService->forDate((int) $unit->getKey(), $tanggal),
        ]);
    }
}
