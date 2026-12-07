<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class ProcessUnitStockImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'admin_gu.stok.import');
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows');
        $rowsJson = $this->input('rows_json');

        if (! is_array($rows) && is_string($rowsJson) && trim($rowsJson) !== '') {
            $decoded = json_decode($rowsJson, true);
            if (is_array($decoded)) {
                $this->merge(['rows' => $decoded]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tanggal_acuan' => ['required', 'date'],
            'catatan_umum' => ['nullable', 'string', 'max:500'],
            'rows' => ['required', 'array', 'min:1', 'max:50000'],
            'rows.*' => ['required', 'array'],
            'rows.*.row' => ['nullable', 'integer', 'min:1'],
            'rows.*.kode_barang' => ['required', 'string', 'max:100'],
            'rows.*.nama_barang' => ['required', 'string', 'max:255'],
            'rows.*.kategori' => ['required', 'string', 'max:255'],
            'rows.*.satuan' => ['required', 'string', 'max:50'],
            'rows.*.qty' => ['required', 'integer', 'min:0'],
            'rows.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'rows.*.minimum_stok' => ['nullable', 'integer', 'min:0'],
            'rows.*.lokasi' => ['nullable', 'string', 'max:150'],
            'rows.*.catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
