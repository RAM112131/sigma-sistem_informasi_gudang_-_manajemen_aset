<?php

declare(strict_types=1);

namespace App\Http\Requests\AdminGu;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, 'admin_gu.laporan.read');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'period' => $this->input('period', now()->format('Y-m')),
            'tab' => $this->input('tab', 'mutasi'),
            'matrix_mode' => $this->input('matrix_mode', 'qty'),
            'view' => $this->input('view', 'supplier'),
        ]);
    }

    public function rules(): array
    {
        return [
            'period' => ['required', 'date_format:Y-m'],
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'tab' => ['required', Rule::in(['mutasi', 'pembelian', 'pengeluaran', 'matriks', 'pengeluaran_matrix', 'pemasukan', 'selisih'])],
            'view' => ['nullable', Rule::in(['dokumen', 'matrix', 'supplier'])],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'division_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'source_type' => ['nullable', Rule::in(['store', 'direct_purchase'])],
            'movement' => ['nullable', Rule::in(['moving', 'dead_stock'])],
            'matrix_mode' => ['required', Rule::in(['qty', 'rupiah'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'opname_page' => ['nullable', 'integer', 'min:1'],
            'damaged_page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
