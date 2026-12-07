<?php

declare(strict_types=1);

namespace App\Exports\Store;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class StoreStockTemplateExport implements Export, WithMultipleSheets
{
    /** @return list<Export> */
    public function sheets(): array
    {
        return [new StoreStockTemplateDataSheet];
    }
}
