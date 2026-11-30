<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class AnalyzeUnitStockImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $u = $this->user();
        if (! $u) {
            return false;
        }

        return $u->canAny(['stokunitbisnis.create', 'stok_awal.import'])
            || ($u->hasAnyRole(['Recording Gudang Umum', 'recording_gudang_umum', 'Super Admin', 'super_admin'])
                && $u->getAllPermissions()->isEmpty());
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:50000'],
            'rows.*' => ['required', 'array'],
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
