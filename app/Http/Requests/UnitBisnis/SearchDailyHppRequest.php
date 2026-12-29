<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use Illuminate\Foundation\Http\FormRequest;

final class SearchDailyHppRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => trim((string) $this->input('q')),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'q.required' => 'Masukkan kata kunci barang.',
            'q.min' => 'Masukkan minimal 2 karakter untuk saran barang.',
            'q.max' => 'Kata kunci maksimal 100 karakter.',
        ];
    }
}
