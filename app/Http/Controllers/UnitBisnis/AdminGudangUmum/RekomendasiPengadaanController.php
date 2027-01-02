<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Exports\AdminGu\RekomendasiPengadaanExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminGu\StoreRekomendasiRequest;
use App\Http\Requests\AdminGu\UpdateRekomendasiRefsRequest;
use App\Http\Requests\AdminGu\UpdateRekomendasiRequest;
use App\Models\RekomendasiPengadaan;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\PrintExportSettingsService;
use App\Services\UnitBisnis\RekomendasiPengadaanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class RekomendasiPengadaanController extends Controller
{
    public function __construct(
        private readonly RekomendasiPengadaanService $service,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly PrintExportSettingsService $printExportSettings,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->resolveUnit($request);
        $filters = [
            'status' => is_string($request->query('status')) ? $request->query('status') : '',
            'tujuan' => is_string($request->query('tujuan')) ? $request->query('tujuan') : '',
            'q' => is_string($request->query('q')) ? trim($request->query('q')) : '',
        ];
        $preselectBarangId = $request->integer('barang_id') > 0 ? $request->integer('barang_id') : null;

        return view('unit-bisnis.admin-gudang-umum.rekomendasi.index', [
            'unit' => $unit,
            'filters' => $filters,
            'preselectBarangId' => $preselectBarangId,
            'candidates' => $this->service->criticalCandidatesForUnit($unit),
            'rekomendasis' => $this->service->listForUnit($unit, $filters),
            'minStats' => $this->service->minimumConfigurationStats($unit),
        ]);
    }

    public function store(StoreRekomendasiRequest $request): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $rekomendasi = $this->service->generateDraft($unit, $user, $request->validated());
        $message = $rekomendasi->status === 'final'
            ? "Pengajuan {$rekomendasi->nomor_rekomendasi} selesai dicatat dan siap diexport ke Excel."
            : "Draft pengajuan {$rekomendasi->nomor_rekomendasi} berhasil disimpan. Tidak ada perubahan stok.";

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat'])
            ->with('success', $message);
    }

    public function show(Request $request, RekomendasiPengadaan $rekomendasi): View
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $rekomendasi->load([
            'creator:id,name',
            'finalizedBy:id,name',
            'details' => static fn ($query) => $query->orderBy('id'),
            'details.barang:id,kode,nama,kategori_id,satuan_id',
            'details.barang.kategori:id_kategori,nama',
            'details.barang.satuan:id_satuan,nama',
        ]);

        return view('unit-bisnis.admin-gudang-umum.rekomendasi.show', [
            'unit' => $unit,
            'rekomendasi' => $rekomendasi,
        ]);
    }

    public function update(UpdateRekomendasiRequest $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $this->service->updateDraft($unit, $rekomendasi, $request->validated());

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat'])
            ->with('success', 'Draft pengajuan kebutuhan berhasil diperbarui.');
    }

    public function finalize(UpdateRekomendasiRequest $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $this->service->finalize($unit, $user, $rekomendasi, $request->validated());

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat'])
            ->with('success', "Pengajuan {$rekomendasi->nomor_rekomendasi} selesai dicatat dan siap diexport ke Excel. Stok tidak berubah.");
    }

    public function cancel(Request $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $validated = $request->validate([
            'alasan' => ['nullable', 'string', 'max:300'],
        ]);

        $this->service->cancel($unit, $user, $rekomendasi, $validated['alasan'] ?? null);

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat'])
            ->with('success', "Pengajuan {$rekomendasi->nomor_rekomendasi} dibatalkan. Barang otomatis kembali tersedia di tab Pengajuan Barang.");
    }

    public function destroy(Request $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $nomor = $rekomendasi->nomor_rekomendasi;
        $this->service->deleteDraft($unit, $rekomendasi);

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat'])
            ->with('success', "Pengajuan {$nomor} berhasil dihapus.");
    }

    public function updateRefs(UpdateRekomendasiRefsRequest $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $this->service->updateExternalRefs($unit, $rekomendasi, $request->validated());

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.show', $rekomendasi)
            ->with('success', 'Referensi PR/PO eksternal diperbarui sebagai metadata.');
    }

    public function exportExcel(Request $request, RekomendasiPengadaan $rekomendasi): BinaryFileResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        return Excel::download(
            new RekomendasiPengadaanExport(
                $rekomendasi,
                $this->printExportSettings->excelSettingsForUnitId((int) $unit->getKey()),
            ),
            strtolower($rekomendasi->nomor_rekomendasi).'.xlsx',
        );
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
