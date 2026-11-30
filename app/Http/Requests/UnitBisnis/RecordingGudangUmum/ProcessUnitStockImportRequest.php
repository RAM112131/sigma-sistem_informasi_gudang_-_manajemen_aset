<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class ProcessUnitStockImportRequest extends FormRequest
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
            'tanggal_acuan' => ['required', 'date'],
            'catatan_umum' => ['nullable', 'string', 'max:500'],
            'rows' => ['required', 'array', 'min:1', 'max:50000'],
            'rows.*.row' => ['nullable', 'integer', 'min:1'],
            'rows.*.kode_barang' => ['required', 'string'],
            'rows.*.nama_barang' => ['required', 'string'],
            'rows.*.kategori' => ['required', 'string'],
            'rows.*.satuan' => ['required', 'string'],
            'rows.*.qty' => ['required', 'integer', 'min:0'],
            'rows.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'rows.*.minimum_stok' => ['nullable', 'integer', 'min:0'],
            'rows.*.catatan' => ['nullable', 'string'],
        ];
    }
}
