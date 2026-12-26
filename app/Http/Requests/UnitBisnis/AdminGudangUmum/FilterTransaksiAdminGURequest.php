<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FilterTransaksiAdminGURequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => [
                'nullable',
                Rule::in(['draft', 'diperiksa', 'posted', 'reversed', 'dibatalkan', 'menunggu_rekonsiliasi']),
            ],
            'sumber' => ['nullable', Rule::in(['supplier', 'store', 'lainnya'])],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ];
    }
}
