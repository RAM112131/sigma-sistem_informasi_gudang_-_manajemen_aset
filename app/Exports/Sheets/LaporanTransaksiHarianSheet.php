<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Services\Laporan\LaporanQueryService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class LaporanTransaksiHarianSheet implements FromQuery, WithColumnWidths, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private int $baris = 0;

    public function __construct(
        private readonly string $periode,
        private readonly int $tanggal,
        private readonly string $jenis,
        private readonly ?int $unitBisnisId = null,
        private readonly ?string $judulSheet = null,
    ) {}

    public function title(): string
    {
        return $this->judulSheet ?? (string) $this->tanggal;
    }

    public function query(): Builder
    {
        $service = app(LaporanQueryService::class);

        return match ($this->jenis) {
            'penerimaan' => $service->penerimaanStore($this->periode, $this->tanggal, $this->unitBisnisId),
            'pengeluaran' => $service->pengeluaranStore($this->periode, $this->tanggal, $this->unitBisnisId),
        };
    }

    public function headings(): array
    {
        return [
            [$this->reportTitle()],
            ['Bulan: '.Carbon::parse($this->periode.'-01')->locale((string) config('app.locale'))->translatedFormat('F Y')],
            match ($this->jenis) {
                'penerimaan' => [
                    'No',
                    'Tanggal Terima',
                    'Nomor Penerimaan',
                    'Supplier / Sumber',
                    'Jenis Pembayaran',
                    'Pemesan',
                    'Pengambil / Kurir',
                    'Kode Barang',
                    'Nama Barang',
                    'Satuan',
                    'Qty Diterima',
                    'Qty Real',
                    'Qty Return',
                    'Qty Bersih',
                    'Harga per unit',
                    'Total harga',
                    'User / Pemakai',
                ],
                'pengeluaran' => [
                    'No',
                    'Tanggal Pengeluaran',
                    'Nomor Pengeluaran',
                    'Kode Barang',
                    'Nama Barang',
                    'Jenis Barang',
                    'Penerima / Bagian',
                    'Qty Keluar',
                    'Satuan',
                    'Harga per unit',
                    'Total harga',
                    'Sumber Pencatatan',
                    'No. Bukti Asal',
                    'Keterangan',
                ],
            },
        ];
    }

    private function reportTitle(): string
    {
        return match ($this->jenis) {
            'penerimaan' => 'LAPORAN PENERIMAAN STORE',
            'pengeluaran' => 'LAPORAN PENGELUARAN STORE',
        };
    }

    public function map(mixed $row): array
    {
        $nomor = ++$this->baris;

        return match ($this->jenis) {
            'penerimaan' => [
                $nomor,
                $this->formatDate($row->tanggal_diterima),
                $row->nomor_dokumen,
                $row->sumber,
                $row->metode_pembayaran ?: '-',
                $row->pemesan ?: '-',
                $row->pengambil_barang ?: '-',
                $row->kode_barang,
                $row->nama_barang,
                $row->satuan,
                $row->qty_receipt,
                $row->qty_real,
                $row->qty_return,
                $row->qty_bersih,
                $row->harga_satuan,
                $row->total_harga,
                $row->pemakai ?: '-',
            ],
            'pengeluaran' => [
                $nomor,
                $this->formatDate($row->tanggal),
                $row->nomor_dokumen,
                $row->kode_barang,
                $row->nama_barang,
                $row->kategori_barang ?: 'Umum',
                $this->penerimaLabel($row),
                $row->qty,
                $row->satuan,
                $row->harga_satuan,
                $row->total_harga,
                $this->sumberPencatatanLabel((string) ($row->sumber_pencatatan ?? '')),
                $row->nomor_bukti_asal ?: '-',
                $row->keterangan_detail ?: ($row->catatan ?: '-'),
            ],
        };
    }

    private function formatDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return Carbon::parse((string) $value)->format('d/m/Y');
    }

    private function penerimaLabel(mixed $row): string
    {
        return match ((string) ($row->jenis_penerima ?? '')) {
            'unit_bisnis' => (string) ($row->unit_tujuan ?: ($row->pemohon ?: 'Unit Bisnis')),
            'divisi' => (string) ($row->divisi_peminta ?: ($row->pemohon ?: 'Divisi / Area')),
            default => (string) ($row->pemohon ?: 'Karyawan'),
        };
    }

    private function sumberPencatatanLabel(string $sumber): string
    {
        return match ($sumber) {
            'bukti_kertas' => 'Bukti Kertas',
            'dokumen_internal' => 'Dokumen Internal',
            'impor_excel' => 'Impor Excel',
            default => $sumber !== '' ? $sumber : '-',
        };
    }

    public function columnWidths(): array
    {
        return match ($this->jenis) {
            'penerimaan' => [
                'A' => 6, 'B' => 16, 'C' => 24, 'D' => 28, 'E' => 18, 'F' => 22,
                'G' => 22, 'H' => 16, 'I' => 30, 'J' => 12, 'K' => 14, 'L' => 14,
                'M' => 14, 'N' => 14, 'O' => 18, 'P' => 18, 'Q' => 24,
            ],
            'pengeluaran' => [
                'A' => 6, 'B' => 18, 'C' => 24, 'D' => 16, 'E' => 30, 'F' => 22,
                'G' => 30, 'H' => 14, 'I' => 12, 'J' => 18, 'K' => 18, 'L' => 20,
                'M' => 18, 'N' => 32,
            ],
        };
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = $this->jenis === 'penerimaan' ? 'Q' : 'N';
        $lastRow = $sheet->getHighestRow();

        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->mergeCells("A2:{$lastColumn}2");
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("A2:{$lastColumn}2")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle("A3:{$lastColumn}3")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '145C54']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getStyle("A3:{$lastColumn}{$lastRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('145C54');
        $sheet->freezePane('A4');

        if ($this->jenis === 'penerimaan') {
            $sheet->getStyle("B4:B{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->getStyle("K4:N{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
            $sheet->getStyle("O4:P{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        }

        if ($this->jenis === 'pengeluaran') {
            $sheet->getStyle("B4:B{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->getStyle("H4:H{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
            $sheet->getStyle("J4:K{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        }

        return [];
    }
}
