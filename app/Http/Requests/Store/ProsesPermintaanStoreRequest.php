<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class ProsesPermintaanStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['store_pengeluaran.create', 'store.distribusi']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nomor_keluar' => ['nullable', 'string', 'max:60'],
            'qty_dialokasikan' => ['required', 'array', 'min:1', 'max:100'],
            'qty_dialokasikan.*' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ];
    }
}
