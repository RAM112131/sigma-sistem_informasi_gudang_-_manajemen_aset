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
        $isStoreSource = (string) $this->input('sumber_penerimaan') === 'store';

        return [
            'nomor_penerimaan' => ['nullable', 'string', 'max:60'],
            'tanggal_penerimaan' => ['required', 'date'],
            'sumber_penerimaan' => ['nullable', 'string', Rule::in(['supplier', 'store', 'lainnya'])],
            'supplier_id' => ['nullable', 'integer', $this->activeSupplierRule()],
            'pengeluaran_store_id' => ['nullable', 'integer', 'exists:pengeluarans,id'],
            'nomor_pr_eksternal' => ['nullable', 'string', 'max:80'],
            'nomor_po_eksternal' => ['nullable', 'string', 'max:80'],
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'posted'])],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => [$isStoreSource ? 'nullable' : 'required', 'array', ...($isStoreSource ? [] : ['min:1'])],
            'items.*.detail_pengeluaran_id' => ['nullable', 'integer', 'exists:detail_pengeluarans,id'],
            'items.*.barang_id' => [$isStoreSource ? 'nullable' : 'required', 'integer', $this->activeBarangRule()],
            'items.*.satuan_id' => ['nullable', 'integer', 'exists:satuans,id_satuan'],
            'items.*.deskripsi_barang' => ['nullable', 'string', 'max:255'],
            'items.*.qty_receipt' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_fisik' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_real' => [$isStoreSource ? 'nullable' : 'required', 'numeric', $isStoreSource ? 'min:0' : 'min:0'],
            'items.*.qty_return' => ['nullable', 'numeric', 'min:0'],
            'items.*.kondisi' => ['nullable', 'string', Rule::in(['Baik', 'Rusak', 'Kurang', 'Rusak dan Kurang', 'Lebih', 'Rusak dan Lebih'])],
            'items.*.qty_rusak' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_kurang' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_lebih' => ['nullable', 'numeric', 'min:0'],
            'items.*.tindak_lanjut_return' => ['nullable', 'string', Rule::in(['retur_store', 'berita_acara'])],
            'items.*.cost' => [$isStoreSource ? 'nullable' : 'required', 'numeric', 'min:0'],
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

                if ($sumber === 'supplier' && ! $this->filled('supplier_id')) {
                    $validator->errors()->add('supplier_id', 'Pilih supplier untuk penerimaan GU.');
                }
            },
        ];
    }
}
