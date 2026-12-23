<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\StokHarianSheet;
use App\Services\Laporan\LaporanQueryService;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class PersediaanStoreExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly string $periode,
        private readonly bool $hanyaPerluRestock = false,
        private readonly ?int $unitBisnisId = null,
    ) {}

    public function sheets(): array
    {
        $jumlahHari = app(LaporanQueryService::class)
            ->jumlahHariTersediaDalamPeriode($this->periode);

        if ($jumlahHari < 1) {
            return [];
        }

        return collect(range(1, $jumlahHari))
            ->map(fn (int $tanggal): StokHarianSheet => new StokHarianSheet(
                $this->periode,
                $tanggal,
                $this->hanyaPerluRestock,
                $this->unitBisnisId,
            ))
            ->all();
    }
}
