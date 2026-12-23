<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\LaporanTransaksiHarianSheet;
use App\Exports\Sheets\StokHarianSheet;
use App\Services\Laporan\LaporanQueryService;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class SemuaLaporanStoreExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly string $periode,
        private readonly bool $hanyaPerluRestock = false,
        private readonly ?int $unitBisnisId = null,
    ) {}

    public function sheets(): array
    {
        $jumlahHari = app(LaporanQueryService::class)->jumlahHariTersediaDalamPeriode($this->periode);

        if ($jumlahHari < 1) {
            return [];
        }

        $sheets = [];

        foreach ([
            ['jenis' => 'penerimaan', 'label' => 'Penerimaan'],
            ['jenis' => 'pengeluaran', 'label' => 'Pengeluaran'],
            ['jenis' => 'persediaan', 'label' => 'Persediaan'],
        ] as $laporan) {
            for ($tanggal = 1; $tanggal <= $jumlahHari; $tanggal++) {
                $judulSheet = sprintf('%s %02d', $laporan['label'], $tanggal);

                $sheets[] = match ($laporan['jenis']) {
                    'penerimaan' => new LaporanTransaksiHarianSheet(
                        $this->periode,
                        $tanggal,
                        'penerimaan',
                        $this->unitBisnisId,
                        $judulSheet,
                    ),
                    'pengeluaran' => new LaporanTransaksiHarianSheet(
                        $this->periode,
                        $tanggal,
                        'pengeluaran',
                        $this->unitBisnisId,
                        $judulSheet,
                    ),
                    'persediaan' => new StokHarianSheet(
                        $this->periode,
                        $tanggal,
                        $this->hanyaPerluRestock,
                        $this->unitBisnisId,
                        $judulSheet,
                    ),
                };
            }
        }

        return $sheets;
    }
}
