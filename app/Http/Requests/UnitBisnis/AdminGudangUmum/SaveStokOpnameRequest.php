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

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        $normalized = [];
        foreach ($items as $key => $item) {
            if (! is_array($item)) {
                $normalized[$key] = $item;

                continue;
            }

            if (array_key_exists('qty_fisik', $item)) {
                $item['qty_fisik'] = $this->normalizeDecimal($item['qty_fisik']);
            }

            $normalized[$key] = $item;
        }

        $this->merge(['items' => $normalized]);
    }

    private function normalizeDecimal(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $raw = str_replace(' ', '', $raw);
        $lastComma = strrpos($raw, ',');
        $lastDot = strrpos($raw, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            } else {
                $raw = str_replace(',', '', $raw);
            }
        } elseif ($lastComma !== false) {
            $raw = str_replace(',', '.', $raw);
        }

        return $raw;
    }

    public function rules(StokOpnameService $service): array
    {
        return [
            'periode' => ['required', 'date_format:Y-m', Rule::in($service->availablePeriods())],
            'snapshot_barang_id' => ['nullable', 'integer', 'min:1'],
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
            'items.*.qty_fisik.numeric' => 'Qty fisik harus berupa angka (gunakan koma atau titik untuk desimal).',
            'items.*.qty_fisik.decimal' => 'Stok fisik maksimal memiliki tiga angka desimal.',
        ];
    }
}
