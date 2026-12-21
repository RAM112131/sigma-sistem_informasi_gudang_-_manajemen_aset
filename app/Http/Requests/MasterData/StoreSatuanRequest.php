<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Models\Satuan;
use App\Services\MasterData\SatuanService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSatuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), $this->isMethod('POST')
            ? 'satuan.create'
            : 'satuan.update');
    }

    protected function prepareForValidation(): void
    {
        $rawValue = null;
        $providedLongName = null;

        if (is_string($this->input('satuan_input')) && trim((string) $this->input('satuan_input')) !== '') {
            $rawValue = (string) $this->input('satuan_input');
            $providedLongName = is_string($this->input('nama_panjang'))
                ? (string) $this->input('nama_panjang')
                : (is_string($this->input('nama')) ? (string) $this->input('nama') : null);
        } elseif (is_string($this->input('nama')) && trim((string) $this->input('nama')) !== '') {
            $rawValue = (string) $this->input('nama');
            $providedLongName = is_string($this->input('nama_panjang'))
                ? (string) $this->input('nama_panjang')
                : null;
        } elseif (is_string($this->input('kode')) && trim((string) $this->input('kode')) !== '') {
            $rawValue = (string) $this->input('kode');
            $providedLongName = is_string($this->input('nama')) ? (string) $this->input('nama') : null;
        }

        if ($rawValue === null || trim($rawValue) === '') {
            return;
        }

        $resolved = SatuanService::resolveNames($rawValue, $providedLongName);

        $this->merge([
            'nama' => $resolved['nama'],
            'nama_panjang' => $resolved['nama_panjang'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'satuan_input' => ['nullable', 'string', 'max:100'],
            'nama' => [
                'required',
                'string',
                'max:30',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $short = mb_strtolower(trim((string) $value));
                    $long = mb_strtolower(trim((string) $this->input('nama_panjang', $value)));

                    if ($short === '') {
                        return;
                    }

                    $query = Satuan::withTrashed()
                        ->where(function ($query) use ($short, $long): void {
                            $query->whereRaw('LOWER(TRIM(nama)) = ?', [$short])
                                ->orWhereRaw('LOWER(TRIM(nama)) = ?', [$long])
                                ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$short])
                                ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$long]);
                        });

                    $satuan = $this->route('satuan');
                    if ($satuan instanceof Satuan) {
                        $query->whereKeyNot($satuan->getKey());
                    } elseif (is_int($satuan) || is_string($satuan)) {
                        $query->whereKeyNot($satuan);
                    }

                    if ($query->exists()) {
                        $fail('Satuan sudah terdaftar.');
                    }
                },
            ],
            'nama_panjang' => ['required', 'string', 'max:50'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.unique' => 'Satuan sudah terdaftar.',
            'nama.max' => 'Nama satuan maksimal 30 karakter.',
            'nama_panjang.max' => 'Nama panjang satuan maksimal 50 karakter.',
        ];
    }
}
