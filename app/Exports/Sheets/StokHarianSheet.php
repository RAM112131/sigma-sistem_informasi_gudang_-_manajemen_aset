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
                'Tanggal',
                'Kode Barang',
                'Nama Barang',
                'Kategori',
                'Satuan',
                'Qty Akhir',
                'Harga Satuan',
                'Total Harga',
                'Ambang Minimum',
                'Status',
            ],
        ];
    }

    public function map(mixed $row): array
    {
        $stok = app(LaporanQueryService::class)->formatStokHarian($row);
        $barang = $stok->barang;

        return [
            Carbon::parse($this->periode.'-'.$this->tanggal)->format('d/m/Y'),
            $barang->kode,
            $barang->nama,
            $barang->kategori?->nama ?? 'Umum',
            $barang->satuan?->nama ?? 'unit',
            $stok->qty_akhir,
            $stok->harga_per_unit,
            $stok->total_harga,
            $stok->minimum_stok,
            $stok->di_bawah_minimum ? 'Perlu Restock' : 'Aman',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 13, 'B' => 16, 'C' => 30, 'D' => 16, 'E' => 10,
            'F' => 12, 'G' => 16, 'H' => 18, 'I' => 15, 'J' => 15,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $sheet->getHighestRow();
        $sheet->mergeCells('A1:J1');
        $sheet->mergeCells('A2:J2');
        $sheet->getStyle('A1:J1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A2:J2')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle('A3:J3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getStyle("A3:J{$lastRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('145C54');
        $sheet->freezePane('A4');

        $sheet->getStyle("F4:F{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("G4:H{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("I4:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                for ($row = 4; $row <= $sheet->getHighestRow(); $row++) {
                    if ($sheet->getCell("J{$row}")->getValue() === 'Perlu Restock') {
                        $sheet->getStyle("A{$row}:J{$row}")->applyFromArray([
                            'font' => ['color' => ['rgb' => 'FFFFFF']],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'B8791A']],
                        ]);
                    }
                }
            },
        ];
    }
}
