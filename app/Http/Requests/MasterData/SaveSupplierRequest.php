<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Models\Supplier;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        if ($this->has('kode')) {
            $kode = trim((string) $this->input('kode'));
            $this->merge(['kode' => $kode !== '' ? strtoupper($kode) : null]);
        }

        if ($this->has('nama')) {
            $this->merge(['nama' => trim((string) $this->input('nama'))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $supplier = $this->route('supplier');
        $supplierId = $supplier instanceof Supplier ? $supplier->getKey() : $supplier;

        return [
            'kode' => ['nullable', 'string', 'max:50', Rule::unique('suppliers', 'kode')->ignore($supplierId)->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:255'],
            'kontak' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'is_aktif' => ['nullable', 'boolean'],
        ];
    }
}
