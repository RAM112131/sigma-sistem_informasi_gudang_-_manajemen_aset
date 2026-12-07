<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Support\Authorization\PermissionAccess;

final class RemoveImportPreviewRowRequest extends MasterBarangImportRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.import');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'preview_token' => ['required', 'uuid'],
            'row_index' => ['required', 'integer', 'min:0'],
        ];
    }
}
