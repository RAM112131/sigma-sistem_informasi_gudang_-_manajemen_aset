<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Models\Pembelian;
use App\Models\TransferStok;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class StoreTransferStokRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        $pembelian = $this->filled('pembelian_id')
            ? Pembelian::query()->find($this->integer('pembelian_id'))
            : null;

        if ($pembelian instanceof Pembelian) {
            return Gate::forUser($this->user())->allows('createFromPo', [TransferStok::class, $pembelian]);
        }

        return PermissionAccess::allows($this->user(), 'store_transfer.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pembelian_id' => ['required', 'integer', 'exists:pembelians,id'],
            'tanggal' => ['nullable', 'date'],
            'supir_pengantar' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('pembelian_id')) {
                    return;
                }

                $pembelian = Pembelian::query()->find($this->integer('pembelian_id'));
                if (! $pembelian instanceof Pembelian) {
                    return;
                }

                if ($pembelian->tujuan_type !== 'internal_store' || ! in_array($pembelian->status, ['DISETUJUI', 'SEBAGIAN_DITERIMA'], true)) {
                    $validator->errors()->add('pembelian_id', 'Transfer dari PO hanya dapat dibuat untuk PO Internal Store yang sudah disetujui SVP.');
                }
            },
        ];
    }
}
