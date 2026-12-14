<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Models\Pembelian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StorePoGuRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return $this->user() !== null
            && Gate::forUser($this->user())->allows('create', [
                Pembelian::class,
                is_string($this->input('tujuan_type')) ? $this->input('tujuan_type') : null,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'tujuan_type' => ['required', 'string', Rule::in(['internal_store', 'external_supplier'])],
            'supplier_id' => [
                'nullable',
                'integer',
                'required_if:tujuan_type,external_supplier',
                'prohibited_if:tujuan_type,internal_store',
                $this->activeSupplierRule(),
            ],
            'sumber_permintaan_id' => ['nullable', 'integer', 'exists:permintaan_barangs,id'],
            'alasan' => ['nullable', 'string', 'max:1000'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'submit' => ['nullable', 'boolean'],
            'revisi_dari_id' => ['nullable', 'integer', 'exists:pembelians,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', 'distinct', $this->activeBarangRule()],
            'items.*.qty_diminta' => ['required', 'numeric', 'gt:0'],
            'items.*.estimasi_harga' => ['nullable', 'numeric', 'min:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('revisi_dari_id') || ! $this->filled('revisi_dari_id')) {
                    return;
                }

                $revisi = Pembelian::query()->find($this->integer('revisi_dari_id'));
                if ($revisi instanceof Pembelian && $revisi->status !== 'DITOLAK') {
                    $validator->errors()->add('revisi_dari_id', 'Hanya PO berstatus DITOLAK yang dapat direvisi.');
                }
            },
        ];
    }
}
