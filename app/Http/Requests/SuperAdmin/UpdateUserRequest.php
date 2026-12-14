<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UpdateUserRequest extends SuperAdminRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $user = $this->route('user');
        abort_unless($user instanceof User, 404);

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($user->getKey()),
            ],
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'is_aktif' => ['required', 'boolean'],
            'unit_bisnis_id' => ['nullable', 'integer', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
            'recording_kategori_penggunaan' => ['nullable', 'array'],
            'recording_kategori_penggunaan.*' => ['string', Rule::in(['produksi', 'teknisi', 'operasional', 'lainnya'])],
            'recording_divisi_peminta_ids' => ['nullable', 'array'],
            'recording_divisi_peminta_ids.*' => ['integer', Rule::exists('divisi_pemintas', 'id')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
        ];
    }
}
