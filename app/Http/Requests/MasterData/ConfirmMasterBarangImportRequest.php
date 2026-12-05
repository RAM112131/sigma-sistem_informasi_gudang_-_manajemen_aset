<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Validation\Rule;

final class ConfirmMasterBarangImportRequest extends MasterBarangImportRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.import');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'unit_bisnis_ids' => ['nullable', 'array'],
            'unit_bisnis_ids.*' => ['integer', 'distinct', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*' => ['required', 'array'],
            'rows.*.line' => ['required', 'integer', 'min:1'],
            'rows.*.kode_barang' => ['nullable', 'string', 'max:100'],
            'rows.*.nama_barang' => ['nullable', 'string', 'max:500'],
            'rows.*.kategori' => ['nullable', 'string', 'max:200'],
            'rows.*.satuan' => ['nullable', 'string', 'max:200'],
            'rows.*.deskripsi' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
