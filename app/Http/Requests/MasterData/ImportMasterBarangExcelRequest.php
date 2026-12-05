<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Support\Authorization\PermissionAccess;

final class ImportMasterBarangExcelRequest extends MasterBarangImportRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.import');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:51200'],
        ];
    }
}
