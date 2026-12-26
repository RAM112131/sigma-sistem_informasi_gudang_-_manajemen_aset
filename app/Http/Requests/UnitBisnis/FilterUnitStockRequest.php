<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class FilterUnitStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), [
            'admin_gu.stok.read',
            'admin_gu.stok.import',
            'admin_gu.stok.export',
            'admin_gu.stok.update',
            'admin_gu.stok.delete',
            'recording_gu.stok.read',
        ]);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
            'kategori_id' => ['nullable', 'integer'],
            'lokasi_id' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'in:aman,warning,kritis,critical'],
            'tab' => ['nullable', 'in:stok_saat_ini,kartu_stok,saldo_awal,lokasi_penyimpanan,import_data_awal'],
        ];
    }
}
