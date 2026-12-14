<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\SaveUnitLokasiPenyimpananRequest;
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

    public function store(SaveUnitLokasiPenyimpananRequest $request): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $lokasi = $this->lokasiService->create($unit, $request->validated());

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Lokasi penyimpanan '{$lokasi->nama}' berhasil ditambahkan.");
    }

    public function update(SaveUnitLokasiPenyimpananRequest $request, LokasiPenyimpanan $lokasi): RedirectResponse
    {
        Gate::authorize('update', $lokasi);

        $unit = $this->resolveUnit($request);
        $lokasi = $this->lokasiService->update($lokasi, $unit, $request->validated());

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Lokasi penyimpanan '{$lokasi->nama}' berhasil diperbarui.");
    }

    public function toggle(Request $request, LokasiPenyimpanan $lokasi): RedirectResponse
    {
        Gate::authorize('toggle', $lokasi);

        $unit = $this->resolveUnit($request);
        $lokasi = $this->lokasiService->toggle($lokasi, $unit);
        $status = $lokasi->is_aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Lokasi penyimpanan '{$lokasi->nama}' berhasil {$status}.");
    }

    public function destroy(Request $request, LokasiPenyimpanan $lokasi): RedirectResponse
    {
        Gate::authorize('delete', $lokasi);

        $unit = $this->resolveUnit($request);
        $nama = $lokasi->nama;
        $this->lokasiService->delete($lokasi, $unit);

        return redirect()
            ->route('unit-bisnis.stok.index', ['tab' => 'lokasi_penyimpanan'])
            ->with('success', "Lokasi penyimpanan '{$nama}' berhasil dihapus.");
    }

    private function resolveUnit(Request $request): UnitBisnis
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'unit_bisnis');
        abort_unless($unit instanceof UnitBisnis, 404, 'Unit bisnis aktif tidak ditemukan.');

        return $unit;
    }
}
