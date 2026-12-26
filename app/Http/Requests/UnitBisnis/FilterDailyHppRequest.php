<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class FilterDailyHppRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, ['admin_gu.stok.read', 'admin_gu.stok.update']);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tanggal' => $this->input('tanggal', now()->toDateString()),
        ]);
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
