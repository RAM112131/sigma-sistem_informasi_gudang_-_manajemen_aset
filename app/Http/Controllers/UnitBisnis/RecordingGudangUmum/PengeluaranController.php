<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\RecordingGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\Pengeluaran;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\RecordingMonitoringService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

final class PengeluaranController extends Controller
{
    public function __construct(
        private readonly RecordingMonitoringService $monitoringService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Pengeluaran::class);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        return view('unit-bisnis.recording-gudang-umum.pengeluaran.index', [
            'unit' => $unit,
            'pengeluarans' => $this->monitoringService->getPengeluaranMonitoring($unit, $user),
            'canCreate' => PermissionAccess::allows($user, 'recording_gu.pengeluaran.create'),
            ...$this->monitoringService->getPengeluaranFormData($unit, $user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('createDraftByRecording', Pengeluaran::class);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'tanggal_pengeluaran' => ['required', 'date'],
            'nomor_bukti_asal' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', Rule::exists('barangs', 'id')],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.divisi_peminta_id' => ['nullable', 'integer', Rule::exists('divisi_pemintas', 'id_divisi_peminta')],
            'items.*.kategori_penggunaan' => ['required', 'string', Rule::in(['produksi', 'teknisi', 'operasional', 'lainnya', 'belum_diklasifikasikan'])],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $header = $this->monitoringService->recordPengeluaranByRecording($unit, $user, $validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.recording-gu.pengeluaran.index')
            ->with('success', "Catatan BPB {$header->nomor_pengeluaran} berhasil dikirim ke antrean rekonsiliasi Admin GU.");
    }
}
