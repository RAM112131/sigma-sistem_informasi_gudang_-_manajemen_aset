<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\IndexSupplierRequest;
use App\Http\Requests\MasterData\ManageSupplierRequest;
use App\Http\Requests\MasterData\StoreSupplierRequest;
use App\Http\Requests\MasterData\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Services\MasterData\SupplierService;
use App\Services\Shared\ActiveGudangResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierService $service,
        private readonly ActiveGudangResolver $gudangResolver,
    ) {}

    public function index(IndexSupplierRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return view('master-data.supplier.index', [
            'activeGudang' => $gudang,
            'suppliers' => $this->service->pageData($gudang, $request->validated()),
        ]);
    }

    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        $gudang = $this->gudangResolver->resolveUnit($request);
        $this->service->create($gudang, $request->validated());

        return back()->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $gudang = $this->gudangResolver->resolveUnit($request);
        $this->service->update($supplier, $gudang, $request->validated());

        return back()->with('success', 'Supplier berhasil diperbarui.');
    }

    public function toggle(ManageSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $gudang = $this->gudangResolver->resolveUnit($request);
        $this->service->toggle($supplier, $gudang);

        return back()->with('success', 'Status supplier berhasil diperbarui.');
    }

    public function destroy(ManageSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $gudang = $this->gudangResolver->resolveUnit($request);
        $this->service->delete($supplier, $gudang);

        return back()->with('success', 'Supplier berhasil dihapus.');
    }
}
