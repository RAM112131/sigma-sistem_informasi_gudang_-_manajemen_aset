<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

final class SearchUnitBisnisRequest extends SuperAdminRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => trim((string) $this->input('q')),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
