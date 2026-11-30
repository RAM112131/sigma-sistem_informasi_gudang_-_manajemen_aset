<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('supplier.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'nama' => ['required', 'string', 'max:255'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
