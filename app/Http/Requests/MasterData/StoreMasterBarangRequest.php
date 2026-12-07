<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Http\Requests\MasterData\Concerns\ResolvesMasterBarangUnitBisnis;
use App\Models\MasterBarang;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreMasterBarangRequest extends FormRequest
{
    use ResolvesMasterBarangUnitBisnis;

    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.create');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'kode' => strtoupper(trim((string) $this->input('kode'))),
            'nama' => trim((string) $this->input('nama')),
            'unit_bisnis_ids' => $this->resolvedUnitBisnisIdsInput(),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kode' => [
                'required',
                'string',
                'max:50',
                Rule::unique('master_barangs', 'kode')->whereNull('deleted_at'),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'kategori_id' => ['required', Rule::exists('kategori_barangs', 'id')->where('is_aktif', true)],
            'satuan_id' => ['required', Rule::exists('satuans', 'id')->where('is_aktif', true)],
            'deskripsi' => ['nullable', 'string'],
            'unit_bisnis_ids' => ['required', 'array', 'min:1'],
            'unit_bisnis_ids.*' => ['integer', 'distinct', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'kode.unique' => 'Kode barang sudah digunakan. Gunakan kode barang yang berbeda.',
            'unit_bisnis_ids.required' => $this->unitBisnisRequiredMessage(),
            'unit_bisnis_ids.min' => $this->unitBisnisRequiredMessage(),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('nama')) {
                    return;
                }

                $normalizedName = mb_strtolower(trim((string) $this->input('nama')));
                $sameNameExists = MasterBarang::query()
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                    ->exists();

                if ($sameNameExists) {
                    $validator->errors()->add(
                        'nama',
                        'Nama barang sudah digunakan oleh Master Barang. Periksa data barang sebelum menggunakan kode berbeda.',
                    );
                }
            },
        ];
    }
}
