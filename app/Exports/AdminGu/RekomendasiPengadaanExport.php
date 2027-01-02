<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use App\Exports\Concerns\AppliesExcelPrintSettings;
use App\Models\RekomendasiPengadaan;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class RekomendasiPengadaanExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithStyles, WithTitle
{
    use AppliesExcelPrintSettings;

    private const int HEADER_ROW = 7;

    private array $rows = [];

    private int $totalRow;

    public function __construct(
        private readonly RekomendasiPengadaan $rekomendasi,
        private readonly array $excelSettings = [],
    ) {
        $rekomendasi->loadMissing([
            'unitBisnis:id,nama',
            'creator:id,name',
            'details' => static fn ($query) => $query->orderBy('id'),
            'details.barang:id,kode,nama,kategori_id,satuan_id',
            'details.barang.kategori:id_kategori,nama',
            'details.barang.satuan:id_satuan,nama',
        ]);

        $statusLabel = match ($rekomendasi->status) {
            'final' => 'Selesai',
            'batal' => 'Batal',
            default => 'Draft',
        };

        $this->rows[] = ['PENGAJUAN KEBUTUHAN BARANG'];
        $this->rows[] = ['Unit Bisnis: '.($rekomendasi->unitBisnis?->nama ?? '—')];
        $this->rows[] = [
            'Nomor Dokumen',
            $rekomendasi->nomor_rekomendasi,
            '',
            'Tanggal',
            $rekomendasi->tanggal_laporan?->format('d/m/Y') ?? '—',
        ];
        $this->rows[] = [
            'Tujuan',
            $rekomendasi->tujuanLabel(),
            '',
            'Status',
            $statusLabel,
        ];
        $this->rows[] = [
            'Catatan',
            $rekomendasi->catatan ?: '—',
            '',
            'Dibuat Oleh',
            $rekomendasi->creator?->name ?? '—',
        ];
        $this->rows[] = [''];
        $this->rows[] = [
            'No.',
            'Kode Barang',
            'Nama Barang',
            'Kategori',
            'Satuan',
            'Stok Saat Laporan',
            'Minimum Stok',
            'Qty Pengajuan',
            'Estimasi HPP Unit',
            'Estimasi Nilai',
            'Alasan',
        ];

        $grandTotal = 0.0;
        foreach ($rekomendasi->details as $index => $detail) {
            $qty = (float) $detail->qty_rekomendasi;
            $hpp = (float) ($detail->estimasi_hpp ?? 0);
            $lineTotal = round($qty * $hpp, 2);
            $grandTotal += $lineTotal;

            $this->rows[] = [
                $index + 1,
                $detail->barang?->kode ?? '—',
                $detail->barang?->nama ?? '—',
                $detail->barang?->kategori?->nama ?? 'Umum',
                $detail->barang?->satuan?->nama ?? '—',
                (float) $detail->qty_stok_saat_laporan,
                $detail->minimum_stok !== null ? (float) $detail->minimum_stok : null,
                $qty,
                $hpp,
                $lineTotal,
                $detail->alasan ?? '',
            ];
        }

        $this->totalRow = count($this->rows) + 1;
        $this->rows[] = [
            'TOTAL ESTIMASI NILAI',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            round($grandTotal, 2),
            '',
        ];
    }

    public function title(): string
    {
        return 'Pengajuan Barang';
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnFormats(): array
    {
        return [
            'F' => '#,##0.##',
            'G' => '#,##0.##',
            'H' => '#,##0.##',
            'I' => '#,##0',
            'J' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '145C54']],
            ],
            2 => [
                'font' => ['size' => 10, 'color' => ['rgb' => '475569']],
            ],
            3 => [
                'font' => ['size' => 10],
            ],
            4 => [
                'font' => ['size' => 10],
            ],
            5 => [
                'font' => ['size' => 10],
            ],
            self::HEADER_ROW => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '145C54'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
            $this->totalRow => [
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F1F5F9'],
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:K1');
                $sheet->mergeCells('A2:K2');
                $sheet->mergeCells("A{$this->totalRow}:I{$this->totalRow}");

                $sheet->getStyle('A3:A5')->getFont()->setBold(true);
                $sheet->getStyle('D3:D5')->getFont()->setBold(true);

                $sheet->getStyle('A'.self::HEADER_ROW.':K'.$this->totalRow)->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => 'CBD5E1'],
                        ],
                    ],
                ]);

                $sheet->getStyle('A'.self::HEADER_ROW)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('A'.(self::HEADER_ROW + 1).':A'.($this->totalRow - 1))
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('F'.self::HEADER_ROW.':J'.$this->totalRow)
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("A{$this->totalRow}")
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                $sheet->getRowDimension(1)->setRowHeight(24);
                $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(22);
                $sheet->getRowDimension($this->totalRow)->setRowHeight(20);

                $this->applyExcelPrintSettings(
                    $sheet,
                    $this->excelSettings,
                    self::HEADER_ROW,
                    self::HEADER_ROW,
                    $this->title(),
                );
            },
        ];
    }
}
