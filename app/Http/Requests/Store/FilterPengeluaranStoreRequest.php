<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class FilterPengeluaranStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), [
            'store_pengeluaran.read',
            'store_pengeluaran.create',
            'store_pengeluaran.update',
            'store.distribusi',
        ]);
    }

    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'in:langsung,pemindahan,histori,permintaan'],
            'status' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
            'tgl_awal' => ['nullable', 'date'],
            'tgl_akhir' => ['nullable', 'date'],
        ];
    }
}
