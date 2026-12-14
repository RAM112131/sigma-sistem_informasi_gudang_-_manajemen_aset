<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Http\Requests\MasterData\Concerns\ResolvesMasterBarangUnitBisnis;
use App\Models\Barang;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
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
                Rule::unique('barangs', 'kode')->whereNull('deleted_at'),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'kategori_id' => ['required', Rule::exists('kategori_barangs', 'id')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
            'satuan_id' => ['required', Rule::exists('satuans', 'id')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
            'deskripsi' => ['nullable', 'string'],
            'unit_bisnis_ids' => ['nullable', 'array'],
            'unit_bisnis_ids.*' => ['integer', 'distinct', Rule::exists('unit_bisnis', 'id')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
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
                $normalizedCode = strtoupper(trim((string) $this->input('kode')));

                if (! $validator->errors()->has('kode') && $normalizedCode !== '') {
                    $sameCodeExists = Barang::query()
                        ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
                        ->exists();

                    if ($sameCodeExists) {
                        $validator->errors()->add(
                            'kode',
                            'Kode barang sudah digunakan (huruf besar/kecil dianggap sama). Gunakan kode barang yang berbeda.',
                        );
                    }
                }

                if ($validator->errors()->has('nama')) {
                    return;
                }

                $normalizedName = Str::lower(Str::squish((string) $this->input('nama')));
                $sameNameExists = Barang::query()
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                    ->exists();

                if ($sameNameExists) {
                    $validator->errors()->add(
                        'nama',
                        'Nama barang sudah ada di Master Barang (huruf besar/kecil dianggap sama).',
                    );
                }
            },
        ];
    }
}
