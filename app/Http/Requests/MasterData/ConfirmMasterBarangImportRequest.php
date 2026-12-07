<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Http\Requests\MasterData\Concerns\ResolvesMasterBarangUnitBisnis;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Validation\Rule;

final class ConfirmMasterBarangImportRequest extends MasterBarangImportRequest
{
    use ResolvesMasterBarangUnitBisnis;

    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.import');
    }

    protected function prepareForValidation(): void
    {
        $merged = [
            'unit_bisnis_ids' => $this->resolvedUnitBisnisIdsInput(),
        ];

        if ($this->filled('rows_json') && ! $this->has('rows')) {
            $decoded = json_decode((string) $this->input('rows_json'), true);
            $merged['rows'] = is_array($decoded) ? $decoded : [];
        }

        $this->merge($merged);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'preview_token' => ['nullable', 'uuid'],
            'unit_bisnis_ids' => ['required', 'array', 'min:1'],
            'unit_bisnis_ids.*' => ['integer', 'distinct', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*' => ['required', 'array'],
            'rows.*.line' => ['required', 'integer', 'min:1'],
            'rows.*.kode_barang' => ['nullable', 'string', 'max:100'],
            'rows.*.nama_barang' => ['nullable', 'string', 'max:500'],
            'rows.*.kategori' => ['nullable', 'string', 'max:200'],
            'rows.*.satuan' => ['nullable', 'string', 'max:200'],
            'rows.*.deskripsi' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'unit_bisnis_ids.required' => $this->unitBisnisRequiredMessage(),
            'unit_bisnis_ids.min' => $this->unitBisnisRequiredMessage(),
        ];
    }
}
