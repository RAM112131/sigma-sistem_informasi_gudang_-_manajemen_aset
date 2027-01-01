<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Models\Pengeluaran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StorePengeluaranHarianRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return $this->user() !== null
            && Gate::forUser($this->user())->allows('create', Pengeluaran::class);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('divisi_peminta_id')) {
            $firstItemDivisi = data_get($this->input('items'), '0.divisi_peminta_id');
            if ($firstItemDivisi !== null && $firstItemDivisi !== '') {
                $this->merge(['divisi_peminta_id' => $firstItemDivisi]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'tanggal_pengeluaran' => ['required', 'date'],
            'divisi_peminta_id' => ['required', 'integer', $this->activeReceivingDivisiRule()],
            'kategori_penggunaan' => [
                'nullable',
                'string',
                Rule::in(['produksi', 'teknisi', 'operasional', 'lainnya', 'belum_diklasifikasikan']),
            ],
            'sumber_pencatatan' => ['nullable', 'string', Rule::in(['bukti_kertas', 'dokumen_internal', 'impor_excel'])],
            'nomor_bukti_asal' => ['nullable', 'string', 'max:80'],
            'tanggal_bukti_asal' => ['nullable', 'date'],
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'posted'])],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', $this->activeBarangRule()],
            'items.*.satuan_id' => ['nullable', 'integer', 'exists:satuans,id_satuan'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.divisi_peminta_id' => ['nullable', 'integer', $this->activeReceivingDivisiRule()],
            'items.*.kategori_penggunaan' => [
                'nullable',
                'string',
                Rule::in(['produksi', 'teknisi', 'operasional', 'lainnya', 'belum_diklasifikasikan']),
            ],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
