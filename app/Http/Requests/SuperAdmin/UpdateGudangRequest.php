<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\Gudang;
use Illuminate\Validation\Rule;

final class UpdateGudangRequest extends SuperAdminRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $gudang = $this->route('gudang');
        abort_unless($gudang instanceof Gudang, 404);

        return [
            'kode' => ['required', 'string', 'max:50', Rule::unique('gudangs', 'kode')->ignore($gudang)],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in([
                'holding',
                'global_master',
                'gudang_store',
                'unit_bisnis',
                'gudang_sukahati',
                'gudang_umum',
            ])],
            'is_aktif' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $kode = $this->input('kode');
        if (is_string($kode)) {
            $this->merge(['kode' => mb_strtoupper(trim($kode))]);
        }

        if ($this->has('is_aktif')) {
            $this->merge(['is_aktif' => $this->boolean('is_aktif')]);
        }
    }
}
