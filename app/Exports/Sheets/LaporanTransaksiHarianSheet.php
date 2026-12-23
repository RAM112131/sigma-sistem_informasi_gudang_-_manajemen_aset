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
                    'Nomor Penerimaan',
                    'Tanggal Terima',
                    'Supplier / Sumber',
                    'Pemesan',
                    'Pengambil / Kurir',
                    'Metode Pembayaran',
                    'Surat Jalan',
                    'Catatan Tindak Lanjut',
                    'Catatan Supplier',
                    'No. PR Eksternal',
                    'No. PO Eksternal',
                    'Kode Barang',
                    'Nama Barang',
                    'Satuan',
                    'Kondisi',
                    'Qty Diterima',
                    'Qty Real',
                    'Qty Rusak',
                    'Qty Kurang',
                    'Qty Lebih',
                    'Qty Return',
                    'Qty Bersih',
                    'Harga per unit',
                    'Total harga',
                    'User / Pemakai',
                    'Diterima Oleh',
                    'Catatan Barang',
                ],
                'pengeluaran' => [
                    'No',
                    'Nomor Pengeluaran',
                    'Tanggal Pengeluaran',
                    'Jenis Penerima',
                    'Penerima / Bagian',
                    'Pemohon',
                    'Petugas',
                    'Pelaksana Fisik',
                    'Dicatat Oleh',
                    'Diposting Oleh',
                    'Tanggal Diposting',
                    'Unit Peminta',
                    'Divisi / Area',
                    'Sumber Pencatatan',
                    'No. Bukti Asal',
                    'Tanggal Bukti Asal',
                    'Lampiran Bukti',
                    'Kode Barang',
                    'Nama Barang',
                    'Jenis Barang',
                    'Qty Keluar',
                    'Satuan',
                    'Harga per unit',
                    'Total harga',
                    'Kategori Penggunaan',
                    'Keterangan',
                    'Catatan',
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
                $row->nomor_dokumen,
                $this->formatDate($row->tanggal_diterima),
                $row->sumber,
                $row->pemesan ?: '-',
                $row->pengambil_barang ?: '-',
                $row->metode_pembayaran ?: '-',
                $this->suratJalanLabel($row->tanpa_surat_jalan),
                $row->alasan_tanpa_sj ?: '-',
                $row->catatan_header ?: '-',
                $row->nomor_pr_eksternal ?: '-',
                $row->nomor_po_eksternal ?: '-',
                $row->kode_barang,
                $row->nama_barang,
                $row->satuan,
                $row->kondisi ?: 'Baik',
                $row->qty_receipt,
                $row->qty_real,
                $row->qty_rusak,
                $row->qty_kurang,
                $row->qty_lebih,
                $row->qty_return,
                $row->qty_bersih,
                $row->harga_satuan,
                $row->total_harga,
                $row->pemakai ?: '-',
                $row->diterima_oleh ?? '-',
                $row->catatan_detail ?: '-',
            ],
            'pengeluaran' => [
                $nomor,
                $row->nomor_dokumen,
                $this->formatDate($row->tanggal),
                $this->jenisPenerimaLabel((string) ($row->jenis_penerima ?? '')),
                $this->penerimaLabel($row),
                $row->pemohon ?: '-',
                $row->petugas ?: ($row->pelaksana_fisik ?: '-'),
                $row->pelaksana_fisik ?: '-',
                $row->dicatat_oleh ?: '-',
                $row->posted_by ?: '-',
                $this->formatDateTime($row->posted_at),
                $row->unit_peminta_teks ?: '-',
                $row->divisi_peminta ?: '-',
                $this->sumberPencatatanLabel((string) ($row->sumber_pencatatan ?? '')),
                $row->nomor_bukti_asal ?: '-',
                $this->formatDate($row->tanggal_bukti_asal),
                $row->file_bukti_path ? basename((string) $row->file_bukti_path) : '-',
                $row->kode_barang,
                $row->nama_barang,
                $row->kategori_barang ?: 'Umum',
                $row->qty,
                $row->satuan,
                $row->harga_satuan,
                $row->total_harga,
                $this->kategoriPenggunaanLabel((string) ($row->kategori_penggunaan ?? '')),
                $row->keterangan_detail ?: '-',
                $row->catatan ?: '-',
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

    private function formatDateTime(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return Carbon::parse((string) $value)->format('d/m/Y H:i');
    }

    private function suratJalanLabel(mixed $belumAda): string
    {
        return (bool) $belumAda ? 'Belum ada' : 'Ada';
    }

    private function jenisPenerimaLabel(string $jenis): string
    {
        return match ($jenis) {
            'unit_bisnis' => 'Unit Bisnis',
            'divisi' => 'Divisi / Area',
            'karyawan' => 'Karyawan',
            default => $jenis !== '' ? ucfirst($jenis) : '-',
        };
    }

    private function penerimaLabel(mixed $row): string
    {
        return match ((string) ($row->jenis_penerima ?? '')) {
            'unit_bisnis' => (string) ($row->unit_tujuan ?: ($row->pemohon ?: 'Unit Bisnis')),
            'divisi' => (string) ($row->divisi_peminta ?: ($row->pemohon ?: 'Divisi / Area')),
            default => (string) ($row->pemohon ?: 'Karyawan'),
        };
    }

    private function kategoriPenggunaanLabel(string $kategori): string
    {
        return match ($kategori) {
            'belum_diklasifikasikan' => 'Belum Diklasifikasikan',
            'produksi' => 'Produksi',
            'teknisi' => 'Teknisi',
            'operasional' => 'Operasional',
            'lainnya' => 'Lainnya',
            default => $kategori !== '' ? ucfirst($kategori) : '-',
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
                'A' => 6, 'B' => 24, 'C' => 16, 'D' => 28, 'E' => 22, 'F' => 22,
                'G' => 18, 'H' => 14, 'I' => 28, 'J' => 28, 'K' => 18, 'L' => 18,
                'M' => 16, 'N' => 32, 'O' => 12, 'P' => 18, 'Q' => 14, 'R' => 14,
                'S' => 14, 'T' => 14, 'U' => 14, 'V' => 14, 'W' => 14, 'X' => 18,
                'Y' => 18, 'Z' => 22, 'AA' => 24, 'AB' => 28,
            ],
            'pengeluaran' => [
                'A' => 6, 'B' => 24, 'C' => 18, 'D' => 16, 'E' => 28, 'F' => 24,
                'G' => 22, 'H' => 22, 'I' => 22, 'J' => 22, 'K' => 18, 'L' => 24,
                'M' => 24, 'N' => 22, 'O' => 20, 'P' => 18, 'Q' => 24, 'R' => 18,
                'S' => 32, 'T' => 22, 'U' => 14, 'V' => 12, 'W' => 18, 'X' => 18,
                'Y' => 24, 'Z' => 32, 'AA' => 32,
            ],
        };
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = $this->jenis === 'penerimaan' ? 'AB' : 'AA';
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
            $sheet->getStyle("C4:C{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->getStyle("Q4:W{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
            $sheet->getStyle("X4:Y{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        }

        if ($this->jenis === 'pengeluaran') {
            $sheet->getStyle("C4:C{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->getStyle("K4:K{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
            $sheet->getStyle("P4:P{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->getStyle("U4:U{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.####');
            $sheet->getStyle("W4:X{$lastRow}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        }

        return [];
    }
}
