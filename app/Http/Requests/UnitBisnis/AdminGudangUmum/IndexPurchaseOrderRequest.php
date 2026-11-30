<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use Illuminate\Foundation\Http\FormRequest;

final class IndexPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('purchase_order.read') ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'in:semua,menunggu_approval,disetujui,ditolak,selesai'],
            'jenis' => ['nullable', 'string', 'in:semua,supplier,store'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'in:10,15,25,50'],
        ];
    }
}
