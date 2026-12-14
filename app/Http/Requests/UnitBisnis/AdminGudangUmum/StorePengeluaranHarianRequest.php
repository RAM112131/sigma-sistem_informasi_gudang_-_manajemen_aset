<?php

declare(strict_types=1);

namespace App\Http\Requests\UnitBisnis\AdminGudangUmum;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Models\Pengeluaran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StorePengeluaranHarianRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return $this->user() !== null
            && Gate::forUser($this->user())->allows('create', Pengeluaran::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tanggal_pengeluaran' => ['required', 'date'],
            'sumber_pencatatan' => ['nullable', 'string', Rule::in(['bukti_kertas', 'dokumen_internal', 'impor_excel'])],
            'nomor_bukti_asal' => ['nullable', 'string', 'max:80'],
            'tanggal_bukti_asal' => ['nullable', 'date'],
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'posted'])],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', $this->activeBarangRule()],
            'items.*.satuan_id' => ['nullable', 'integer', 'exists:satuans,id'],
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

    /**
     * PRD v0.7 Sec 10.14: divisi/area penerima wajib diisi kecuali ada catatan/alasan pengecualian.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $headerNote = trim((string) $this->input('catatan', ''));
                foreach ((array) $this->input('items', []) as $index => $item) {
                    $hasDivisi = ! empty($item['divisi_peminta_id']);
                    $itemNote = trim((string) ($item['catatan'] ?? ''));

                    if (! $hasDivisi && $itemNote === '' && $headerNote === '') {
                        $validator->errors()->add(
                            "items.{$index}.divisi_peminta_id",
                            'Bagian/area penerima wajib dipilih, atau isi keterangan alasan pengecualian.',
                        );
                    }
                }
            },
        ];
    }
}
