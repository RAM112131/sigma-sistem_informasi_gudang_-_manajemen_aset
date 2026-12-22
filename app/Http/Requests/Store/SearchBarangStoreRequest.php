<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class SearchBarangStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), [
            'store_stok.read',
            'store.read',
            'store_pengeluaran.read',
            'store_pengeluaran.create',
            'store_pengeluaran.update',
            'store.distribusi',
        ]);
    }

    
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
