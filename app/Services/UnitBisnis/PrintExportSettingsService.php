<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\PrintExportProfile;
use App\Models\UnitBisnis;
use App\Models\User;

final class PrintExportSettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'nama_perusahaan' => 'CV Sukahati Pratama',
            'judul_header' => 'Laporan Gudang Umum',
            'alamat' => null,
            'orientasi' => 'landscape',
            'footer_text' => null,
        ];
    }

    public function profileForUnit(UnitBisnis $unit): PrintExportProfile
    {
        return PrintExportProfile::query()->firstOrNew(
            ['unit_bisnis_id' => $unit->getKey()],
            $this->defaults(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function excelSettingsForUnitId(int $unitId): array
    {
        $profile = PrintExportProfile::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('is_aktif', true)
            ->first();

        return [
            'excel_nama_perusahaan' => $profile?->nama_perusahaan ?? 'CV Sukahati Pratama',
            'excel_judul_header' => $profile?->judul_header ?? 'Laporan Gudang Umum',
            'excel_alamat' => $profile?->alamat,
            'excel_orientasi' => $profile?->orientasi ?? 'landscape',
            'excel_ukuran_kertas' => 'a4',
            'excel_fit_to_width' => true,
            'excel_ulangi_header' => true,
            'excel_footer_text' => $profile?->footer_text,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateExcelSettings(UnitBisnis $unit, User $user, array $validated): PrintExportProfile
    {
        return PrintExportProfile::query()->updateOrCreate(
            ['unit_bisnis_id' => $unit->getKey()],
            [
                'nama_perusahaan' => $validated['excel_nama_perusahaan'],
                'judul_header' => $validated['excel_judul_header'],
                'alamat' => $validated['excel_alamat'] ?? null,
                'orientasi' => $validated['excel_orientasi'],
                'footer_text' => $validated['excel_footer_text'] ?? null,
                'is_aktif' => true,
                'updated_by' => $user->getKey(),
            ],
        );
    }
}
