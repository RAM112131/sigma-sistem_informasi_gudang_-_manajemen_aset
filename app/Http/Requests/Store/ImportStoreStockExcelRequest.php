<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class ImportStoreStockExcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['store_stok.create', 'stok_awal.import']);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:51200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file Excel yang ingin diunggah.',
            'file.file' => 'File tidak dapat dibaca. Pilih kembali file Excel dari perangkat Anda.',
            'file.mimes' => 'File harus berformat Excel .xlsx sesuai template resmi.',
            'file.extensions' => 'Nama file harus menggunakan ekstensi .xlsx.',
            'file.max' => 'Ukuran file maksimal 50 MB.',
        ];
    }
}
