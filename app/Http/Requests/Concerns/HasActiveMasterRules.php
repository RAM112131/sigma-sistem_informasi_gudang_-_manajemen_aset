<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

trait HasActiveMasterRules
{
    protected function activeBarangRule(): Exists
    {
        return Rule::exists('barangs', 'id')
            ->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'));
    }

    protected function activeLokasiRule(): Exists
    {
        return Rule::exists('lokasi_penyimpanan', 'id')
            ->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'));
    }

    protected function activeSupplierRule(): Exists
    {
        return Rule::exists('suppliers', 'id')
            ->where(static fn ($query) => $query->where('is_aktif', true)->whereNull('deleted_at'));
    }

    protected function activeReceivingDivisiRule(): Exists
    {
        return Rule::exists('divisi_pemintas', 'id')
            ->where(static fn ($query) => $query->where('is_aktif', true)->where('dapat_menerima', true));
    }

    protected function activeRequestingDivisiRule(): Exists
    {
        return Rule::exists('divisi_pemintas', 'id')
            ->where(static fn ($query) => $query->where('is_aktif', true)->where('dapat_mengajukan', true));
    }
}
