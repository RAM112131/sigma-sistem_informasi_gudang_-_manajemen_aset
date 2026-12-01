<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class StoreRequesterQuicklyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, 'recording_gu.pengeluaran.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'bagian_peminta' => ['required', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('bagian_peminta')) {
            $this->merge(['bagian_peminta' => trim((string) $this->input('bagian_peminta'))]);
        }
    }
}
