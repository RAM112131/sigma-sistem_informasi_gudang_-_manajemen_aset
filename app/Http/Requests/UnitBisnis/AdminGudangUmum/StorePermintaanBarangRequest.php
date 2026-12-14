<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StorePermintaanBarangRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'admin_gu.permintaan_barang.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nomor_pr' => ['nullable', 'string', 'max:50'],
            'divisi_peminta_id' => ['nullable', 'integer', $this->activeRequestingDivisiRule()],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.barang_id' => ['required', 'integer', 'distinct', $this->activeBarangRule()],
            'items.*.qty_diminta' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'items.*.catatan' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
