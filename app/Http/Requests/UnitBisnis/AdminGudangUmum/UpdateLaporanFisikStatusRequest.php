<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLaporanFisikStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create');
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['ditinjau', 'perlu_koreksi', 'ditolak', 'selesai_dicatat'])],
            'catatan_admin' => [
                Rule::requiredIf(in_array($this->input('status'), ['perlu_koreksi', 'ditolak'], true)),
                'nullable',
                'string',
                'max:1000',
            ],
            'nomor_transaksi_wms' => [
                Rule::requiredIf($this->input('status') === 'selesai_dicatat'),
                'nullable',
                'string',
                'max:80',
            ],
        ];
    }
}
