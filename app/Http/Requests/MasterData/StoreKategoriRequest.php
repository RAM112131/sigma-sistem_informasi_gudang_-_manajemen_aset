<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Models\KategoriBarang;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StoreKategoriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), $this->isMethod('POST')
            ? 'kategori.create'
            : 'kategori.update');
    }

    protected function prepareForValidation(): void
    {
        $nama = $this->input('nama');

        if (is_string($nama)) {
            $this->merge([
                'nama' => trim((string) preg_replace('/\s+/u', ' ', $nama)),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = mb_strtolower(trim((string) $value));

                    if ($normalized === '') {
                        return;
                    }

                    $query = KategoriBarang::withTrashed()
                        ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalized]);

                    $current = $this->route('kategori');
                    if ($current instanceof KategoriBarang) {
                        $query->whereKeyNot($current->getKey());
                    } elseif (is_int($current) || is_string($current)) {
                        $query->whereKeyNot($current);
                    }

                    if ($query->exists()) {
                        $fail('Nama kategori sudah ada.');
                    }
                },
            ],
            'deskripsi' => ['nullable', 'string', 'max:200'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.unique' => 'Nama kategori sudah ada.',
        ];
    }
}
