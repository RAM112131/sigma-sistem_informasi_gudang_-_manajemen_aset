<?php

declare(strict_types=1);

/**
 * PengeluaranStoreController
 */

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\BuatPemindahanLangsungRequest;
use App\Http\Requests\Store\FilterPengeluaranStoreRequest;
use App\Http\Requests\Store\KonfirmasiKirimStoreRequest;
use App\Http\Requests\Store\ProsesPermintaanStoreRequest;
use App\Http\Requests\Store\SearchBarangStoreRequest;
use App\Http\Requests\Store\TolakPermintaanStoreRequest;
use App\Models\PermintaanBarang;
use App\Models\TransferStok;
use App\Models\User;
use App\Services\Store\PengeluaranStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PengeluaranStoreController extends Controller
{
    public function __construct(
        private readonly PengeluaranStoreService $pengeluaranService,
    ) {}

    public function permintaanIndex(FilterPengeluaranStoreRequest $request): View
    {
        $filters = $request->validated();

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $canCreatePengeluaran = $this->pengeluaranService->canCreateTransfers($user);

        return $this->renderPermintaanTab($filters, $canCreatePengeluaran);
    }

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
        $canCreatePengeluaran = $this->pengeluaranService->canCreateTransfers($user);

        if (in_array($tab, ['pemindahan', 'langsung'], true) && ! $canCreatePengeluaran) {
            $tab = 'permintaan';
        }

        if ($tab === 'permintaan') {
            return $this->renderPermintaanTab($filters, $canCreatePengeluaran);
        }

        ['countMenunggu' => $countMenunggu, 'countSiapProses' => $countSiapProses] = $this->pengeluaranService->getNoticeCounters();

        $printDoc = null;
        if (session('print_sj')) {
            $printDoc = $this->pengeluaranService->getPrintDocument((string) session('print_sj'));
        }

        if ($tab === 'histori') {
            $tglAwal = $filters['tgl_awal'] ?? null;
            $tglAkhir = $filters['tgl_akhir'] ?? null;

            $historiData = $this->pengeluaranService->getHistoriDocuments(
                compact('search', 'status', 'tglAwal', 'tglAkhir')
            );

            $paginatedDocs = $historiData['paginatedDocs'];
            $allTransfers = $historiData['allTransfers'];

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
                'printDoc',
                'canCreatePengeluaran'
            ));
        }

        $formData = $this->pengeluaranService->getPemindahanFormData(
            isset($filters['permintaan_id']) ? (int) $filters['permintaan_id'] : null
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

    /**
     * @param  array<string, mixed>  $filters
     */
    private function renderPermintaanTab(array $filters, bool $canCreatePengeluaran): View
    {
        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? ($filters['q'] ?? ''));

        ['countMenunggu' => $countMenunggu, 'countSiapProses' => $countSiapProses] = $this->pengeluaranService->getNoticeCounters();

        $permintaans = $this->pengeluaranService->getPermintaanListing(compact('status', 'search'));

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

    public function prosesPermintaan(ProsesPermintaanStoreRequest $request, PermintaanBarang $permintaan): RedirectResponse
    {
        $validated = $request->validated();

        $nomorKeluar = $this->pengeluaranService->allocateRequest(
            $permintaan,
            $validated['qty_dialokasikan'],
            $validated['nomor_keluar'] ?? null,
            (int) Auth::id(),
        );

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengiriman barang untuk permintaan {$permintaan->nomor_permintaan} berhasil diproses dan dikirim (No. Dokumen: {$nomorKeluar}).")
            ->with('print_sj', $nomorKeluar);
    }

    public function cariBarangPemindahan(SearchBarangStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $results = $this->pengeluaranService->searchBarang(trim($validated['q']));

        return response()->json(['data' => $results]);
    }

    public function buatPemindahanLangsung(BuatPemindahanLangsungRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $nomorKeluar = $this->pengeluaranService->createDirectTransfer($validated, (int) Auth::id());

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengiriman barang dokumen {$nomorKeluar} berhasil diproses dan dikirim.")
            ->with('print_sj', $nomorKeluar);
    }

    public function tolakPermintaan(TolakPermintaanStoreRequest $request, PermintaanBarang $permintaan): RedirectResponse
    {
        $validated = $request->validated();

        $this->pengeluaranService->rejectRequest($permintaan, $validated['alasan_penolakan']);

        return redirect()->route('store.permintaan.index')
            ->with('success', "Permintaan {$permintaan->nomor_permintaan} ditolak.");
    }

    public function konfirmasiKirim(KonfirmasiKirimStoreRequest $request, TransferStok $transfer): RedirectResponse
    {
        $validated = $request->validated();

        $fotoPath = null;
        if ($request->hasFile('foto_bukti')) {
            $fotoPath = $request->file('foto_bukti')->store('transfer_bukti', 'public');
        }

        $nomorBase = $this->pengeluaranService->confirmShipment(
            $transfer,
            (int) $validated['qty_dikirim'],
            $validated['supir_pengantar'] ?? null,
            $fotoPath,
            (int) Auth::id(),
        );

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengiriman {$transfer->nomor_sj} berhasil dikonfirmasi dikirim.")
            ->with('print_sj', $nomorBase);
    }
}
