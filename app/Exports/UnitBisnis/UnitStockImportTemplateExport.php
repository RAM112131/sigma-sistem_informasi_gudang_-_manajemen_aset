<?php

declare(strict_types=1);

namespace App\Exports\UnitBisnis;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class UnitStockImportTemplateExport implements FromArray, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [
            ['Panduan: isi data mulai baris 3. Header wajib: kode_barang, nama_barang, kategori, satuan, qty. Opsional: harga_satuan, minimum_stok, lokasi, catatan.'],
            ['kode_barang', 'nama_barang', 'kategori', 'satuan', 'qty', 'harga_satuan', 'minimum_stok', 'lokasi', 'catatan'],
        ];
    }

    public function title(): string
    {
        return 'Stok Awal Unit';
    }

    public function freezePane(): string
    {
        return 'A3';
    }

    /**
     * @return array<string, float>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 20,
            'B' => 34,
            'C' => 24,
            'D' => 14,
            'E' => 12,
            'F' => 16,
            'G' => 16,
            'H' => 18,
            'I' => 28,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['italic' => true, 'color' => ['rgb' => '344054']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E8F1EF']],
                'alignment' => ['vertical' => 'center', 'wrapText' => true],
            ],
            2 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '145C54']],
                'alignment' => ['vertical' => 'center'],
            ],
        ];
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $event->sheet->mergeCells('A1:I1');
                $event->sheet->setAutoFilter('A2:I2');
                $event->sheet->getDelegate()->getRowDimension(1)->setRowHeight(24);
                $event->sheet->getDelegate()->getRowDimension(2)->setRowHeight(26);
            },
        ];
    }
}
