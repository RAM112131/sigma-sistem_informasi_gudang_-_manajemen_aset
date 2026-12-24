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
                'Qty Awal',
                'Qty Masuk',
                'Qty Tersedia',
                'Qty Keluar',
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
            $stok->qty_awal,
            $stok->qty_masuk,
            $stok->qty_tersedia,
            $stok->qty_keluar,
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
            'A' => 14, 'B' => 18, 'C' => 32, 'D' => 20, 'E' => 12,
            'F' => 12, 'G' => 12, 'H' => 14, 'I' => 12, 'J' => 12,
            'K' => 18, 'L' => 18, 'M' => 16, 'N' => 16,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $sheet->getHighestRow();
        $sheet->mergeCells('A1:N1');
        $sheet->mergeCells('A2:N2');
        $sheet->getStyle('A1:N1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A2:N2')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle('A3:N3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getStyle("A3:N{$lastRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('145C54');
        $sheet->freezePane('A4');

        $sheet->getStyle("F4:J{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
        $sheet->getStyle("K4:L{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        $sheet->getStyle("M4:M{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                for ($row = 4; $row <= $sheet->getHighestRow(); $row++) {
                    if ($sheet->getCell("N{$row}")->getValue() === 'Perlu Restock') {
                        $sheet->getStyle("A{$row}:N{$row}")->applyFromArray([
                            'font' => ['color' => ['rgb' => 'FFFFFF']],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'B8791A']],
                        ]);
                    }
                }
            },
        ];
    }
}
