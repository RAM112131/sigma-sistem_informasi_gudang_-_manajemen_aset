<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\User;
use App\Models\UnitBisnis;
use App\Services\Shared\RoleUnitScopeResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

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

    protected function validateRoleUnitAssignments(Validator $validator): void
    {
        if ($validator->errors()->has('roles')) {
            return;
        }

        $roleNames = array_values(array_unique(array_map('strval', (array) $this->input('roles', []))));
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->get(['id', 'name']);

        if ($roles->count() !== count($roleNames)) {
            return;
        }

        $assignments = (array) $this->input('unit_bisnis_by_role', []);
        $roleIds = $roles->pluck('id')->map(static fn (int $id): string => (string) $id)->all();
        $submittedUnitIds = collect($assignments)
            ->flatten()
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $unitsById = $submittedUnitIds->isEmpty()
            ? collect()
            : UnitBisnis::query()
                ->where('is_aktif', true)
                ->whereIn('id', $submittedUnitIds)
                ->get(['id', 'nama'])
                ->keyBy('id');
        $roleUnitScopeResolver = app(RoleUnitScopeResolver::class);

        foreach (array_keys($assignments) as $roleId) {
            if (! in_array((string) $roleId, $roleIds, true)) {
                $validator->errors()->add(
                    'unit_bisnis_by_role',
                    'Penempatan unit hanya dapat diisi untuk role yang dipilih.',
                );

                return;
            }
        }

        foreach ($roles as $role) {
            $roleUnitIds = $assignments[$role->id] ?? [];
            $field = "unit_bisnis_by_role.{$role->id}";
            $isGlobalRole = in_array($role->name, ['Super Admin', 'super_admin'], true);

            if (! is_array($roleUnitIds)) {
                $validator->errors()->add(
                    $field,
                    'Pilih unit bisnis menggunakan daftar centang.',
                );

                continue;
            }

            if ($isGlobalRole && $roleUnitIds !== []) {
                $validator->errors()->add($field, 'Role Super Admin memiliki cakupan global untuk seluruh unit bisnis.');
            } elseif (! $isGlobalRole && count($roleUnitIds) !== 1) {
                $validator->errors()->add(
                    $field,
                    'Pilih tepat satu unit untuk setiap role. Tambahkan role lain untuk mengakses unit berbeda.',
                );
            } elseif (! $isGlobalRole) {
                $unit = $unitsById->get((int) $roleUnitIds[0]);

                if ($unit instanceof UnitBisnis && ! $roleUnitScopeResolver->allows($role->name, $unit)) {
                    $validator->errors()->add(
                        "{$field}.0",
                        "Unit {$unit->nama} tidak sesuai dengan cakupan role {$role->name}.",
                    );
                }
            }
        }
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
