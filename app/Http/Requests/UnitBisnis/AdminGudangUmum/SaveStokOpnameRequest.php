<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Models\User;
use App\Services\UnitBisnis\StokOpnameService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveStokOpnameRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && PermissionAccess::allows($user, [
                'admin_gu.stok_opname.create',
                'admin_gu.stok_opname.update',
            ]);
    }

    public function rules(StokOpnameService $service): array
    {
        return [
            'periode' => ['required', 'date_format:Y-m', Rule::in($service->availablePeriods())],
            'snapshot_barang_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['semua', 'kurang', 'sesuai', 'lebih', 'belum'])],
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', Rule::in(StokOpnameService::PAGE_SIZES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', 'distinct', $this->activeBarangRule()],
            'items.*.qty_fisik' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'items.*.catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'periode.in' => 'Periode opname tidak tersedia.',
            'items.*.qty_fisik.decimal' => 'Stok fisik maksimal memiliki tiga angka desimal.',
        ];
    }
}
