<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\LaporanTransaksiHarianSheet;
use App\Services\Laporan\LaporanQueryService;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class PengeluaranStoreExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly string $periode,
        private readonly ?int $unitBisnisId = null,
    ) {}

    public function sheets(): array
    {
        $jumlahHari = app(LaporanQueryService::class)->jumlahHariTersediaDalamPeriode($this->periode);

        if ($jumlahHari < 1) {
            return [];
        }

        return collect(range(1, $jumlahHari))
            ->map(fn (int $tanggal): LaporanTransaksiHarianSheet => new LaporanTransaksiHarianSheet(
                $this->periode,
                $tanggal,
                'pengeluaran',
                $this->unitBisnisId,
            ))
            ->all();
    }
}
