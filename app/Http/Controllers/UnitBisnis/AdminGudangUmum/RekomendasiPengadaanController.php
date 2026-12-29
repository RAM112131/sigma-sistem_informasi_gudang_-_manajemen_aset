<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Exports\AdminGu\RekomendasiPengadaanExport;
use App\Http\Controllers\Controller;
use App\Models\RekomendasiPengadaan;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\RekomendasiPengadaanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class RekomendasiPengadaanController extends Controller
{
    public function __construct(
        private readonly RekomendasiPengadaanService $service,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.rekomendasi.index', [
            'unit' => $unit,
            'rekomendasis' => $this->service->listForUnit($unit),
            'minStats' => $this->service->minimumConfigurationStats($unit),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'tanggal_laporan' => ['required', 'date_format:Y-m-d'],
            'periode_awal' => ['nullable', 'date_format:Y-m-d'],
            'periode_akhir' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:periode_awal'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $rekomendasi = $this->service->generateDraft($unit, $user, $validated);

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.show', $rekomendasi)
            ->with('success', "Draft rekomendasi {$rekomendasi->nomor_rekomendasi} berhasil dibuat. Tidak ada perubahan stok.");
    }

    public function show(Request $request, RekomendasiPengadaan $rekomendasi): View
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $rekomendasi->load([
            'creator:id,name',
            'finalizedBy:id,name',
            'details.barang:id,kode,nama,kategori_id,satuan_id',
            'details.barang.kategori:id_kategori,nama',
            'details.barang.satuan:id_satuan,nama',
        ]);

        return view('unit-bisnis.admin-gudang-umum.rekomendasi.show', [
            'unit' => $unit,
            'rekomendasi' => $rekomendasi,
        ]);
    }

    public function update(Request $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.qty_rekomendasi' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $this->service->updateDraft($unit, $rekomendasi, $validated);

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.show', $rekomendasi)
            ->with('success', 'Draft rekomendasi kebutuhan berhasil diperbarui.');
    }

    public function finalize(Request $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $this->service->finalize($unit, $user, $rekomendasi);

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.show', $rekomendasi)
            ->with('success', 'Laporan kebutuhan difinalisasi dan siap diekspor ke sistem perusahaan. Stok tidak berubah.');
    }

    public function updateRefs(Request $request, RekomendasiPengadaan $rekomendasi): RedirectResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $validated = $request->validate([
            'nomor_pr_eksternal' => ['nullable', 'string', 'max:80'],
            'nomor_po_eksternal' => ['nullable', 'string', 'max:80'],
        ]);

        $this->service->updateExternalRefs($unit, $rekomendasi, $validated);

        return redirect()
            ->route('unit-bisnis.admin-gu.rekomendasi.show', $rekomendasi)
            ->with('success', 'Referensi PR/PO eksternal diperbarui sebagai metadata.');
    }

    public function exportExcel(Request $request, RekomendasiPengadaan $rekomendasi): BinaryFileResponse
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        return Excel::download(
            new RekomendasiPengadaanExport($rekomendasi),
            strtolower($rekomendasi->nomor_rekomendasi).'.xlsx',
        );
    }

    public function exportPdf(Request $request, RekomendasiPengadaan $rekomendasi): Response
    {
        $unit = $this->resolveUnit($request);
        abort_if((int) $rekomendasi->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $rekomendasi->load([
            'creator:id,name',
            'finalizedBy:id,name',
            'details.barang:id,kode,nama,kategori_id,satuan_id',
            'details.barang.kategori:id_kategori,nama',
            'details.barang.satuan:id_satuan,nama',
        ]);

        return Pdf::loadView('unit-bisnis.admin-gudang-umum.rekomendasi.pdf', [
            'unit' => $unit,
            'rekomendasi' => $rekomendasi,
        ])
            ->setPaper('a4', 'landscape')
            ->download(strtolower($rekomendasi->nomor_rekomendasi).'.pdf');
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
