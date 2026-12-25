<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\RecordingGudangUmum;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreLaporanFisikRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $legacyPermission = match ($this->input('jenis')) {
            'pengeluaran' => 'recording_gu.pengeluaran.create',
            'pengembalian' => 'recording_gu.pengembalian.create',
            default => null,
        };
        $permissions = ['recording_gu.operasional.report'];
        if ($legacyPermission !== null) {
            $permissions[] = $legacyPermission;
        }

        return $user !== null && PermissionAccess::allows($user, $permissions);
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', 'string', Rule::in(['penerimaan', 'pengeluaran', 'pengembalian', 'opname'])],
            'tanggal' => ['required', 'date'],
            'nomor_bukti_asal' => ['nullable', 'string', 'max:80'],
            'pihak_terkait' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.barang_id' => ['required', 'integer', 'exists:barangs,id'],
            'items.*.qty' => [
                'required',
                'numeric',
                Rule::when($this->input('jenis') === 'opname', ['min:0'], ['gt:0']),
            ],
            'items.*.divisi_peminta_id' => [
                Rule::requiredIf($this->input('jenis') === 'pengeluaran'),
                'nullable',
                'integer',
                'exists:divisi_pemintas,id_divisi_peminta',
            ],
            'items.*.kategori_penggunaan' => [
                'nullable',
                'string',
                Rule::in(['produksi', 'teknisi', 'operasional', 'lainnya', 'belum_diklasifikasikan']),
            ],
            'items.*.kondisi' => [
                Rule::requiredIf($this->input('jenis') === 'pengembalian'),
                'nullable',
                'string',
                Rule::in(['layak', 'rusak', 'karantina']),
            ],
            'items.*.qty_layak_pakai' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_rusak' => ['nullable', 'numeric', 'min:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('jenis') !== 'pengembalian') {
                    return;
                }

                foreach ((array) $this->input('items', []) as $index => $item) {
                    $qty = (float) ($item['qty'] ?? 0);
                    $qtyLayak = (float) ($item['qty_layak_pakai'] ?? 0);
                    $qtyRusak = (float) ($item['qty_rusak'] ?? 0);

                    if ($qtyLayak + $qtyRusak > $qty + 0.0001) {
                        $validator->errors()->add(
                            "items.{$index}.qty_layak_pakai",
                            'Jumlah layak pakai dan rusak tidak boleh melebihi jumlah fisik yang dikembalikan.',
                        );
                    }
                }
            },
        ];
    }
}
