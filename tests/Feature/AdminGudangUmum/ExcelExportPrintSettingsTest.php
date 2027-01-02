<?php

declare(strict_types=1);

namespace Tests\Feature\AdminGudangUmum;

use App\Exports\AdminGu\WarehouseMonthlyReportExport;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

final class ExcelExportPrintSettingsTest extends TestCase
{
    public function test_workbook_uses_saved_page_layout_and_header_footer_settings(): void
    {
        $settings = [
            'excel_nama_perusahaan' => 'PT Uji & Contoh',
            'excel_judul_header' => 'Laporan Gudang Umum',
            'excel_alamat' => 'Jl. Contoh 1',
            'excel_orientasi' => 'portrait',
            'excel_ukuran_kertas' => 'a4',
            'excel_fit_to_width' => true,
            'excel_ulangi_header' => true,
            'excel_footer_text' => 'Arsip internal',
        ];
        $export = new WarehouseMonthlyReportExport(
            ['items' => []],
            ['tab' => 'mutasi'],
            null,
            $settings,
        );
        $path = tempnam(sys_get_temp_dir(), 'sigma-xlsx-');

        self::assertNotFalse($path);

        try {
            file_put_contents($path, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();

            self::assertSame(PageSetup::ORIENTATION_PORTRAIT, $sheet->getPageSetup()->getOrientation());
            self::assertSame(PageSetup::PAPERSIZE_A4, $sheet->getPageSetup()->getPaperSize());
            self::assertTrue($sheet->getPageSetup()->getFitToPage());
            self::assertSame(1, $sheet->getPageSetup()->getFitToWidth());
            self::assertSame([1, 1], $sheet->getPageSetup()->getRowsToRepeatAtTop());
            self::assertStringContainsString('PT Uji && Contoh', $sheet->getHeaderFooter()->getOddHeader());
            self::assertStringContainsString('Arsip internal', $sheet->getHeaderFooter()->getOddFooter());

            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($path);
        }
    }
}
