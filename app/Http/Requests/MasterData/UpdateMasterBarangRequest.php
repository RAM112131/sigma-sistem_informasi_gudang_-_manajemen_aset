<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Http\Requests\MasterData\Concerns\ResolvesMasterBarangUnitBisnis;
use App\Models\Barang;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\MasterData\MasterBarangService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateMasterBarangRequest extends FormRequest
{
    use ResolvesMasterBarangUnitBisnis;

    public function authorize(): bool
    {
        $user = $this->user();
        $barang = $this->route('masterBarang');

        return $user instanceof User
            && $barang instanceof Barang
            && PermissionAccess::allows($user, 'barang.update')
            && $user->can('update', $barang);
    }

    protected function prepareForValidation(): void
    {
        $merged = [
            'kode' => strtoupper(trim((string) $this->input('kode'))),
            'nama' => trim((string) $this->input('nama')),
        ];

        if ($this->isSuperAdminActor() && ($this->exists('unit_bisnis_ids') || $this->boolean('unit_bisnis_ids_submitted'))) {
            $merged['unit_bisnis_ids'] = $this->resolvedUnitBisnisIdsInput();
        } elseif (! $this->isSuperAdminActor()) {
            $this->offsetUnset('unit_bisnis_ids');
        }

        $this->merge($merged);
    }

    public function rules(): array
    {
        $unitSelectionSubmitted = $this->isSuperAdminActor()
            && ($this->exists('unit_bisnis_ids') || $this->boolean('unit_bisnis_ids_submitted'));

        return [
            'kode' => [
                'required',
                'string',
                'max:50',
                Rule::unique('barangs', 'kode')
                    ->ignore($this->route('masterBarang'))
                    ->whereNull('deleted_at'),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'kategori_id' => ['required', Rule::exists('kategori_barangs', 'id_kategori')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
            'satuan_id' => ['required', Rule::exists('satuans', 'id_satuan')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
            'deskripsi' => ['nullable', 'string'],
            'is_aktif' => ['required', 'boolean'],
            'unit_bisnis_ids' => $this->isSuperAdminActor()
                ? ($unitSelectionSubmitted ? ['required', 'array', 'min:1'] : ['sometimes', 'array', 'min:1'])
                : ['prohibited'],
            'unit_bisnis_ids.*' => ['integer', 'distinct', Rule::exists('unit_bisnis', 'id')->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'))],
        ];
    }

    public function messages(): array
    {
        return [
            'kode.unique' => 'Kode barang sudah digunakan. Gunakan kode barang yang berbeda.',
            'unit_bisnis_ids.required' => $this->unitBisnisRequiredMessage(),
            'unit_bisnis_ids.min' => $this->unitBisnisRequiredMessage(),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $masterBarang = $this->route('masterBarang');
                $currentId = $masterBarang instanceof Barang ? $masterBarang->getKey() : $masterBarang;
                $normalizedCode = strtoupper(trim((string) $this->input('kode')));

                if (! $validator->errors()->has('kode') && $normalizedCode !== '') {
                    $sameCodeExists = Barang::query()
                        ->where('id', '!=', $currentId)
                        ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
                        ->exists();

                    if ($sameCodeExists) {
                        $validator->errors()->add(
                            'kode',
                            'Kode barang sudah digunakan oleh barang lain (huruf besar/kecil dianggap sama).',
                        );
                    }
                }

                if ($validator->errors()->has('nama')) {
                    return;
                }

                $normalizedName = Str::lower(Str::squish((string) $this->input('nama')));

                $sameNameExists = Barang::query()
                    ->where('id', '!=', $currentId)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                    ->exists();

                if ($sameNameExists) {
                    $validator->errors()->add(
                        'nama',
                        'Nama barang sudah digunakan oleh Master Barang lain (huruf besar/kecil dianggap sama).',
                    );
                }

                if ($this->isSuperAdminActor() && $this->exists('unit_bisnis_ids') && ! $validator->errors()->has('unit_bisnis_ids')) {
                    $targetUnitIds = array_map('intval', (array) $this->input('unit_bisnis_ids', []));
                    $activeStokUnitIds = Stok::query()
                        ->where('barang_id', $currentId)
                        ->where('is_aktif', true)
                        ->pluck('unit_bisnis_id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->unique()
                        ->values();

                    $revokedUnitIds = $activeStokUnitIds
                        ->reject(static fn (int $unitId): bool => in_array($unitId, $targetUnitIds, true))
                        ->values();

                    if ($revokedUnitIds->isNotEmpty()) {
                        $unitNames = UnitBisnis::query()
                            ->whereIn('id', $revokedUnitIds->all())
                            ->pluck('nama', 'id');
                        $masterBarangService = app(MasterBarangService::class);

                        foreach ($revokedUnitIds as $revokedUnitId) {
                            if ($masterBarangService->hasOperationalTransactions([(int) $currentId], $revokedUnitId)) {
                                $unitName = (string) ($unitNames->get($revokedUnitId) ?? "#{$revokedUnitId}");
                                $validator->errors()->add(
                                    'unit_bisnis_ids',
                                    "Akses unit bisnis '{$unitName}' tidak dapat dicabut karena barang masih memiliki stok atau riwayat transaksi.",
                                );
                                break;
                            }
                        }
                    }
                }
            },
        ];
    }
}
