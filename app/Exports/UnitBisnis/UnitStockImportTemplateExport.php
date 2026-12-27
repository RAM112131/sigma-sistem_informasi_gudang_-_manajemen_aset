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
    public function array(): array
    {
        return [
            ['Panduan: isi data mulai baris 3. Header wajib: kode_barang, nama_barang, qty. harga_satuan (HPP awal) wajib jika qty > 0. Opsional: minimum_stok, catatan. Kategori & satuan otomatis diambil dari Master (barang baru ditandai Belum Dikategorikan / Belum Ditentukan untuk dilengkapi menyusul).'],
            ['kode_barang', 'nama_barang', 'qty', 'harga_satuan', 'minimum_stok', 'catatan'],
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

    public function columnWidths(): array
    {
        return [
            'A' => 20,
            'B' => 36,
            'C' => 12,
            'D' => 16,
            'E' => 16,
            'F' => 30,
        ];
    }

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

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $event->sheet->mergeCells('A1:F1');
                $event->sheet->setAutoFilter('A2:F2');
                $event->sheet->getDelegate()->getRowDimension(1)->setRowHeight(32);
                $event->sheet->getDelegate()->getRowDimension(2)->setRowHeight(26);
            },
        ];
    }
}
