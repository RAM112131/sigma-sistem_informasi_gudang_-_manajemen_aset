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
            'backup_file' => 'file backup',
            'confirmation' => 'konfirmasi pemulihan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'backup_file.extensions' => 'Gunakan file backup PostgreSQL berekstensi .sql atau .dump.',
            'backup_file.max' => 'Ukuran file backup melebihi batas konfigurasi server.',
            'confirmation.in' => 'Ketik PULIHKAN DATABASE untuk mengonfirmasi tindakan ini.',
        ];
    }
}
