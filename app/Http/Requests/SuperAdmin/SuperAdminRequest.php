<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;

abstract class SuperAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $route = $this->route();

        if (! $user instanceof User || ! $route instanceof Route) {
            return false;
        }

        $permissions = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                array_push($permissions, ...explode('|', substr($middleware, strlen('permission:'))));
            }
        }

        return $permissions !== [] && $user->canAny($permissions);
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'kode' => 'kode unit bisnis',
            'nama' => 'nama unit bisnis',
            'keterangan' => 'keterangan',
            'user_ids' => 'penempatan pengguna',
            'user_ids.*' => 'pengguna',
            'username' => 'username',
            'password' => 'kata sandi',
            'password_confirmation' => 'konfirmasi kata sandi',
            'is_aktif' => 'status akun',
            'roles' => 'role',
            'roles.*' => 'role',
            'unit_bisnis_by_role' => 'cakupan unit per role',
            'unit_bisnis_by_role.*' => 'unit bisnis untuk role',
            'description' => 'keterangan',
            'permissions' => 'izin akses',
            'permissions.*' => 'izin akses',
            'search' => 'kata kunci pencarian',
            'role' => 'role',
            'status' => 'status',
            'per_page' => 'jumlah data per halaman',
            'date_from' => 'tanggal mulai',
            'date_to' => 'tanggal akhir',
            'action' => 'jenis aktivitas',
            'q' => 'kata kunci pencarian',
            'backup_file' => 'file cadangan',
            'confirmation' => 'teks konfirmasi',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'integer' => 'Kolom :attribute harus berupa angka.',
            'boolean' => 'Pilihan :attribute tidak valid.',
            'array' => 'Format :attribute tidak valid.',
            'file' => ':attribute harus berupa file yang valid.',
            'min.string' => ':attribute minimal harus :min karakter.',
            'min.array' => 'Pilih minimal :min :attribute.',
            'max.string' => ':attribute maksimal :max karakter.',
            'max.file' => 'Ukuran :attribute melebihi batas maksimal yang diizinkan.',
            'alpha_dash' => ':attribute hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'unique' => ':attribute sudah digunakan oleh data lain. Silakan gunakan yang berbeda.',
            'confirmed' => 'Konfirmasi :attribute tidak cocok.',
            'distinct' => 'Terdapat pilihan :attribute yang ganda.',
            'exists' => ':attribute yang dipilih tidak ditemukan.',
            'in' => 'Pilihan :attribute tidak valid.',
            'date_format' => 'Format :attribute harus berupa tanggal yang valid (YYYY-MM-DD).',
            'password.letters' => 'Kata sandi harus mengandung minimal satu huruf.',
            'password.numbers' => 'Kata sandi harus mengandung minimal satu angka.',
            'password.min' => 'Kata sandi minimal harus :min karakter.',
        ];
    }
}
