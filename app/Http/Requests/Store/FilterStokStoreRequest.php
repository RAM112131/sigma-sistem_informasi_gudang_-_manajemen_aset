<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class FilterStokStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['store_stok.read', 'store.read']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
            'kategori_id' => ['nullable', 'integer'],
            'lokasi_id' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'in:aman,warning,kritis,critical'],
            'tab' => ['nullable', 'in:stok_saat_ini,lokasi_penyimpanan,import_data_awal'],
        ];
    }
}
