<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class SaveSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), $this->isMethod('POST')
            ? 'supplier.create'
            : 'supplier.update');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nama')) {
            $this->merge(['nama' => trim((string) $this->input('nama'))]);
        }
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:180'],
            'kontak' => ['nullable', 'string', 'max:120'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'is_aktif' => ['nullable', 'boolean'],
        ];
    }
}
