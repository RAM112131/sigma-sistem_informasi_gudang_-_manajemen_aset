<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\DeleteUnitBisnisRequest;
use App\Http\Requests\SuperAdmin\IndexUnitBisnisRequest;
use App\Http\Requests\SuperAdmin\StoreUnitBisnisRequest;
use App\Http\Requests\SuperAdmin\UpdateUnitBisnisRequest;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SuperAdmin\UnitBisnisService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class UnitBisnisController extends Controller
{
    public function __construct(
        private readonly UnitBisnisService $unitBisnisService,
    ) {}

    public function index(IndexUnitBisnisRequest $request): View
    {
        $filters = $request->validated();

        return view('super-admin.unit-bisnis.index', [
            'unitBisnisList' => $this->unitBisnisService->paginate($filters),
            'filters' => $filters,
            'jenisOptions' => UnitBisnis::JENIS_LABELS,
        ]);
    }

    public function create(): View
    {
        return view('super-admin.unit-bisnis.form', $this->unitBisnisService->formData());
    }

    public function store(StoreUnitBisnisRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $unitBisnis = $this->unitBisnisService->create(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.unit-bisnis.index')
            ->with('success', "Unit bisnis '{$unitBisnis->nama}' berhasil dibuat.");
    }

    public function edit(UnitBisnis $unitBisnis): View
    {
        return view('super-admin.unit-bisnis.form', $this->unitBisnisService->formData($unitBisnis));
    }

    public function update(UpdateUnitBisnisRequest $request, UnitBisnis $unitBisnis): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $updated = $this->unitBisnisService->update(
            $unitBisnis,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.unit-bisnis.index')
            ->with('success', "Unit bisnis '{$updated->nama}' berhasil diperbarui.");
    }

    public function destroy(DeleteUnitBisnisRequest $request, UnitBisnis $unitBisnis): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $deletedName = $this->unitBisnisService->delete(
            $unitBisnis,
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.unit-bisnis.index')
            ->with('success', "Unit bisnis '{$deletedName}' berhasil dihapus.");
    }
}

