<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class RecalculateDailyHppRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, ['admin_gu.stok.update']);
    }

    public function rules(): array
    {
        return [
            'barang_id' => ['required', 'integer', 'exists:barangs,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'tanggal_tampilan' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
