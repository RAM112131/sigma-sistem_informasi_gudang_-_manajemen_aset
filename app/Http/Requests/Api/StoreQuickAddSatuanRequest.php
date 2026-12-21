<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\User;
use App\Services\MasterData\SatuanService;
use Illuminate\Foundation\Http\FormRequest;

final class StoreQuickAddSatuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('satuan.create');
    }

    protected function prepareForValidation(): void
    {
        $rawValue = null;
        $providedLongName = is_string($this->input('nama_panjang'))
            ? (string) $this->input('nama_panjang')
            : null;

        if (is_string($this->input('nama')) && trim((string) $this->input('nama')) !== '') {
            $rawValue = (string) $this->input('nama');
        } elseif (is_string($this->input('kode')) && trim((string) $this->input('kode')) !== '') {
            $rawValue = (string) $this->input('kode');
            if ($providedLongName === null && is_string($this->input('nama'))) {
                $providedLongName = (string) $this->input('nama');
            }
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
            'nama' => ['required', 'string', 'max:30'],
            'nama_panjang' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama satuan wajib diisi.',
            'nama.max' => 'Nama satuan maksimal 30 karakter.',
            'nama_panjang.max' => 'Nama panjang satuan maksimal 50 karakter.',
        ];
    }
}
