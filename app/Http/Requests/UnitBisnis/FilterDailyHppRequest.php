<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FilterDailyHppRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, ['admin_gu.stok.read', 'admin_gu.stok.update']);
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::in(['harian', 'bulanan'])],
            'tanggal' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'bulan' => ['nullable', 'date_format:Y-m'],
            'q' => ['nullable', 'string', 'max:120'],
            'kategori_id' => ['nullable', 'integer', 'min:1'],
            'tampilan' => ['nullable', Rule::in(['semua', 'bermutasi', 'peringatan'])],
        ];
    }
}
