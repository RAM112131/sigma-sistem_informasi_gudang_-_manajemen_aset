<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use Illuminate\Foundation\Http\FormRequest;

abstract class MasterBarangImportRequest extends FormRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file Excel yang ingin diperiksa.',
            'file.file' => 'File tidak dapat dibaca. Pilih kembali file Excel dari perangkat Anda.',
            'file.mimes' => 'File harus berformat Excel .xlsx.',
            'file.extensions' => 'Nama file harus menggunakan ekstensi .xlsx.',
            'file.max' => 'Ukuran file maksimal 50 MB.',
            'preview_token.required' => 'Sesi pratinjau impor tidak ditemukan. Unggah ulang file Excel Anda.',
            'preview_token.required_without' => 'Sesi pratinjau impor tidak ditemukan. Unggah ulang file Excel Anda.',
            'preview_token.uuid' => 'Token pratinjau impor tidak valid. Unggah ulang file Excel Anda.',
            'row_index.required' => 'Baris yang akan dihapus tidak ditemukan.',
            'row_index.integer' => 'Indeks baris yang akan dihapus tidak valid.',
            'row_index.min' => 'Indeks baris yang akan dihapus tidak valid.',
            'rows.required_without' => 'Belum ada data barang yang dapat diperiksa.',
            'rows.required' => 'Belum ada data barang yang dapat diperiksa.',
            'rows.array' => 'Data barang tidak terbaca. Silakan tinjau ulang data Anda.',
            'rows.min' => 'Tambahkan setidaknya satu baris barang untuk diperiksa.',
            'rows.*.required' => 'Salah satu baris barang tidak terbaca. Silakan tinjau ulang data Anda.',
            'rows.*.array' => 'Format salah satu baris barang tidak sesuai. Silakan tinjau ulang data Anda.',
            'rows.*.line.required' => 'Nomor baris sumber tidak terbaca. Silakan tinjau ulang data.',
            'rows.*.line.integer' => 'Nomor baris sumber tidak valid. Silakan mulai ulang pemeriksaan data.',
            'rows.*.line.min' => 'Nomor baris sumber tidak valid. Silakan mulai ulang pemeriksaan data.',
            'rows.*.kode_barang.string' => 'Kode barang harus berupa teks.',
            'rows.*.kode_barang.max' => 'Kode barang pada salah satu baris melebihi batas 100 karakter.',
            'rows.*.nama_barang.string' => 'Nama barang harus berupa teks.',
            'rows.*.nama_barang.max' => 'Nama barang pada salah satu baris melebihi batas 500 karakter.',
            'rows.*.kategori.string' => 'Nama kategori harus berupa teks.',
            'rows.*.kategori.max' => 'Kategori pada salah satu baris melebihi batas 200 karakter.',
            'rows.*.satuan.string' => 'Nama satuan harus berupa teks.',
            'rows.*.satuan.max' => 'Satuan pada salah satu baris melebihi batas 200 karakter.',
            'rows.*.deskripsi.string' => 'Deskripsi barang harus berupa teks.',
            'rows.*.deskripsi.max' => 'Deskripsi pada salah satu baris melebihi batas 10.000 karakter.',
        ];
    }
}
