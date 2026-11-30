<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\Gudang;
use App\Models\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

final class SupplierService
{
    public function pageData(Gudang $gudang, array $filters): LengthAwarePaginator
    {
        return Supplier::query()
            ->forGudang((int) $gudang->getKey())
            ->when(($filters['q'] ?? '') !== '', function ($query) use ($filters): void {
                $q = trim((string) $filters['q']);
                $query->where(function ($search) use ($q): void {
                    $search->where('kode', 'like', "%{$q}%")
                        ->orWhere('nama', 'like', "%{$q}%")
                        ->orWhere('kontak', 'like', "%{$q}%");
                });
            })
            ->when(($filters['status'] ?? null) !== null, fn ($query) => $query->where('is_aktif', $filters['status'] === 'aktif'))
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString();
    }

    public function create(Gudang $gudang, array $validated): Supplier
    {
        $this->ensureUnique($gudang, $validated['kode']);

        return Supplier::create([
            ...$validated,
            'gudang_id' => $gudang->getKey(),
            'is_aktif' => true,
        ]);
    }

    public function update(Supplier $supplier, Gudang $gudang, array $validated): Supplier
    {
        $this->ensureScope($supplier, $gudang);
        $duplicate = Supplier::query()
            ->where('gudang_id', $gudang->getKey())
            ->where('kode', $validated['kode'])
            ->where($supplier->getKeyName(), '<>', $supplier->getKey())
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['kode' => 'Kode supplier sudah digunakan.']);
        }

        $supplier->update($validated);

        return $supplier->refresh();
    }

    public function toggle(Supplier $supplier, Gudang $gudang): void
    {
        $this->ensureScope($supplier, $gudang);
        $supplier->update(['is_aktif' => ! $supplier->is_aktif]);
    }

    public function delete(Supplier $supplier, Gudang $gudang): void
    {
        $this->ensureScope($supplier, $gudang);
        abort_if($supplier->purchaseOrders()->exists(), 422, 'Supplier yang sudah memiliki PO tidak dapat dihapus. Nonaktifkan supplier tersebut.');
        $supplier->delete();
    }

    private function ensureUnique(Gudang $gudang, string $kode): void
    {
        if (Supplier::query()->where('gudang_id', $gudang->getKey())->where('kode', $kode)->exists()) {
            throw ValidationException::withMessages(['kode' => 'Kode supplier sudah digunakan.']);
        }
    }

    private function ensureScope(Supplier $supplier, Gudang $gudang): void
    {
        abort_unless($supplier->gudang_id === null || (int) $supplier->gudang_id === (int) $gudang->getKey(), 404);
    }
}
