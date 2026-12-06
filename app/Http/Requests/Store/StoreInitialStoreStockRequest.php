<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StoreInitialStoreStockRequest extends FormRequest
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
            'barang_id' => ['required', 'integer', 'exists:barangs,id'],
            'lokasi_id' => ['nullable', 'integer', 'exists:lokasi_penyimpanan,id'],
            'qty' => ['required', 'numeric', 'min:0'],
            'harga_awal' => ['nullable', 'numeric', 'min:0'],
            'minimum_stok' => ['nullable', 'numeric', 'min:0'],
            'tanggal_acuan' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
