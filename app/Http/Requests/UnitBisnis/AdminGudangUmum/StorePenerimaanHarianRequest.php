<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Models\Penerimaan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StorePenerimaanHarianRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return $this->user() !== null
            && Gate::forUser($this->user())->allows('create', [Penerimaan::class, 'unit_bisnis']);
    }

    public function rules(): array
    {
        return [
            'nomor_penerimaan' => ['nullable', 'string', 'max:60'],
            'tanggal_penerimaan' => ['required', 'date'],
            'sumber_penerimaan' => ['nullable', 'string', Rule::in(['supplier', 'store', 'transfer_store', 'lainnya'])],
            'supplier_id' => ['nullable', 'integer', $this->activeSupplierRule()],
            'transfer_id' => ['nullable', 'integer', 'exists:transfer_stoks,id'],
            'pengeluaran_store_id' => ['nullable', 'integer', 'exists:pengeluarans,id'],
            'nomor_pr_eksternal' => ['nullable', 'string', 'max:80'],
            'nomor_po_eksternal' => ['nullable', 'string', 'max:80'],
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'posted'])],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', $this->activeBarangRule()],
            'items.*.satuan_id' => ['nullable', 'integer', 'exists:satuans,id_satuan'],
            'items.*.deskripsi_barang' => ['nullable', 'string', 'max:255'],
            'items.*.qty_receipt' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_real' => ['required', 'numeric', 'gt:0'],
            'items.*.qty_return' => ['nullable', 'numeric', 'min:0'],
            'items.*.cost' => ['required', 'numeric', 'min:0'],
            'items.*.total_netto' => ['nullable', 'numeric', 'min:0'],
            'items.*.user_create_text' => ['nullable', 'string', 'max:150'],
            'items.*.date_create_source' => ['nullable', 'date'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $sumber = (string) ($this->input('sumber_penerimaan') ?: 'supplier');

                if ($sumber === 'store' && ! $this->filled('pengeluaran_store_id')) {
                    $validator->errors()->add('pengeluaran_store_id', 'Dokumen pengeluaran Store wajib dipilih untuk penerimaan dari Store.');
                }

                if ($sumber === 'transfer_store' && ! $this->filled('transfer_id')) {
                    $validator->errors()->add('transfer_id', 'Dokumen transfer Store wajib dipilih untuk penerimaan dari transfer.');
                }

                if ($sumber === 'store' && $this->filled('transfer_id')) {
                    $validator->errors()->add('transfer_id', 'Penerimaan dari Store tidak memakai dokumen transfer lama.');
                }

                if ($sumber === 'supplier' && ! $this->filled('supplier_id')) {
                    $validator->errors()->add('supplier_id', 'Pilih supplier untuk penerimaan GU.');
                }
            },
        ];
    }
}
