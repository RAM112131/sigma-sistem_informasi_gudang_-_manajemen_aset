<?php

declare(strict_types=1);

namespace App\Imports;

use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class UnitStockRowsImport implements Import, WithMultipleSheets
{
    public const string SHEET_NAME = 'Stok Awal Unit';

    private readonly UnitStockRowsSheetImport $dataSheet;

    /** @param resource $stream */
    public function __construct(mixed $stream, private readonly string $sheetName)
    {
        $this->dataSheet = new UnitStockRowsSheetImport($stream);
    }

    /** @return array<string, Import> */
    public function sheets(): array
    {
        return [$this->sheetName => $this->dataSheet];
    }

    public function rowCount(): int
    {
        return $this->dataSheet->rowCount();
    }
}
