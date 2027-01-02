<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use App\Exports\Concerns\AppliesExcelPrintSettings;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class WarehouseMonthlyReportExport implements FromArray, WithColumnFormatting, WithColumnWidths, WithEvents, WithHeadings, WithPreCalculateFormulas, WithStyles, WithTitle
{
    use AppliesExcelPrintSettings;

    private array $rows;

    private array $headings;

    private array $numericColumns;

    private array $moneyColumns;

    private array $formulaColumns;

    private string $sheetTitle;

    public function __construct(
        array $report,
        array $filters,
        ?string $sheetTitle = null,
        private readonly array $excelSettings = [],
    ) {
        $this->sheetTitle = $this->resolveSheetTitle($filters, $sheetTitle);
        [$headings, $rows, $numericColumns, $moneyColumns, $formulaColumns] = match ($filters['tab']) {
            'matriks' => $this->matrixRows($report, $filters['matrix_mode']),
            'pengeluaran_matrix' => $this->dailyMatrixRows($report, $filters['matrix_mode']),
            'pemasukan' => match ($filters['view'] ?? 'dokumen') {
                'supplier' => $this->supplierRows($report),
                'matrix' => $this->dailyMatrixRows($report, $filters['matrix_mode']),
                default => $this->inboundRows($report),
            },
            'selisih' => $this->discrepancyRows($report),
            default => $this->mutationRows($report),
        };

        // Prepend 'No' column across all exported sheets and shift column indices by +1
        array_unshift($headings, 'No');
        $numberedRows = [];
        foreach ($rows as $index => $row) {
            array_unshift($row, $index + 1);
            $numberedRows[] = $row;
        }

        $this->headings = $headings;
        $this->numericColumns = array_map(static fn (int $col): int => $col + 1, $numericColumns);
        $this->moneyColumns = array_map(static fn (int $col): int => $col + 1, $moneyColumns);
        $this->formulaColumns = array_map(static fn (int $col): int => $col + 1, $formulaColumns);
        $this->rows = $this->withFormulaTotals($numberedRows);
    }

    public function title(): string
    {
        return mb_substr($this->sheetTitle, 0, 31);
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

    private function resolveSheetTitle(array $filters, ?string $override): string
    {
        if ($override !== null && trim($override) !== '') {
            return trim($override);
        }

        return match ($filters['tab'] ?? 'mutasi') {
            'matriks' => 'Per Divisi',
            'pengeluaran_matrix' => 'Pengeluaran Harian',
            'pemasukan' => match ($filters['view'] ?? 'supplier') {
                'supplier' => 'Ringkasan Barang',
                'matrix' => 'Penerimaan Harian',
                default => 'Daftar Dokumen',
            },
            'selisih' => 'Laporan Stok Opname',
            default => 'Laporan Persediaan',
        };
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function columnFormats(): array
    {
        $formats = [
            'A' => '0',
        ];
        foreach ($this->numericColumns as $column) {
            $letter = $this->columnLetter($column);
            if (in_array($column, $this->moneyColumns, true)) {
                $formats[$letter] = '#,##0;[Red]-#,##0';

                continue;
            }

            $hasDecimal = false;
            foreach ($this->rows as $rowIndex => $row) {
                if ($rowIndex === count($this->rows) - 1) {
                    continue;
                }
                $value = $row[$column - 1] ?? null;
                if (is_numeric($value) && abs((float) $value - round((float) $value)) > 0.00001) {
                    $hasDecimal = true;
                    break;
                }
            }

            $formats[$letter] = $hasDecimal
                ? '#,##0.###;[Red]-#,##0.###'
                : '#,##0;[Red]-#,##0';
        }

        return $formats;
    }

    public function columnWidths(): array
    {
        $widths = [];
        foreach ($this->headings as $index => $heading) {
            $column = $index + 1;
            $letter = $this->columnLetter($column);
            $label = mb_strtolower((string) $heading);

            $widths[$letter] = match (true) {
                $column === 1 && $label === 'no' => 6,
                str_contains($label, 'nama barang') => 36,
                str_contains($label, 'catatan'), str_contains($label, 'keterangan') => 28,
                str_contains($label, 'supplier'), str_contains($label, 'sumber') => 24,
                str_contains($label, 'kategori') => 26,
                str_contains($label, 'surat jalan'), str_contains($label, 'dokumen') => 20,
                str_contains($label, 'kode') => 15,
                str_contains($label, 'satuan') => 16,
                in_array($column, $this->moneyColumns, true) => 17,
                preg_match('/^\d{2}\s*\(/', $label) === 1 => 9,
                in_array($column, $this->numericColumns, true) => 13,
                default => max(14, min(26, mb_strlen((string) $heading) + 4)),
            };
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        $totalRow = count($this->rows) + 1;

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '145C54'],
                ],
            ],
            'A' => [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            $totalRow => [
                'font' => ['bold' => true],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN],
                ],
            ],
        ];
    }

    private function mutationRows(array $report): array
    {
        $headings = ['Kode SKU', 'Nama Barang', 'Kategori', 'Satuan', 'Qty Awal', 'Qty Masuk', 'Qty Keluar', 'Qty Kembali', 'Qty Akhir', 'HPP', 'Nilai Akhir'];
        $rows = array_map(static fn (array $item): array => [
            $item['kode'],
            $item['nama'],
            $item['kategori'] ?? 'Umum',
            $item['satuan'],
            (float) ($item['saldo_awal'] ?? 0),
            (float) ($item['masuk_store'] ?? 0) + (float) ($item['masuk_beli_umum'] ?? 0),
            (float) ($item['keluar_bersih'] ?? 0),
            (float) ($item['retur_layak'] ?? 0),
            (float) ($item['saldo_akhir'] ?? 0),
            (float) ($item['hpp'] ?? 0),
            (float) ($item['nilai_stok'] ?? 0),
        ], $report['items']);

        return [$headings, $rows, [5, 6, 7, 8, 9, 10, 11], [10, 11], [5, 6, 7, 8, 9, 11]];
    }

    private function matrixRows(array $report, string $mode): array
    {
        $headings = ['Kode SKU', 'Nama Barang', 'Kategori', 'Satuan'];
        $numericColumns = [];
        $moneyColumns = [];
        foreach ($report['divisions'] as $division) {
            $headings[] = $division['nama'].' ('.($mode === 'qty' ? 'Qty' : 'Rp').')';
            $numericColumns[] = count($headings);
            if ($mode === 'rupiah') {
                $moneyColumns[] = count($headings);
            }
        }
        $headings[] = 'Total Pemakaian Bersih';
        $numericColumns[] = count($headings);
        $formulaColumns = $numericColumns;
        $headings[] = 'Total Biaya (Rp)';
        $numericColumns[] = count($headings);
        $moneyColumns[] = count($headings);
        $formulaColumns[] = count($headings);

        $rows = [];
        foreach ($report['items'] as $item) {
            $row = [$item['kode'], $item['nama'], $item['kategori'] ?? 'Umum', $item['satuan']];
            foreach ($report['divisions'] as $division) {
                $row[] = $item['divisions'][$division['id']][$mode === 'qty' ? 'qty' : 'value'];
            }
            $row[] = $item['total_qty'];
            $row[] = $item['total_value'];
            $rows[] = $row;
        }

        return [$headings, $rows, $numericColumns, $moneyColumns, $formulaColumns];
    }

    private function dailyMatrixRows(array $report, string $mode): array
    {
        $daysInMonth = (int) ($report['days_in_month'] ?? 31);
        $headings = ['Kode SKU', 'Nama Barang', 'Kategori', 'Satuan'];
        $numericColumns = [];
        $moneyColumns = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $headings[] = str_pad((string) $day, 2, '0', STR_PAD_LEFT).' ('.($mode === 'qty' ? 'Qty' : 'Rp').')';
            $col = count($headings);
            $numericColumns[] = $col;
            if ($mode === 'rupiah') {
                $moneyColumns[] = $col;
            }
        }
        $headings[] = 'Total Qty';
        $totalQtyCol = count($headings);
        $numericColumns[] = $totalQtyCol;
        $headings[] = 'Total Nilai (Rp)';
        $totalValueCol = count($headings);
        $numericColumns[] = $totalValueCol;
        $moneyColumns[] = $totalValueCol;

        $rows = [];
        foreach ($report['items'] ?? [] as $item) {
            $row = [$item['kode'], $item['nama'], $item['kategori'], $item['satuan']];
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0];
                $row[] = $mode === 'qty' ? (float) $cell['qty'] : (float) $cell['value'];
            }
            $row[] = (float) $item['total_qty'];
            $row[] = (float) $item['total_value'];
            $rows[] = $row;
        }

        return [$headings, $rows, $numericColumns, $moneyColumns, $numericColumns];
    }

    private function supplierRows(array $report): array
    {
        $headings = ['Kode Barang', 'Nama Barang', 'Kategori', 'Satuan', 'Supplier / Sumber', 'No. Surat Jalan', 'Qty Surat Jalan', 'Qty Fisik', 'Qty Baik', 'Kurang', 'Lebih', 'Rusak', 'Masuk Stok', 'Ditahan (Overage)', 'Harga Unit (Rp)', 'Total Nilai (Rp)', 'Catatan'];
        $rows = array_map(static fn (array $item): array => [
            $item['kode'],
            $item['nama'],
            $item['kategori'] ?? 'Umum',
            $item['satuan'],
            $item['supplier_name'],
            implode(', ', $item['nomor_pengeluaran'] ?? []),
            (float) ($item['qty_receipt'] ?? 0),
            (float) ($item['qty_fisik'] ?? $item['qty_real'] ?? 0),
            (float) ($item['qty_baik'] ?? $item['qty_real'] ?? 0),
            (float) ($item['qty_kurang'] ?? 0),
            (float) ($item['qty_lebih'] ?? 0),
            (float) ($item['qty_rusak'] ?? 0),
            (float) ($item['qty_real'] ?? 0),
            (float) ($item['qty_ditahan'] ?? 0),
            (float) ($item['harga_unit'] ?? 0),
            (float) $item['total_value'],
            (string) ($item['catatan'] ?? ''),
        ], $report['items'] ?? []);

        return [$headings, $rows, [7, 8, 9, 10, 11, 12, 13, 14, 15, 16], [15, 16], [7, 8, 9, 10, 11, 12, 13, 14, 16]];
    }

    private function inboundRows(array $report): array
    {
        $headings = ['No. Dokumen', 'Tanggal Verifikasi', 'Sumber / Nama Supplier', 'No. Nota / Surat Jalan', 'Jumlah SKU', 'Kondisi Fisik', 'Total Nilai Masuk (Rp)', 'Catatan Tindak Lanjut / Klaim'];
        $rows = array_map(static fn (array $document): array => [
            $document['document_number'],
            $document['verified_at'],
            $document['source_name'],
            $document['reference_number'],
            $document['sku_count'],
            $document['physical_condition'],
            $document['total_value'],
            $document['follow_up'],
        ], $report['documents']);

        return [$headings, $rows, [5, 7], [7], [5, 7]];
    }

    private function discrepancyRows(array $report): array
    {
        $headings = ['Kode SKU', 'Nama Barang', 'Kategori', 'Satuan', 'Qty Sistem', 'Qty Fisik', 'Selisih', 'Nilai Selisih (Rp)', 'Catatan', 'Status', 'Persetujuan'];
        $rows = [];
        foreach ($report['opname_items'] as $item) {
            $rows[] = [
                $item['kode'],
                $item['nama'],
                $item['kategori'] ?? 'Umum',
                $item['satuan'],
                $item['saldo_sistem'],
                $item['stok_fisik'],
                $item['selisih_qty'],
                $item['selisih_nilai'],
                $item['catatan'],
                $item['hasil'] ?? '-',
                $item['status_label'] ?? 'Disetujui',
            ];
        }

        return [$headings, $rows, [5, 6, 7, 8], [8], [5, 6, 7, 8]];
    }

    private function withFormulaTotals(array $rows): array
    {
        $totalRow = array_fill(0, count($this->headings), null);
        $totalRow[0] = '';
        $totalRow[1] = 'TOTAL';
        $firstDataRow = 2;
        $lastDataRow = count($rows) + 1;

        foreach ($this->formulaColumns as $column) {
            $letter = $this->columnLetter($column);
            $totalRow[$column - 1] = $rows === []
                ? '=0'
                : "=SUM({$letter}{$firstDataRow}:{$letter}{$lastDataRow})";
        }

        $rows[] = $totalRow;

        return $rows;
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
