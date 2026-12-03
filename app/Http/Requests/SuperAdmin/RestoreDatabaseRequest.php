<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Rule;

final class RestoreDatabaseRequest extends SuperAdminRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'backup_file' => [
                'required',
                'file',
                'extensions:sql,dump',
                'max:'.(int) config('super_admin.restore.max_upload_kilobytes', 1048576),
            ],
            'confirmation' => [
                'required',
                'string',
                Rule::in(['PULIHKAN DATABASE']),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'backup_file' => 'file cadangan',
            'confirmation' => 'konfirmasi pemulihan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'backup_file.extensions' => 'Gunakan file cadangan database berekstensi .sql atau .dump.',
            'backup_file.max' => 'Ukuran file cadangan melebihi batas yang diizinkan server.',
            'confirmation.in' => 'Ketik PULIHKAN DATABASE dengan benar untuk mengonfirmasi tindakan ini.',
        ];
    }
}
