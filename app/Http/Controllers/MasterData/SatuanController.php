<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreSatuanRequest;
use App\Models\Satuan;
use App\Services\MasterData\MasterBarangService;
use App\Services\MasterData\SatuanService;
use Illuminate\Http\RedirectResponse;

final class SatuanController extends Controller
{
    public function __construct(
        private readonly SatuanService $satuanService,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('master.barang.index', ['tab' => 'satuan']);
    }

    public function store(StoreSatuanRequest $request): RedirectResponse
    {
        $this->satuanService->create($request->validated());
        $this->forgetReferenceCache();

        return redirect()->route('master.barang.index', ['tab' => 'satuan'])
            ->with('success', 'Satuan barang berhasil ditambahkan.');
    }

    public function update(StoreSatuanRequest $request, Satuan $satuan): RedirectResponse
    {
        $this->satuanService->update($satuan, $request->validated());
        $this->forgetReferenceCache();

        return redirect()->route('master.barang.index', ['tab' => 'satuan'])
            ->with('success', 'Satuan barang berhasil diperbarui.');
    }

    public function toggle(Satuan $satuan): RedirectResponse
    {
        $satuan = $this->satuanService->toggle($satuan);
        $this->forgetReferenceCache();
        $status = $satuan->is_aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('master.barang.index', ['tab' => 'satuan'])
            ->with('success', "Satuan '{$satuan->nama}' berhasil {$status}.");
    }

    public function destroy(Satuan $satuan): RedirectResponse
    {
        $this->satuanService->delete($satuan);
        $this->forgetReferenceCache();

        return redirect()->route('master.barang.index', ['tab' => 'satuan'])
            ->with('success', 'Satuan barang berhasil dihapus.');
    }

    private function forgetReferenceCache(): void
    {
        MasterBarangService::clearReferenceCache();
    }
}
