<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

final class SearchSuperAdminRequest extends SuperAdminRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => trim((string) $this->input('q')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }
}
