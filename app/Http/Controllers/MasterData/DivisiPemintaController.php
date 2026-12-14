<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\SaveDivisiPemintaRequest;
use App\Http\Requests\MasterData\ToggleDivisiPemintaRequest;
use App\Models\DivisiPeminta;
use App\Models\User;
use App\Services\MasterData\DivisiPemintaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DivisiPemintaController extends Controller
{
    public function __construct(private readonly DivisiPemintaService $divisiPemintaService) {}

    public function store(SaveDivisiPemintaRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $area = $this->divisiPemintaService->create(
            $request->validated('nama'),
            $request->validated('unit_bisnis_id') !== null ? (int) $request->validated('unit_bisnis_id') : null,
        );

        return redirect()->route('master.barang.index', [
            'tab' => 'area',
            'area_periode' => $request->validated('area_periode'),
        ])->with('success', "Area/peminta {$area->nama} berhasil ditambahkan.");
    }

    public function update(
        SaveDivisiPemintaRequest $request,
        DivisiPeminta $area,
    ): RedirectResponse {
        Gate::authorize('update', $area);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $area = $this->divisiPemintaService->update(
            $area,
            $request->validated('nama'),
            $request->validated('unit_bisnis_id') !== null ? (int) $request->validated('unit_bisnis_id') : null,
        );

        return redirect()->route('master.barang.index', [
            'tab' => 'area',
            'area_periode' => $request->validated('area_periode'),
        ])->with('success', 'Nama area/peminta berhasil diperbarui.');
    }

    public function toggle(ToggleDivisiPemintaRequest $request, DivisiPeminta $area): RedirectResponse
    {
        Gate::authorize('toggle', $area);

        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $filters = $request->validated();

        $area = $this->divisiPemintaService->toggle($area);
        $status = $area->is_aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('master.barang.index', [
            'tab' => 'area',
            'area_periode' => $filters['area_periode'] ?? null,
        ])->with('success', "Area/peminta {$area->nama} berhasil {$status}.");
    }

    public function destroy(Request $request, DivisiPeminta $area): RedirectResponse
    {
        Gate::authorize('delete', $area);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $name = $area->nama;
        $this->divisiPemintaService->delete($area);

        return redirect()->route('master.barang.index', [
            'tab' => 'area',
            'area_periode' => $request->input('area_periode'),
        ])->with('success', "Area/peminta {$name} berhasil dihapus.");
    }
}
