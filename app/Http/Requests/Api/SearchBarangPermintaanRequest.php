<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class SearchBarangPermintaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), 'barang.read');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['q' => trim((string) $this->input('q'))]);
    }
}
