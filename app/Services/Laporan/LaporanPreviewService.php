<?php

declare(strict_types=1);

namespace App\Services\Laporan;

use App\Exports\Sheets\LaporanTransaksiHarianSheet;
use App\Exports\Sheets\StokHarianSheet;
use InvalidArgumentException;

final class LaporanPreviewService
{
    private const BATAS_PREVIEW = 50;

    public function preview(
        string $jenis,
        string $periode,
        int $tanggal,
        bool $hanyaPerluRestock,
        LaporanQueryService $queryService,
        ?int $unitBisnisId = null,
    ): array {
        $sheet = match ($jenis) {
            'persediaan' => new StokHarianSheet($periode, $tanggal, $hanyaPerluRestock, $unitBisnisId),
            'penerimaan' => new LaporanTransaksiHarianSheet($periode, $tanggal, 'penerimaan', $unitBisnisId),
            'pengeluaran' => new LaporanTransaksiHarianSheet($periode, $tanggal, 'pengeluaran', $unitBisnisId),
            default => throw new InvalidArgumentException("Jenis laporan tidak dikenal: {$jenis}"),
        };

        if ($sheet instanceof StokHarianSheet) {
            $stokPreview = $queryService->stokPerTanggalPreview(
                $periode,
                $tanggal,
                $hanyaPerluRestock,
                self::BATAS_PREVIEW,
                $unitBisnisId,
            );
            $jumlahData = $stokPreview['jumlah_data'];
            $baris = collect($stokPreview['baris'])
                ->map(fn (mixed $row): array => $sheet->map($row))
                ->all();
        } else {
            $query = $sheet->query();
            $jumlahData = (clone $query)->count();
            $baris = $query
                ->limit(self::BATAS_PREVIEW)
                ->get()
                ->map(fn (mixed $row): array => $sheet->map($row))
                ->all();
        }

        return [
            'judul' => $sheet->headings()[0][0],
            'subjudul' => $sheet->headings()[1][0],
            'kolom' => $sheet->headings()[2],
            'baris' => $baris,
            'jumlah_data' => $jumlahData,
            'batas_preview' => self::BATAS_PREVIEW,
        ];
    }
}
