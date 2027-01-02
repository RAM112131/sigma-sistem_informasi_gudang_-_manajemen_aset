<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePrintExportProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, 'admin_gu.laporan.export');
    }

    public function rules(): array
    {
        return [
            'excel_nama_perusahaan' => ['required', 'string', 'max:180'],
            'excel_judul_header' => ['required', 'string', 'max:180'],
            'excel_alamat' => ['nullable', 'string', 'max:500'],
            'excel_orientasi' => ['required', Rule::in(['landscape', 'portrait'])],
            'excel_footer_text' => ['nullable', 'string', 'max:500'],
        ];
    }
}
