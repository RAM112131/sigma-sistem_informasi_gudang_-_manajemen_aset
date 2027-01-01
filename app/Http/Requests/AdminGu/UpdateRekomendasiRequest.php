<?php

declare(strict_types=1);

namespace App\Http\Requests\AdminGu;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateRekomendasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $key => $item) {
            if (! is_array($item) || ! array_key_exists('qty_rekomendasi', $item)) {
                continue;
            }

            $items[$key]['qty_rekomendasi'] = self::normalizeDecimal($item['qty_rekomendasi']);
        }

        $this->merge(['items' => $items]);
    }

    private static function normalizeDecimal(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $clean = trim($value);
        if ($clean === '') {
            return $clean;
        }

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '.', $clean);
        }

        return $clean;
    }

    public function rules(): array
    {
        return [
            'tujuan' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.qty_rekomendasi' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'tujuan.string' => 'Tujuan pengajuan harus berupa teks.',
            'tujuan.max' => 'Tujuan pengajuan maksimal 120 karakter.',
            'catatan.string' => 'Catatan umum harus berupa teks.',
            'catatan.max' => 'Catatan umum maksimal 1000 karakter.',
            'items.array' => 'Format daftar barang tidak valid.',
            'items.*.qty_rekomendasi.required' => 'Qty pengajuan wajib diisi.',
            'items.*.qty_rekomendasi.numeric' => 'Qty pengajuan harus berupa angka (boleh memakai koma, contoh: 2,5).',
            'items.*.qty_rekomendasi.min' => 'Qty pengajuan tidak boleh kurang dari 0.',
            'items.*.qty_rekomendasi.decimal' => 'Qty pengajuan maksimal 4 angka di belakang koma.',
            'items.*.catatan.string' => 'Catatan barang harus berupa teks.',
            'items.*.catatan.max' => 'Catatan barang maksimal 500 karakter.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tujuan' => 'tujuan pengajuan',
            'catatan' => 'catatan umum',
            'items' => 'daftar barang',
            'items.*.qty_rekomendasi' => 'qty pengajuan',
            'items.*.catatan' => 'catatan barang',
        ];
    }
}
