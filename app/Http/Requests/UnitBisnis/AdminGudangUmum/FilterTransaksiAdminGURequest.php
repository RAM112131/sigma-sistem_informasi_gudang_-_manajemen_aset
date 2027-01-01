<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FilterTransaksiAdminGURequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(['penerimaan_baru', 'pengeluaran_baru', 'antrean_store', 'riwayat', 'daftar'])],
            'q' => ['nullable', 'string', 'max:120'],
            'status' => [
                'nullable',
                Rule::in(['draft', 'diperiksa', 'posted', 'reversed', 'dibatalkan', 'menunggu_rekonsiliasi']),
            ],
            'sumber' => ['nullable', Rule::in(['supplier', 'store', 'lainnya'])],
            'divisi_id' => ['nullable', 'integer', 'exists:divisi_pemintas,id_divisi_peminta'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ];
    }
}
