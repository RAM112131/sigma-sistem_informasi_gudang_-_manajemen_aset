<?php

declare(strict_types=1);

namespace App\Http\Requests\AdminGu;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateRekomendasiRefsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nomor_pr_eksternal' => ['nullable', 'string', 'max:80'],
            'nomor_po_eksternal' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'nomor_pr_eksternal.string' => 'Nomor PR eksternal harus berupa teks.',
            'nomor_pr_eksternal.max' => 'Nomor PR eksternal maksimal 80 karakter.',
            'nomor_po_eksternal.string' => 'Nomor PO eksternal harus berupa teks.',
            'nomor_po_eksternal.max' => 'Nomor PO eksternal maksimal 80 karakter.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nomor_pr_eksternal' => 'nomor PR eksternal',
            'nomor_po_eksternal' => 'nomor PO eksternal',
        ];
    }
}
