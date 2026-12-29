<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use App\Models\RekomendasiPengadaan;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class RekomendasiPengadaanExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles
{
    private array $rows = [];

    public function __construct(RekomendasiPengadaan $rekomendasi)
    {
        $rekomendasi->loadMissing([
            'details.barang:id,kode,nama,kategori_id,satuan_id',
            'details.barang.kategori:id_kategori,nama',
            'details.barang.satuan:id_satuan,nama',
        ]);

        foreach ($rekomendasi->details as $detail) {
            $qtyRek = (float) $detail->qty_rekomendasi;
            $hpp = (float) ($detail->estimasi_hpp ?? 0);
            $this->rows[] = [
                $detail->barang?->kode ?? '—',
                $detail->barang?->nama ?? '—',
                $detail->barang?->kategori?->nama ?? 'Umum',
                $detail->barang?->satuan?->nama ?? '—',
                (float) $detail->qty_stok_saat_laporan,
                $detail->minimum_stok !== null ? (float) $detail->minimum_stok : null,
                (float) ($detail->qty_pemakaian_periode ?? 0),
                $qtyRek,
                $hpp,
                round($qtyRek * $hpp, 2),
                $detail->alasan ?? '',
                $detail->catatan ?? '',
            ];
        }
    }

    public function headings(): array
    {
        return [
            'Kode Barang',
            'Nama Barang',
            'Kategori',
            'Satuan',
            'Stok Saat Laporan',
            'Minimum Stok',
            'Pemakaian Periode',
            'Qty Rekomendasi',
            'Estimasi HPP Unit',
            'Estimasi Nilai',
            'Alasan',
            'Catatan',
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnFormats(): array
    {
        return [
            'E' => '#,##0.####',
            'F' => '#,##0.####',
            'G' => '#,##0.####',
            'H' => '#,##0.####',
            'I' => '#,##0.00',
            'J' => '#,##0.00',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '145C54'],
                ],
            ],
        ];
    }
}
