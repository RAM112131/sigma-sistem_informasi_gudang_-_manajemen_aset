<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\SaveSupplierRequest;
use App\Http\Requests\MasterData\ToggleSupplierRequest;
use App\Models\Supplier;
use App\Services\MasterData\SupplierService;
use Illuminate\Http\RedirectResponse;

final class SupplierController extends Controller
{
    public function __construct(private readonly SupplierService $supplierService) {}

    public function store(SaveSupplierRequest $request): RedirectResponse
    {
        $supplier = $this->supplierService->create($request->validated());

        return redirect()->route('master.barang.index', ['tab' => 'supplier'])
            ->with('success', "Supplier '{$supplier->nama}' berhasil ditambahkan.");
    }

    public function update(SaveSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $updated = $this->supplierService->update($supplier, $request->validated());

        return redirect()->route('master.barang.index', ['tab' => 'supplier'])
            ->with('success', "Supplier '{$updated->nama}' berhasil diperbarui.");
    }

    public function toggle(ToggleSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $updated = $this->supplierService->toggle($supplier);
        $status = $updated->is_aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('master.barang.index', ['tab' => 'supplier'])
            ->with('success', "Supplier '{$updated->nama}' berhasil {$status}.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $name = $this->supplierService->delete($supplier);

        return redirect()->route('master.barang.index', ['tab' => 'supplier'])
            ->with('success', "Supplier '{$name}' berhasil dihapus.");
    }
}
