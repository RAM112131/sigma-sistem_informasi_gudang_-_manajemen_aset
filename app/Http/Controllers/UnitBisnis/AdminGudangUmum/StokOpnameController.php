<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Exports\AdminGu\StokOpnameResultExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\IndexStokOpnameRequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\SaveStokOpnameRequest;
use App\Models\StokOpname;
use App\Models\User;
use App\Services\UnitBisnis\PrintExportSettingsService;
use App\Services\UnitBisnis\StokOpnameService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

final class StokOpnameController extends Controller
{
    public function __construct(
        private readonly StokOpnameService $service,
        private readonly PrintExportSettingsService $printExportSettings,
    ) {}

    public function index(IndexStokOpnameRequest $request): View
    {
        $user = $this->user($request);
        $filters = $request->validated();
        $filters['periode'] ??= StokOpnameService::defaultPeriod();
        $pageData = $this->service->getPageData($filters, $user);

        return view('unit-bisnis.admin-gudang-umum.stok-opname.index', $pageData);
    }

    public function drafts(IndexStokOpnameRequest $request): View
    {
        $pageData = $this->service->getDraftsPageData($this->user($request));

        return view('unit-bisnis.admin-gudang-umum.stok-opname.drafts', $pageData);
    }

    public function review(IndexStokOpnameRequest $request): View
    {
        return view(
            'unit-bisnis.admin-gudang-umum.stok-opname.review',
            $this->service->getReviewPageData($this->user($request)),
        );
    }

    public function reviewShow(Request $request, StokOpname $opname): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'scope' => ['nullable', 'in:selisih,semua'],
            'per_page' => ['nullable', 'integer', 'in:25,50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return view(
            'unit-bisnis.admin-gudang-umum.stok-opname.review-show',
            $this->service->getReviewShowPageData($this->user($request), $opname, $validated),
        );
    }

    public function reviewDetail(Request $request, StokOpname $opname): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'scope' => ['nullable', 'in:selisih,semua'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ]);

        return response()->json(
            $this->service->getReviewDetails($this->user($request), $opname, $validated),
        );
    }

    public function exportExcel(Request $request, StokOpname $opname): BinaryFileResponse
    {
        $target = $this->service->opnameForExport($this->user($request), $opname);
        $fileName = 'stok-opname-'.$target->periode->format('Ym').'-'.$target->nomor_opname.'.xlsx';

        return Excel::download(
            new StokOpnameResultExport(
                $target,
                $this->printExportSettings->excelSettingsForUnitId((int) $target->unit_bisnis_id),
            ),
            $fileName,
        );
    }

    public function adjustments(Request $request): View
    {
        Gate::authorize('approveAdjustment', StokOpname::class);

        return view(
            'unit-bisnis.admin-gudang-umum.stok-opname.adjustments',
            $this->service->getAdjustmentsPageData($this->user($request)),
        );
    }

    public function saveDraft(SaveStokOpnameRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $opname = $this->service->saveDraft(
            $this->user($request),
            $validated['periode'],
            $validated['items'],
            isset($validated['snapshot_barang_id']) ? (int) $validated['snapshot_barang_id'] : null,
        );

        return $this->redirectToIndex($opname, $validated)
            ->with('success', 'Draf opname berhasil disimpan. Saldo stok belum berubah.');
    }

    public function submit(SaveStokOpnameRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $opname = $this->service->submit(
            $this->user($request),
            $validated['periode'],
            $validated['items'],
        );

        $message = $opname->status === 'selesai'
            ? 'Seluruh barang sesuai (selisih 0). Sesi opname otomatis selesai tanpa perlu persetujuan terpisah.'
            : 'Pengajuan opname tersimpan. Saldo belum berubah; keputusan akan diproses melalui antrean opname.';

        return $this->redirectToIndex($opname, $validated)
            ->with('success', $message);
    }

    public function approve(Request $request, StokOpname $opname): RedirectResponse
    {
        Gate::authorize('approveAdjustment', $opname);
        $validated = $request->validate([
            'catatan_keputusan' => ['nullable', 'string', 'max:1000'],
        ]);

        $approved = $this->service->approve(
            $this->user($request),
            $opname,
            $validated['catatan_keputusan'] ?? null,
        );

        return redirect()
            ->route('unit-bisnis.admin-gu.stok-opname.adjustments')
            ->with('success', "Opname {$approved->nomor_opname} disetujui dan penyesuaian stok diposting.");
    }

    public function reject(Request $request, StokOpname $opname): RedirectResponse
    {
        Gate::authorize('approveAdjustment', $opname);
        $validated = $request->validate([
            'catatan_keputusan' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $rejected = $this->service->reject(
            $this->user($request),
            $opname,
            $validated['catatan_keputusan'],
        );

        return redirect()
            ->route('unit-bisnis.admin-gu.stok-opname.adjustments')
            ->with('success', "Pengajuan opname {$rejected->nomor_opname} ditolak; saldo tidak berubah.");
    }

    public function reset(IndexStokOpnameRequest $request): RedirectResponse
    {
        $this->user($request);
        $filters = $request->validated();
        $periode = $filters['periode'] ?? StokOpnameService::defaultPeriod();
        $this->service->resetDraft($periode, $this->user($request));

        return redirect()->route('unit-bisnis.admin-gu.stok-opname.index', [
            'periode' => $periode,
            'status' => $filters['status'] ?? null,
            'q' => $filters['q'] ?? null,
            'per_page' => $filters['per_page'] ?? null,
            'page' => $filters['page'] ?? null,
        ])->with('success', 'Hitungan draf berhasil dikosongkan.');
    }

    public function destroyDraft(Request $request, StokOpname $opname): RedirectResponse
    {
        $deleted = $this->service->deleteDraft($this->user($request), $opname);
        $periodLabel = $deleted->periode?->locale('id')->translatedFormat('F Y') ?? $deleted->nomor_opname;

        return redirect()
            ->route('unit-bisnis.admin-gu.stok-opname.drafts')
            ->with('success', "Draf opname periode {$periodLabel} berhasil dihapus.");
    }

    public function pdf(IndexStokOpnameRequest $request): Response
    {
        $this->user($request);
        $filters = $request->validated();
        $periode = $filters['periode'] ?? StokOpnameService::defaultPeriod();
        $opname = $this->service->appliedOpname($periode, $this->user($request))
            ->load(['postedBy', 'dihitungOleh']);

        return Pdf::loadView('unit-bisnis.admin-gudang-umum.stok-opname.pdf', compact('opname'))
            ->setPaper('a4', 'landscape')
            ->download('berita-acara-opname-'.$opname->periode->format('Ym').'.pdf');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function redirectToIndex(StokOpname $opname, array $filters): RedirectResponse
    {
        return redirect()->route('unit-bisnis.admin-gu.stok-opname.index', array_filter([
            'periode' => $filters['periode'] ?? $opname->periode->format('Y-m'),
            'status' => $filters['status'] ?? null,
            'q' => $filters['q'] ?? null,
            'per_page' => $filters['per_page'] ?? null,
            'page' => $filters['page'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));
    }
}
