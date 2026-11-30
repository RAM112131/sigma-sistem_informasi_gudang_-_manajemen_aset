<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FilterPermintaanStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['store_pengeluaran.read', 'store.distribusi']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['baru', 'diproses', 'selesai', 'ditolak'])],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
