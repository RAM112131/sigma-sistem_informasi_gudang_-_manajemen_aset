<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Http\Requests\MasterData\Concerns\ResolvesMasterBarangUnitBisnis;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Validation\Rule;

final class ImportMasterBarangExcelRequest extends MasterBarangImportRequest
{
    use ResolvesMasterBarangUnitBisnis;

    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.import');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'unit_bisnis_ids' => $this->resolvedUnitBisnisIdsInput(),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:51200'],
            'unit_bisnis_ids' => ['required', 'array', 'min:1'],
            'unit_bisnis_ids.*' => ['integer', 'distinct', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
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
