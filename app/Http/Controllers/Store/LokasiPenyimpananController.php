<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\SaveLokasiPenyimpananRequest;
use App\Models\LokasiPenyimpanan;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\LokasiPenyimpananService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class LokasiPenyimpananController extends Controller
{
    public function __construct(
        private readonly LokasiPenyimpananService $lokasiService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function store(SaveLokasiPenyimpananRequest $request): RedirectResponse
    {
        $unit = $this->resolveStoreUnit($request);
        $lokasi = $this->lokasiService->create($unit, $request->validated());

        return redirect()
            ->route('store.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Rak penyimpanan '{$lokasi->nama}' berhasil ditambahkan.");
    }

    public function update(SaveLokasiPenyimpananRequest $request, LokasiPenyimpanan $lokasi): RedirectResponse
    {
        Gate::authorize('update', $lokasi);

        $unit = $this->resolveStoreUnit($request);
        $lokasi = $this->lokasiService->update($lokasi, $unit, $request->validated());

        return redirect()
            ->route('store.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Rak penyimpanan '{$lokasi->nama}' berhasil diperbarui.");
    }

    public function toggle(Request $request, LokasiPenyimpanan $lokasi): RedirectResponse
    {
        Gate::authorize('toggle', $lokasi);

        $unit = $this->resolveStoreUnit($request);
        $lokasi = $this->lokasiService->toggle($lokasi, $unit);
        $status = $lokasi->is_aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('store.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Rak penyimpanan '{$lokasi->nama}' berhasil {$status}.");
    }

    public function destroy(Request $request, LokasiPenyimpanan $lokasi): RedirectResponse
    {
        Gate::authorize('delete', $lokasi);

        $unit = $this->resolveStoreUnit($request);
        $nama = $lokasi->nama;
        $this->lokasiService->delete($lokasi, $unit);

        return redirect()
            ->route('store.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Rak penyimpanan '{$nama}' berhasil dihapus.");
    }

    private function resolveStoreUnit(Request $request): UnitBisnis
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis Store tidak ditemukan.');

        return $unit;
    }
}
