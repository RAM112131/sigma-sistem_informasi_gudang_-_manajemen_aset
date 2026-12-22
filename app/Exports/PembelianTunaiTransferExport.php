<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\LaporanTransaksiHarianSheet;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class PembelianTunaiTransferExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly string $periode,
        private readonly ?int $unitBisnisId = null,
    ) {}

    public function sheets(): array
    {
        $jumlahHari = Carbon::parse($this->periode.'-01')->daysInMonth;

        return collect(range(1, $jumlahHari))
            ->map(fn (int $tanggal): LaporanTransaksiHarianSheet => new LaporanTransaksiHarianSheet(
                $this->periode,
                $tanggal,
                'pembelian_tunai_transfer',
                $this->unitBisnisId,
            ))
            ->all();
    }
}
