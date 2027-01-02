<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\UpdatePrintExportProfileRequest;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\PrintExportSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PrintExportSettingsController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly PrintExportSettingsService $settings,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->resolveUnit($request);
        $profile = $this->settings->profileForUnit($unit);

        return view('unit-bisnis.admin-gudang-umum.print-export-settings.index', [
            'unit' => $unit,
            'profile' => $profile,
        ]);
    }

    public function update(UpdatePrintExportProfileRequest $request): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $this->settings->updateExcelSettings($unit, $user, $request->validated());

        return redirect()
            ->route('unit-bisnis.admin-gu.print-export-settings.index')
            ->with('success', 'Pengaturan ekspor Excel dan cetak workbook berhasil disimpan.');
    }

    private function resolveUnit(Request $request): UnitBisnis
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
