<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Services\Laporan\LaporanQueryService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class StokHarianSheet implements FromQuery, WithColumnWidths, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    public function __construct(
        private readonly string $periode,
        private readonly int $tanggal,
        private readonly bool $hanyaPerluRestock,
        private readonly ?int $unitBisnisId = null,
        private readonly ?string $judulSheet = null,
    ) {}

    public function title(): string
    {
        return $this->judulSheet ?? (string) $this->tanggal;
    }

    public function query(): Builder
    {
        return app(LaporanQueryService::class)->stokPerTanggalQuery(
            $this->periode,
            $this->tanggal,
            $this->hanyaPerluRestock,
            $this->unitBisnisId,
        );
    }

    public function headings(): array
    {
        return [
            ['LAPORAN PERSEDIAAN STORE'],
            ['Bulan: '.Carbon::parse($this->periode.'-01')->locale((string) config('app.locale'))->translatedFormat('F Y')],
            [
                'Kode Barang',
                'Nama Barang',
                'Kategori',
                'Saldo',
                'Satuan',
                'Ambang Minimum',
                'Harga per unit',
                'Total harga',
                'Status',
                'Tanggal',
                'Qty Awal',
                'HPP Awal',
                'Nilai Awal',
                'Qty Masuk',
                'Nilai Masuk',
                'Qty Tersedia',
                'Nilai Tersedia',
                'HPP Rata-rata',
                'Qty Keluar',
                'Nilai Keluar',
                'Qty Akhir',
                'HPP Akhir',
                'Nilai Akhir',
                'Qty Fisik',
                'Selisih',
            ],
        ];
    }

    public function map(mixed $row): array
    {
        $stok = app(LaporanQueryService::class)->formatStokHarian($row);
        $barang = $stok->barang;
        $minimumStok = $stok->minimum_stok;
        $qtyFisik = $stok->qty_fisik;
        $selisih = $stok->selisih;

        if ($qtyFisik !== null && $selisih === null) {
            $selisih = round((float) $qtyFisik - (float) $stok->qty_akhir, 4);
        }

        return [
            $barang->kode,
            $barang->nama,
            $barang->kategori?->nama ?? 'Umum',
            $stok->saldo,
            $barang->satuan?->nama ?? 'unit',
            $minimumStok,
            $stok->harga_per_unit,
            $stok->total_harga,
            $stok->di_bawah_minimum ? 'Perlu Restock' : 'Aman',
            Carbon::parse($this->periode.'-'.$this->tanggal)->format('d/m/Y'),
            $stok->qty_awal,
            $stok->hpp_awal,
            $stok->nilai_awal,
            $stok->qty_masuk,
            $stok->nilai_masuk,
            $stok->qty_tersedia,
            $stok->nilai_tersedia,
            $stok->hpp_rata_rata,
            $stok->qty_keluar,
            $stok->nilai_keluar,
            $stok->qty_akhir,
            $stok->hpp_akhir,
            $stok->nilai_akhir,
            $qtyFisik ?? '-',
            $selisih ?? '-',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 18, 'B' => 34, 'C' => 24, 'D' => 14, 'E' => 16, 'F' => 20, 'G' => 18, 'H' => 20, 'I' => 22,
            'J' => 14, 'K' => 14, 'L' => 16, 'M' => 18, 'N' => 14, 'O' => 18, 'P' => 16, 'Q' => 20,
            'R' => 18, 'S' => 14, 'T' => 18, 'U' => 14, 'V' => 16, 'W' => 18, 'X' => 14, 'Y' => 14,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $sheet->getHighestRow();
        $sheet->mergeCells('A1:Y1');
        $sheet->mergeCells('A2:Y2');
        $sheet->getStyle('A1:Y1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A2:Y2')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle('A3:Y3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getStyle("A3:Y{$lastRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('145C54');

        $sheet->getStyle("D4:D{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("F4:H{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("K4:K{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("L4:M{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("N4:N{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("O4:O{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("P4:P{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("Q4:Q{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("R4:R{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("S4:S{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("T4:T{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("U4:U{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("V4:V{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("W4:W{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("X4:Y{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->freezePane('A4');

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                for ($row = 4; $row <= $sheet->getHighestRow(); $row++) {
                    if ($sheet->getCell("I{$row}")->getValue() === 'Perlu Restock') {
                        $sheet->getStyle("A{$row}:Y{$row}")->applyFromArray([
                            'font' => ['color' => ['rgb' => 'FFFFFF']],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'B8791A']],
                        ]);
                    }
                }
            },
        ];
    }
}
