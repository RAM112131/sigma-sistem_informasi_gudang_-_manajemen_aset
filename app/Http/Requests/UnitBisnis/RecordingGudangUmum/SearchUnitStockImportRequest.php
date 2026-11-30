<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class SearchUnitStockImportRequest extends FormRequest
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

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:1', 'max:150'],
            'field' => ['nullable', 'string', 'in:kode_barang,nama_barang'],
            'gudang_id' => ['nullable', 'integer'],
        ];
    }
}
