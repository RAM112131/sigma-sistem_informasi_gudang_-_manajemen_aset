<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Models\Pengembalian;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StorePengembalianRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return $this->user() !== null
            && Gate::forUser($this->user())->allows('create', Pengembalian::class);
    }

    public function rules(): array
    {
        $unit = app(UnitBisnisContextResolver::class)->resolve($this->user(), 'unit_bisnis');
        $unitId = $unit?->getKey() ?? 0;

        return [
            'divisi_peminta_id' => [
                'required',
                'integer',
                Rule::exists('divisi_pemintas', 'id_divisi_peminta')
                    ->where('unit_bisnis_id', $unitId)
                    ->where('is_aktif', true),
            ],
            'pengeluaran_asal_id' => [
                'nullable',
                'integer',
                Rule::exists('pengeluarans', 'id')
                    ->where('unit_bisnis_id', $unitId)
                    ->where('status', 'posted'),
            ],
            'tanggal_pengembalian' => ['required', 'date'],
            'dikembalikan_oleh_nama' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', $this->activeBarangRule()],
            'items.*.qty_dikembalikan' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.qty_layak_pakai' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.qty_rusak' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.kondisi' => ['required', 'string', Rule::in(['layak', 'rusak'])],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
