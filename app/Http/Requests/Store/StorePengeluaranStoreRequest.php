<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Http\Requests\Concerns\HasActiveMasterRules;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StorePengeluaranStoreRequest extends FormRequest
{
    use HasActiveMasterRules;

    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), ['store_pengeluaran.create', 'store.distribusi']);
    }

    public function rules(): array
    {
        return [
            'nomor_pengeluaran' => ['nullable', 'string', 'max:60'],
            'nomor_keluar' => ['nullable', 'string', 'max:60'],
            'tanggal_pengeluaran' => ['required', 'date'],
            'jenis_penerima' => ['required', 'string', Rule::in(['divisi', 'karyawan', 'unit_bisnis'])],
            'unit_tujuan_id' => ['nullable', 'integer', Rule::exists('unit_bisnis', 'id')->where('is_aktif', true)],
            'pemohon' => ['nullable', 'string', 'max:150'],
            'nama_penerima' => ['nullable', 'string', 'max:150'],
            'petugas' => ['nullable', 'string', 'max:150'],
            'unit_peminta_teks' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'posted'])],
            'sumber_pencatatan' => ['nullable', 'string', Rule::in(['bukti_kertas', 'dokumen_internal', 'impor_excel'])],
            'nomor_bukti_asal' => ['nullable', 'string', 'max:80'],
            'tanggal_bukti_asal' => ['nullable', 'date'],
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.barang_id' => ['required', 'integer', 'distinct', $this->activeBarangRule()],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:2147483647'],
            'items.*.satuan_id' => ['nullable', 'integer', 'exists:satuans,id_satuan'],
            'items.*.divisi_peminta_id' => ['nullable', 'integer'],
            'items.*.kategori_penggunaan' => [
                'nullable',
                'string',
                Rule::in(['belum_diklasifikasikan', 'produksi', 'teknisi', 'operasional', 'lainnya']),
            ],
            'items.*.keterangan_detail' => ['nullable', 'string', 'max:500'],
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

                $jenisPenerima = (string) $this->input('jenis_penerima');

                if ($jenisPenerima === 'unit_bisnis' && ! $this->filled('unit_tujuan_id')) {
                    $validator->errors()->add('unit_tujuan_id', 'Unit tujuan wajib dipilih untuk pengeluaran ke unit bisnis.');
                }

                if ($jenisPenerima === 'karyawan' && ! $this->filled('pemohon') && ! $this->filled('nama_penerima')) {
                    $validator->errors()->add('pemohon', 'Nama penerima karyawan wajib diisi.');
                }

                if ($jenisPenerima === 'divisi') {
                    foreach ((array) $this->input('items', []) as $index => $item) {
                        if (empty($item['divisi_peminta_id'])) {
                            $validator->errors()->add(
                                "items.{$index}.divisi_peminta_id",
                                'Divisi/area penerima wajib dipilih untuk setiap barang.',
                            );
                        }
                    }
                }
            },
        ];
    }
}
