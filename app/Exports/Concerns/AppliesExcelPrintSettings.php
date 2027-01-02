<?php

declare(strict_types=1);

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait AppliesExcelPrintSettings
{
    /**
     * @param  array<string, mixed>  $settings
     */
    protected function applyExcelPrintSettings(
        Worksheet $sheet,
        array $settings,
        int $headingRowStart,
        int $headingRowEnd,
        string $sheetTitle,
    ): void {
        $paperSize = match ($settings['excel_ukuran_kertas'] ?? 'a4') {
            'letter' => PageSetup::PAPERSIZE_LETTER,
            'legal' => PageSetup::PAPERSIZE_LEGAL,
            default => PageSetup::PAPERSIZE_A4,
        };
        $orientation = ($settings['excel_orientasi'] ?? 'landscape') === 'portrait'
            ? PageSetup::ORIENTATION_PORTRAIT
            : PageSetup::ORIENTATION_LANDSCAPE;
        $fitToWidth = (bool) ($settings['excel_fit_to_width'] ?? true);

        $pageSetup = $sheet->getPageSetup();
        $pageSetup
            ->setPaperSize($paperSize)
            ->setOrientation($orientation)
            ->setFitToPage($fitToWidth)
            ->setFitToWidth($fitToWidth ? 1 : 0)
            ->setFitToHeight(0);

        if ((bool) ($settings['excel_ulangi_header'] ?? true)) {
            $pageSetup->setRowsToRepeatAtTopByStartAndEnd($headingRowStart, $headingRowEnd);
        }

        $company = $this->escapeExcelHeaderText((string) ($settings['excel_nama_perusahaan'] ?? ''));
        $title = $this->escapeExcelHeaderText((string) ($settings['excel_judul_header'] ?? $sheetTitle));
        $address = $this->escapeExcelHeaderText((string) ($settings['excel_alamat'] ?? ''));
        $footer = $this->escapeExcelHeaderText((string) ($settings['excel_footer_text'] ?? ''));

        $headerFooter = $sheet->getHeaderFooter();
        $headerFooter->setOddHeader(
            '&L&B'.$company.'&B&C'.$title.' — '.$this->escapeExcelHeaderText($sheetTitle).'&R'.$address,
        );
        $headerFooter->setOddFooter('&L'.$footer.'&CHalaman &P dari &N');
    }

    private function escapeExcelHeaderText(string $value): string
    {
        return str_replace('&', '&&', trim(str_replace(["\r", "\n"], ' ', $value)));
    }
}
