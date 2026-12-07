<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateStoreStokLokasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['store_stok.create']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lokasi_id' => ['nullable', 'integer', 'exists:lokasi_penyimpanan,id'],
            'minimum_stok' => ['required', 'numeric', 'min:0'],
            'hpp_terakhir' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
