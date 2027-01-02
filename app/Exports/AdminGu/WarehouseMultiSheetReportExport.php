<?php

declare(strict_types=1);

namespace App\Exports\AdminGu;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;

final class WarehouseMultiSheetReportExport implements Export, WithMultipleSheets, WithPreCalculateFormulas
{
    /**
     * @param  array<int, WarehouseMonthlyReportExport>  $sheets
     */
    public function __construct(
        private readonly array $sheets,
    ) {}

    /**
     * @return array<int, WarehouseMonthlyReportExport>
     */
    public function sheets(): array
    {
        return $this->sheets;
    }
}
