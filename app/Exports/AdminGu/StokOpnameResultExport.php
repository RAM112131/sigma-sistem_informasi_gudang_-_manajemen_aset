<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use App\Exports\Concerns\AppliesExcelPrintSettings;
use App\Models\StokOpname;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class StokOpnameResultExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithStyles
{
    use AppliesExcelPrintSettings;

    private array $rows = [];

    public function __construct(
        StokOpname $opname,
        private readonly array $excelSettings = [],
    ) {
        $opname->loadMissing([
            'details' => static function ($query): void {
                $query->with(['barang:id,kode,nama,satuan_id', 'barang.satuan:id_satuan,nama'])
                    ->orderBy('id');
            },
        ]);

        foreach ($opname->details->values() as $index => $detail) {
            $sistem = (float) $detail->qty_sistem;
            $fisik = $detail->qty_fisik !== null ? (float) $detail->qty_fisik : null;
            $selisih = $fisik !== null ? round($fisik - $sistem, 4) : null;
            $hpp = (float) ($detail->hpp_referensi ?? 0);
            $nilai = $selisih !== null ? round($selisih * $hpp, 2) : null;
            $status = match (true) {
                $selisih === null => 'Belum dihitung',
                abs($selisih) < 0.0001 => 'Sesuai',
                $selisih < 0 => 'Kurang',
                default => 'Lebih',
            };

            $this->rows[] = [
                $index + 1,
                $detail->barang?->kode ?? '—',
                $detail->barang?->nama ?? '—',
                $detail->barang?->satuan?->nama ?? '—',
                $sistem,
                $fisik,
                $selisih,
                $hpp,
                $nilai,
                (string) ($detail->alasan_selisih ?? ''),
                $status,
            ];
        }
    }

    public function headings(): array
    {
        return [
            'No',
            'Kode Barang',
            'Nama Barang',
            'Satuan',
            'Saldo Sistem',
            'Qty Fisik',
            'Selisih Qty',
            'HPP Referensi',
            'Nilai Selisih (Rp)',
            'Alasan / Catatan',
            'Status',
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $this->applyExcelPrintSettings(
                    $event->sheet->getDelegate(),
                    $this->excelSettings,
                    1,
                    1,
                    'Hasil Stok Opname',
                );
            },
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnFormats(): array
    {
        return [
            'A' => '0',
            'E' => '#,##0.###',
            'F' => '#,##0.###',
            'G' => '+#,##0.###;-#,##0.###;0',
            'H' => '#,##0.00',
            'I' => '#,##0.00',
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
