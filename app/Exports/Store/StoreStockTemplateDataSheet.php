<?php

declare(strict_types=1);

namespace App\Exports\Store;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class StoreStockTemplateDataSheet implements FromArray, WithColumnWidths, WithFreezePane, WithStyles, WithTitle
{
    public function array(): array
    {
        return [
            ['Panduan: isi data mulai baris 3. Header wajib: kode_barang, nama_barang, kategori, satuan, qty. Opsional: minimum_stok, lokasi, catatan.'],
            ['kode_barang', 'nama_barang', 'kategori', 'satuan', 'qty', 'minimum_stok', 'lokasi', 'catatan'],
        ];
    }

    public function title(): string
    {
        return 'Stok Awal Store';
    }

    public function freezePane(): string
    {
        return 'A3';
    }

    /** @return array<string, float> */
    public function columnWidths(): array
    {
        return [
            'A' => 20,
            'B' => 34,
            'C' => 24,
            'D' => 14,
            'E' => 12,
            'F' => 16,
            'G' => 18,
            'H' => 28,
        ];
    }

    /** @return array<int, array<string, mixed>> */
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
}
