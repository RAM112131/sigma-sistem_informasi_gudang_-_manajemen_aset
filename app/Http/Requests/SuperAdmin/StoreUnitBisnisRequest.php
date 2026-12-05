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
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:50', Rule::unique('unit_bisnis', 'kode')->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', 'string', Rule::in(['store', 'gudang_umum', 'operasional'])],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_aktif' => ['required', 'boolean'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }
}

