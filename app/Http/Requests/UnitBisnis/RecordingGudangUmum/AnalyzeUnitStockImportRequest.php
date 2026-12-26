<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class AnalyzeUnitStockImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'admin_gu.stok.import');
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:50000'],
            'rows.*' => ['required', 'array:row,kode_barang,nama_barang,kategori,satuan,qty,harga_satuan,minimum_stok,catatan'],
            'rows.*.row' => ['nullable', 'integer', 'min:1'],
            'rows.*.kode_barang' => ['nullable', 'string', 'max:100'],
            'rows.*.nama_barang' => ['nullable', 'string', 'max:255'],
            'rows.*.kategori' => ['nullable', 'string', 'max:255'],
            'rows.*.satuan' => ['nullable', 'string', 'max:50'],
            'rows.*.qty' => ['nullable', 'string', 'max:50'],
            'rows.*.harga_satuan' => ['nullable', 'string', 'max:50'],
            'rows.*.minimum_stok' => ['nullable', 'string', 'max:50'],
            'rows.*.catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
