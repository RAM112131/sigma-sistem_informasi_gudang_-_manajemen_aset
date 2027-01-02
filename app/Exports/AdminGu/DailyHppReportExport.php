<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use App\Exports\Concerns\AppliesExcelPrintSettings;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class DailyHppReportExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithStyles
{
    use AppliesExcelPrintSettings;

    private array $rows = [];

    private array $headings = [];

    private array $numericColumns = [];

    private array $moneyColumns = [];

    private string $sheetTitle;

    public function __construct(
        string $mode,
        array $payload,
        private readonly array $excelSettings = [],
    ) {
        $this->sheetTitle = $mode === 'bulanan' ? 'HPP Bulanan' : 'HPP Harian';

        if ($mode === 'bulanan') {
            $this->buildMonthly($payload['days'] ?? [], $payload['totals'] ?? []);
        } else {
            $this->buildDaily($payload['rows'] ?? []);
        }
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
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
                    $this->sheetTitle,
                );
            },
        ];
    }

    public function columnFormats(): array
    {
        $formats = [];
        foreach ($this->numericColumns as $col) {
            $letter = $this->columnLetter($col);
            $formats[$letter] = in_array($col, $this->moneyColumns, true)
                ? '#,##0.00;[Red]-#,##0.00'
                : '#,##0.####;[Red]-#,##0.####';
        }

        return $formats;
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '145C54'],
                ],
            ],
        ];

        $lastRow = count($this->rows) + 1;
        if ($lastRow > 1 && ($this->rows[count($this->rows) - 1][0] ?? null) === 'TOTAL') {
            $styles[$lastRow] = [
                'font' => ['bold' => true],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN],
                ],
            ];
        }

        return $styles;
    }

    private function buildDaily(iterable $histories): void
    {
        $this->headings = [
            'Kode Barang',
            'Nama Barang',
            'Kategori',
            'Status Tanggal',
            'Qty Awal',
            'HPP Awal',
            'Nilai Awal',
            'Qty Masuk',
            'Harga Rata-rata Masuk',
            'Nilai Masuk',
            'Qty Koreksi',
            'Nilai Koreksi',
            'Qty Tersedia',
            'Nilai Tersedia',
            'HPP Harian',
            'Qty Keluar',
            'Nilai Keluar',
            'Qty Akhir',
            'HPP Akhir',
            'Nilai Akhir',
            'Qty Fisik Opname',
            'Selisih Qty Opname',
            'Nilai Selisih Opname',
            'Multi-Harga Harian',
        ];
        $this->numericColumns = range(5, 23);
        $this->moneyColumns = [6, 7, 9, 10, 12, 14, 15, 17, 19, 20, 23];

        $totals = array_fill(0, 10, 0.0);
        foreach ($histories as $history) {
            $isCarry = (bool) $history->getAttribute('is_carry_forward');
            $this->rows[] = [
                $history->barang?->kode ?? 'Diarsipkan',
                $history->barang?->nama ?? 'Barang tidak tersedia',
                $history->barang?->kategori?->nama ?? 'Umum',
                $isCarry ? 'Saldo dari '.$history->tanggal_efektif->format('d/m/Y') : 'Dihitung',
                (float) $history->qty_awal,
                (float) $history->hpp_awal,
                (float) $history->nilai_awal,
                (float) $history->qty_beli,
                $history->cost_vlookup !== null ? (float) $history->cost_vlookup : null,
                (float) $history->nilai_beli,
                (float) $history->qty_koreksi,
                (float) $history->nilai_koreksi,
                (float) $history->qty_tersedia,
                (float) $history->nilai_tersedia,
                (float) $history->hpp_harian,
                (float) $history->qty_keluar,
                (float) $history->nilai_keluar,
                (float) $history->qty_akhir,
                (float) $history->hpp_harian,
                (float) $history->nilai_akhir,
                $history->qty_fisik_opname !== null ? (float) $history->qty_fisik_opname : null,
                $history->selisih_qty_opname !== null ? (float) $history->selisih_qty_opname : null,
                $history->nilai_selisih_opname !== null ? (float) $history->nilai_selisih_opname : null,
                $history->has_multi_cost_warning ? 'Ya' : 'Tidak',
            ];

            $totals[0] += (float) $history->qty_awal;
            $totals[1] += (float) $history->nilai_awal;
            $totals[2] += (float) $history->qty_beli;
            $totals[3] += (float) $history->nilai_beli;
            $totals[4] += (float) $history->qty_koreksi;
            $totals[5] += (float) $history->nilai_koreksi;
            $totals[6] += (float) $history->qty_keluar;
            $totals[7] += (float) $history->nilai_keluar;
            $totals[8] += (float) $history->qty_akhir;
            $totals[9] += (float) $history->nilai_akhir;
        }

        if ($this->rows !== []) {
            $this->rows[] = [
                'TOTAL', '', '', '',
                $totals[0], null, $totals[1],
                $totals[2], null, $totals[3],
                $totals[4], $totals[5],
                null, null, null,
                $totals[6], $totals[7],
                $totals[8], null, $totals[9],
                null, null, null, '',
            ];
        }
    }

    private function buildMonthly(array $days, array $totals): void
    {
        $this->headings = [
            'Tanggal',
            'Barang Bermutasi',
            'Barang Masuk',
            'Nilai Masuk',
            'Nilai Koreksi',
            'Barang Keluar',
            'Nilai Keluar (HPP)',
            'Barang Multi-Harga',
        ];
        $this->numericColumns = range(2, 8);
        $this->moneyColumns = [4, 5, 7];

        foreach ($days as $day) {
            $this->rows[] = [
                Carbon::parse($day['tanggal'])->format('d/m/Y'),
                (int) $day['sku_count'],
                (int) ($day['masuk_count'] ?? 0),
                (float) $day['nilai_beli'],
                (float) $day['nilai_koreksi'],
                (int) ($day['keluar_count'] ?? 0),
                (float) $day['nilai_keluar'],
                (int) $day['warning_count'],
            ];
        }

        if ($this->rows !== []) {
            $this->rows[] = [
                'TOTAL',
                (int) ($totals['sku_mutasi_total'] ?? 0),
                (int) ($totals['masuk_count'] ?? 0),
                (float) ($totals['nilai_beli'] ?? 0),
                (float) ($totals['nilai_koreksi'] ?? 0),
                (int) ($totals['keluar_count'] ?? 0),
                (float) ($totals['nilai_keluar'] ?? 0),
                (int) ($totals['warning_count'] ?? 0),
            ];
        }
    }

    private function columnLetter(int $column): string
    {
        $letter = '';
        while ($column > 0) {
            $remainder = ($column - 1) % 26;
            $letter = chr(65 + $remainder).$letter;
            $column = intdiv($column - 1, 26);
        }

        return $letter;
    }
}
