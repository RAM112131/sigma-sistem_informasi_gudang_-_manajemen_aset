<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveDivisiPemintaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), $this->isMethod('POST')
            ? 'area.create'
            : 'area.update');
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'unit_bisnis_id' => ['required', 'integer', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
            'area_periode' => ['nullable', 'date_format:Y-m'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nama')) {
            $this->merge(['nama' => trim((string) $this->input('nama'))]);
        }
    }
}
