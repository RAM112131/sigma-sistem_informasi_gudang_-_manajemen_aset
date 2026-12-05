<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\UnitBisnis;
use Illuminate\Validation\Rule;

final class UpdateUnitBisnisRequest extends SuperAdminRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $unitBisnis = $this->route('unitBisnis');
        $unitId = $unitBisnis instanceof UnitBisnis ? $unitBisnis->getKey() : $unitBisnis;

        return [
            'nama' => ['required', 'string', 'max:255', Rule::unique('unit_bisnis', 'nama')->ignore($unitId)->whereNull('deleted_at')],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_aktif' => ['required', 'boolean'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }
}
