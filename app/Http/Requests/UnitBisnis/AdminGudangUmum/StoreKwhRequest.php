<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StoreKwhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'admin_gu.lembar_kerja.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tanggal_catat' => ['required', 'date'],
            'meter_lwbp' => ['required', 'numeric', 'min:0'],
            'meter_wbp' => ['required', 'numeric', 'min:0'],
            'ct_factor' => ['nullable', 'numeric', 'min:0'],
            'tarif_lwbp' => ['nullable', 'numeric', 'min:0'],
            'tarif_wbp' => ['nullable', 'numeric', 'min:0'],
            'nominal_lwbp' => ['nullable', 'numeric', 'min:0'],
            'nominal_wbp' => ['nullable', 'numeric', 'min:0'],
            'total_biaya' => ['nullable', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
