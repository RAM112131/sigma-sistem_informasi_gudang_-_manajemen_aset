<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class SaveUnitLokasiPenyimpananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['admin_gu.stok.update', 'admin_gu.stok.import']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kode' => ['nullable', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:120'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_aktif' => ['nullable', 'boolean'],
        ];
    }
}
