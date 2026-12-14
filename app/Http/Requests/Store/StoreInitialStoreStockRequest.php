<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StoreInitialStoreStockRequest extends FormRequest
{
    use HasActiveMasterRules;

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
            'barang_id' => ['required', 'integer', $this->activeBarangRule()],
            'lokasi_id' => ['nullable', 'integer', $this->activeLokasiRule()],
            'qty' => ['required', 'numeric', 'min:0'],
            'minimum_stok' => ['nullable', 'numeric', 'min:0'],
            'tanggal_acuan' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
