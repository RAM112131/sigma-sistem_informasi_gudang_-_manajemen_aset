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

final class UpdateMasterBarangRequest extends FormRequest
{
    use ResolvesMasterBarangUnitBisnis;

    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.update');
    }

    protected function prepareForValidation(): void
    {
        $merged = [
            'kode' => strtoupper(trim((string) $this->input('kode'))),
            'nama' => trim((string) $this->input('nama')),
        ];

        if ($this->isSuperAdminActor()) {
            $merged['unit_bisnis_ids'] = $this->resolvedUnitBisnisIdsInput();
        }

        $this->merge($merged);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kode' => [
                'required',
                'string',
                'max:50',
                Rule::unique('barangs', 'kode')
                    ->ignore($this->route('masterBarang'))
                    ->whereNull('deleted_at'),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'kategori_id' => ['required', Rule::exists('kategori_barangs', 'id')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
            'satuan_id' => ['required', Rule::exists('satuans', 'id')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
            'deskripsi' => ['nullable', 'string'],
            'is_aktif' => ['required', 'boolean'],
            'unit_bisnis_ids' => ['sometimes', 'nullable', 'array'],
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
                $masterBarang = $this->route('masterBarang');
                $currentId = $masterBarang instanceof Barang ? $masterBarang->getKey() : $masterBarang;
                $normalizedCode = strtoupper(trim((string) $this->input('kode')));

                if (! $validator->errors()->has('kode') && $normalizedCode !== '') {
                    $sameCodeExists = Barang::query()
                        ->where('id', '!=', $currentId)
                        ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
                        ->exists();

                    if ($sameCodeExists) {
                        $validator->errors()->add(
                            'kode',
                            'Kode barang sudah digunakan oleh barang lain (huruf besar/kecil dianggap sama).',
                        );
                    }
                }

                if ($validator->errors()->has('nama')) {
                    return;
                }

                $normalizedName = Str::lower(Str::squish((string) $this->input('nama')));

                $sameNameExists = Barang::query()
                    ->where('id', '!=', $currentId)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                    ->exists();

                if ($sameNameExists) {
                    $validator->errors()->add(
                        'nama',
                        'Nama barang sudah digunakan oleh Master Barang lain (huruf besar/kecil dianggap sama).',
                    );
                }
            },
        ];
    }
}
