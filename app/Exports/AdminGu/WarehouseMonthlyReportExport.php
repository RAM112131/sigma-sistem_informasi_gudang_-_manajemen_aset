<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class WarehouseMonthlyReportExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles
{
    private array $rows;

    private array $headings;

    private array $numericColumns;

    private array $moneyColumns;

    private array $formulaColumns;

    public function __construct(array $report, array $filters)
    {
        [$this->headings, $rows, $this->numericColumns, $this->moneyColumns, $this->formulaColumns] = match ($filters['tab']) {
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
        $this->rows = $this->withFormulaTotals($rows);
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
        $formats = [];
        foreach ($this->numericColumns as $column) {
            $formats[$this->columnLetter($column)] = in_array($column, $this->moneyColumns, true)
                ? '#,##0;[Red]-#,##0'
                : '#,##0.###;[Red]-#,##0.###';
        }

        return $formats;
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
        $headings = ['Kode SKU', 'Nama Barang', 'Satuan', 'Kategori', 'Saldo Awal', 'Masuk Store', 'Masuk Beli Umum', 'Keluar', 'Qty Kembali', 'Selisih Opname', 'Saldo Akhir', 'HPP Unit', 'Nilai Stok'];
        $rows = array_map(static fn (array $item): array => [
            $item['kode'], $item['nama'], $item['satuan'], $item['kategori'], $item['saldo_awal'],
            $item['masuk_store'], $item['masuk_beli_umum'], $item['keluar_bersih'], $item['retur_layak'] ?? 0,
            $item['selisih_opname'], $item['saldo_akhir'], $item['hpp'], $item['nilai_stok'],
        ], $report['items']);

        return [$headings, $rows, [5, 6, 7, 8, 9, 10, 11, 12, 13], [12, 13], [5, 6, 7, 8, 9, 10, 11, 13]];
    }

    private function matrixRows(array $report, string $mode): array
    {
        $headings = ['Kode SKU', 'Nama Barang', 'Satuan'];
        $numericColumns = [];
        $moneyColumns = [];
        foreach ($report['divisions'] as $division) {
            $headings[] = $division['nama'].' ('.($mode === 'qty' ? 'Qty' : 'Rp').')';
            $numericColumns[] = count($headings);
            if ($mode === 'rupiah') {
                $moneyColumns[] = count($headings);
            }
        }
        $headings[] = 'Total Pemakaian';
        $numericColumns[] = count($headings);
        $formulaColumns = $numericColumns;
        $headings[] = 'Total Biaya (Rp)';
        $numericColumns[] = count($headings);
        $moneyColumns[] = count($headings);
        $formulaColumns[] = count($headings);

        $rows = [];
        foreach ($report['items'] as $item) {
            $row = [$item['kode'], $item['nama'], $item['satuan']];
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
        $headings = ['Jenis Data', 'No. Dokumen', 'Divisi Pengembali', 'Kode SKU', 'Nama Barang', 'Satuan', 'Saldo Sistem', 'Stok Fisik / Qty Rusak', 'Selisih Qty', 'HPP Satuan (Rp)', 'Nilai Dampak (Rp)', 'Status', 'Keterangan'];
        $rows = [];
        foreach ($report['opname_items'] as $item) {
            $rows[] = [
                'Selisih Opname', '-', '-', $item['kode'], $item['nama'], $item['satuan'], $item['saldo_sistem'],
                $item['stok_fisik'], $item['selisih_qty'], $item['hpp'], $item['selisih_nilai'], 'Selesai', $item['catatan'],
            ];
        }
        foreach ($report['damaged_items'] as $item) {
            $rows[] = [
                'Pengembalian Barang Rusak', $item['document_number'], $item['source_name'], $item['kode'], $item['nama'], $item['satuan'], null,
                $item['damaged_qty'], null, $item['hpp'], $item['impact_value'], trim(($item['handling_status'] ?? 'Selesai').' (Riwayat saja)'), $item['note'],
            ];
        }

        return [$headings, $rows, [7, 8, 9, 10, 11], [10, 11], [7, 8, 9, 11]];
    }

    private function withFormulaTotals(array $rows): array
    {
        $totalRow = array_fill(0, count($this->headings), null);
        $totalRow[0] = 'GRAND TOTAL';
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
