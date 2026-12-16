<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Rule;

final class StoreUnitBisnisRequest extends SuperAdminRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('kode')) {
            $this->merge([
                'kode' => strtoupper(trim((string) $this->input('kode'))),
            ]);
        }

        if ($this->has('nama')) {
            $this->merge([
                'nama' => trim((string) $this->input('nama')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('unit_bisnis', 'kode')->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:150', Rule::unique('unit_bisnis', 'nama')->whereNull('deleted_at')],
            'jenis' => ['required', 'string', Rule::in(['store', 'gudang_umum'])],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_aktif' => ['required', 'boolean'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }
}
