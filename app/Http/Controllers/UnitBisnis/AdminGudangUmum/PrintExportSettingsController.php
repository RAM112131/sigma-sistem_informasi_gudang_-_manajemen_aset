<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\PrintExportProfile;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PrintExportSettingsController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->resolveUnit($request);
        $profile = PrintExportProfile::query()->firstOrNew(
            ['unit_bisnis_id' => $unit->getKey()],
            [
                'nama_perusahaan' => 'CV Sukahati Pratama',
                'judul_header' => 'Rekapitulasi Laporan Gudang Umum',
                'orientasi' => 'landscape',
                'penandatangan_kiri_label' => 'Dibuat Oleh: Admin GU',
                'penandatangan_kanan_label' => 'Diperiksa / Disetujui Oleh: Pimpinan / Finance',
            ],
        );

        return view('unit-bisnis.admin-gudang-umum.print-export-settings.index', [
            'unit' => $unit,
            'profile' => $profile,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'nama_perusahaan' => ['required', 'string', 'max:180'],
            'judul_header' => ['required', 'string', 'max:180'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'orientasi' => ['required', Rule::in(['landscape', 'portrait'])],
            'penandatangan_kiri_label' => ['required', 'string', 'max:100'],
            'penandatangan_kiri_nama' => ['nullable', 'string', 'max:120'],
            'penandatangan_kanan_label' => ['required', 'string', 'max:100'],
            'penandatangan_kanan_nama' => ['nullable', 'string', 'max:120'],
            'footer_text' => ['nullable', 'string', 'max:500'],
        ]);

        PrintExportProfile::query()->updateOrCreate(
            ['unit_bisnis_id' => $unit->getKey()],
            [
                ...$validated,
                'is_aktif' => true,
                'updated_by' => $user->getKey(),
            ],
        );

        return redirect()
            ->route('unit-bisnis.admin-gu.print-export-settings.index')
            ->with('success', 'Pengaturan format cetak & ekspor PDF berhasil disimpan dan langsung dipakai saat ekspor.');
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
