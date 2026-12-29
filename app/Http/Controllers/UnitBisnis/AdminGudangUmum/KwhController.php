<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\KwhRecord;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\KwhRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

final class KwhController extends Controller
{
    public function __construct(
        private readonly KwhRecordService $service,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->resolveUnit($request);
        $validated = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
        ]);
        $bulan = (string) ($validated['bulan'] ?? now()->format('Y-m'));
        $periodLabel = Carbon::createFromFormat('Y-m-d', $bulan.'-01')
            ->locale('id')
            ->translatedFormat('F Y');

        return view('unit-bisnis.admin-gudang-umum.kwh.index', [
            'unit' => $unit,
            'bulan' => $bulan,
            'periodLabel' => $periodLabel,
            'today' => now()->toDateString(),
            ...$this->service->listForMonth($unit, $bulan),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'tanggal_catat' => ['required', 'date_format:Y-m-d'],
            'meter_lwbp' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'meter_wbp' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'ct_factor' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = $this->service->store($unit, $user, $validated);
        $bulan = $record->tanggal_catat->format('Y-m');

        return redirect()
            ->route('unit-bisnis.admin-gu.kwh.index', ['bulan' => $bulan])
            ->with('success', "Draft pencatatan meter KWH tanggal {$record->tanggal_catat->format('d/m/Y')} berhasil disimpan.");
    }

    public function post(Request $request, KwhRecord $record): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_if((int) $record->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $posted = $this->service->post($unit, $user, $record);

        return redirect()
            ->route('unit-bisnis.admin-gu.kwh.index', ['bulan' => $posted->tanggal_catat->format('Y-m')])
            ->with('success', "Pencatatan KWH tanggal {$posted->tanggal_catat->format('d/m/Y')} berhasil diposting.");
    }

    private function resolveUnit(Request $request): UnitBisnis
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
