<?php

declare(strict_types=1);

namespace App\Http\Requests\AdminGu;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRekomendasiRequest extends FormRequest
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
            'tanggal_laporan' => ['nullable', 'date_format:Y-m-d'],
            'periode_awal' => ['nullable', 'date_format:Y-m-d'],
            'periode_akhir' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:periode_awal'],
            'tujuan' => ['nullable', 'string', 'max:120'],
            'submit_action' => ['nullable', Rule::in(['draft', 'final'])],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.selected' => ['nullable', 'boolean'],
            'items.*.qty_rekomendasi' => ['exclude_unless:items.*.selected,1,true', 'required', 'numeric', 'min:0.0001', 'decimal:0,4'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal_laporan.date_format' => 'Format tanggal dokumen tidak valid.',
            'periode_awal.date_format' => 'Format tanggal awal analisis tidak valid.',
            'periode_akhir.date_format' => 'Format tanggal akhir analisis tidak valid.',
            'periode_akhir.after_or_equal' => 'Tanggal akhir analisis harus sama atau setelah tanggal awal.',
            'tujuan.string' => 'Tujuan pengajuan harus berupa teks.',
            'tujuan.max' => 'Tujuan pengajuan maksimal 120 karakter.',
            'submit_action.in' => 'Pilihan aksi simpan tidak valid.',
            'catatan.string' => 'Catatan umum harus berupa teks.',
            'catatan.max' => 'Catatan umum maksimal 1000 karakter.',
            'items.array' => 'Format daftar barang tidak valid.',
            'items.*.selected.boolean' => 'Pilihan barang tidak valid.',
            'items.*.qty_rekomendasi.required' => 'Qty pengajuan untuk barang yang dipilih wajib diisi.',
            'items.*.qty_rekomendasi.numeric' => 'Qty pengajuan harus berupa angka (boleh memakai koma, contoh: 2,5).',
            'items.*.qty_rekomendasi.min' => 'Qty pengajuan untuk barang yang dipilih harus lebih dari 0.',
            'items.*.qty_rekomendasi.decimal' => 'Qty pengajuan maksimal 4 angka di belakang koma.',
            'items.*.catatan.string' => 'Catatan barang harus berupa teks.',
            'items.*.catatan.max' => 'Catatan barang maksimal 500 karakter.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tanggal_laporan' => 'tanggal dokumen',
            'periode_awal' => 'tanggal awal analisis',
            'periode_akhir' => 'tanggal akhir analisis',
            'tujuan' => 'tujuan pengajuan',
            'catatan' => 'catatan umum',
            'items' => 'daftar barang',
            'items.*.selected' => 'pilihan barang',
            'items.*.qty_rekomendasi' => 'qty pengajuan',
            'items.*.catatan' => 'catatan barang',
        ];
    }
}
