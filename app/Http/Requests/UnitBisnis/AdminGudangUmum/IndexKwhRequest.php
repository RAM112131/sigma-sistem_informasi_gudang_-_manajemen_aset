<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class IndexKwhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('kwh.read') ?? false;
    }

    public function rules(): array
    {
        return [
            'bulan' => ['nullable', 'date_format:Y-m'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }
}
