<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class StoreKwhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('kwh.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'lwbp_meter' => ['required', 'numeric', 'min:0'],
            'wbp_meter' => ['required', 'numeric', 'min:0'],
            'ct_factor' => ['required', 'numeric', 'gt:0'],
            'tarif_lwbp' => ['required', 'numeric', 'min:0'],
            'tarif_wbp' => ['required', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
