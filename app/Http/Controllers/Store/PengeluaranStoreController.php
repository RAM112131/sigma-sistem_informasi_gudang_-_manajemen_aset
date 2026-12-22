<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\FilterPengeluaranStoreRequest;
use App\Http\Requests\Store\SearchBarangStoreRequest;
use App\Models\Pembelian;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\PengeluaranStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PengeluaranStoreController extends Controller
{
    public function __construct(
        private readonly PengeluaranStoreService $pengeluaranService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(FilterPengeluaranStoreRequest $request): View
    {
        $filters = $request->validated();

        $tab = $filters['tab'] ?? 'permintaan';
        if (! in_array($tab, ['pemindahan', 'permintaan', 'langsung', 'histori'], true)) {
            $tab = 'permintaan';
        }
        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? ($filters['q'] ?? ''));

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        $unitBisnisId = $storeUnit?->id;
        $canCreatePengeluaran = $this->pengeluaranService->canCreateTransfers($user);

        if (in_array($tab, ['pemindahan', 'langsung'], true) && ! $canCreatePengeluaran) {
            $tab = 'permintaan';
        }

        if ($tab === 'permintaan') {
            return $this->renderPermintaanTab($filters, $canCreatePengeluaran, $unitBisnisId);
        }

        ['countMenunggu' => $countMenunggu, 'countSiapProses' => $countSiapProses] = $this->pengeluaranService->getNoticeCounters($unitBisnisId);

        $printDoc = null;
        if (session('print_sj')) {
            $printDoc = $this->pengeluaranService->getPrintDocument((string) session('print_sj'), $unitBisnisId);
        }

        if ($tab === 'histori') {
            $tglAwal = $filters['tgl_awal'] ?? null;
            $tglAkhir = $filters['tgl_akhir'] ?? null;

            $historiData = $this->pengeluaranService->getHistoriDocuments(
                compact('search', 'status', 'tglAwal', 'tglAkhir'),
                15,
                $unitBisnisId,
            );

            $paginatedDocs = $historiData['paginatedDocs'];
            $allTransfers = $historiData['allTransfers'];
            $internalIssues = $historiData['internalIssues'];

            return view('store.pengeluaran.histori', compact(
                'tab',
                'status',
                'search',
                'tglAwal',
                'tglAkhir',
                'countMenunggu',
                'countSiapProses',
                'paginatedDocs',
                'allTransfers',
                'internalIssues',
                'printDoc',
                'canCreatePengeluaran'
            ));
        }

        $permintaanId = $filters['permintaan_id'] ?? $filters['po_id'] ?? null;
        $formData = $this->pengeluaranService->getPemindahanFormData(
            $permintaanId !== null ? (int) $permintaanId : null,
            $unitBisnisId,
        );

        return view('store.pengeluaran.pemindahan', [
            'tab' => $tab,
            'status' => $status,
            'countMenunggu' => $countMenunggu,
            'countSiapProses' => $countSiapProses,
            'canCreatePengeluaran' => $canCreatePengeluaran,
            'activePermintaan' => $formData['activePermintaan'],
            'allocationDetails' => $formData['allocationDetails'],
            'unitUsers' => $formData['unitUsers'],
            'approvedPermintaans' => $formData['approvedPermintaans'],
            'nomorKeluar' => $formData['nomorKeluar'],
            'nomorReqLangsung' => $formData['nomorReqLangsung'],
            'transfers' => null,
            'printDoc' => $printDoc,
        ]);
    }

    private function renderPermintaanTab(array $filters, bool $canCreatePengeluaran, ?int $unitBisnisId): View
    {
        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? ($filters['q'] ?? ''));

        ['countMenunggu' => $countMenunggu, 'countSiapProses' => $countSiapProses] = $this->pengeluaranService->getNoticeCounters($unitBisnisId);

        $permintaans = $this->pengeluaranService->getPermintaanListing(compact('status', 'search'), 15, $unitBisnisId);

        return view('store.permintaan.index', [
            'tab' => 'permintaan',
            'status' => $status,
            'search' => $search,
            'countMenunggu' => $countMenunggu,
            'countSiapProses' => $countSiapProses,
            'permintaans' => $permintaans,
            'canCreatePengeluaran' => $canCreatePengeluaran,
        ]);
    }

    public function prosesPermintaan(Request $request, Pembelian $permintaan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($storeUnit !== null, 403, 'Unit Store tidak ditemukan.');

        $validated = $request->validate([
            'nomor_keluar' => ['nullable', 'string', 'max:60'],
            'qty_dialokasikan' => ['required', 'array', 'min:1'],
            'qty_dialokasikan.*' => ['required', 'numeric', 'min:0'],
        ]);

        $nomorKeluar = $this->pengeluaranService->allocateRequest(
            $permintaan,
            $validated['qty_dialokasikan'],
            $validated['nomor_keluar'] ?? null,
            (int) $user->id,
            (int) $storeUnit->id,
        );

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Dokumen transfer {$nomorKeluar} untuk PO {$permintaan->nomor_po} berhasil disiapkan. Klik 'Kirim & Potong Stok' saat barang diberangkatkan.");
    }

    public function cariBarangPemindahan(SearchBarangStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $storeUnit = $user instanceof User ? $this->unitResolver->resolve($user, 'store') : null;

        $results = $storeUnit === null
            ? collect()
            : $this->pengeluaranService->searchBarang(trim($validated['q']), 20, (int) $storeUnit->id);

        return response()->json(['data' => $results]);
    }

    public function buatPemindahanLangsung(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($storeUnit !== null, 403, 'Unit Store tidak ditemukan.');

        $validated = $request->validate([
            'nomor_keluar' => ['nullable', 'string', 'max:60'],
            'nomor_req_langsung' => ['nullable', 'string', 'max:60'],
            'unit_peminta_teks' => ['nullable', 'string', 'max:150'],
            'pemohon' => ['required', 'string', 'max:150'],
            'petugas' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', Rule::exists('barangs', 'id')],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
        ]);

        $nomorKeluar = $this->pengeluaranService->createInternalIssue($validated, (int) $user->id, (int) $storeUnit->id);

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengeluaran internal Store {$nomorKeluar} berhasil dicatat.")
            ->with('print_sj', $nomorKeluar);
    }
}
