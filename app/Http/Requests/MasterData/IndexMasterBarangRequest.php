<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Support\Authorization\PermissionAccess;
use Illuminate\Foundation\Http\FormRequest;

final class IndexMasterBarangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PermissionAccess::allows($this->user(), [
            'barang.read',
            'barang.create',
            'barang.update',
            'barang.delete',
            'barang.import',
            'kategori.read',
            'kategori.create',
            'kategori.update',
            'kategori.delete',
            'satuan.read',
            'satuan.create',
            'satuan.update',
            'satuan.delete',
            'area.read',
            'area.create',
            'area.update',
            'area.delete',
            'supplier.read',
            'supplier.create',
            'supplier.update',
            'supplier.delete',
        ]);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'kategori_id' => ['nullable', 'integer'],
            'satuan_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:0,1'],
            'registrasi' => ['nullable', 'in:semua,terdaftar,belum'],
            'kelengkapan' => ['nullable', 'in:semua,belum_lengkap'],
            'per_page' => ['nullable', 'in:8,15,20,25,50'],
            'area_periode' => ['nullable', 'date_format:Y-m'],
            'kategori_drawer' => ['nullable', 'integer', 'exists:kategori_barangs,id_kategori'],
            'drawer_search' => ['nullable', 'string', 'max:255'],
            'tab' => ['nullable', 'in:barang,kategori,satuan,area,supplier'],
            'barang_view' => ['nullable', 'in:catalog,add,import'],
            'import_token' => ['nullable', 'uuid'],
        ];
    }
}
