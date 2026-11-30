<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class ParseUnitStockExcelRequest extends FormRequest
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
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ];
    }
}
