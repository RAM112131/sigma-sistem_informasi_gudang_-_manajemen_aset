<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\FilterPengeluaranStoreRequest;
use App\Http\Requests\Store\SearchBarangStoreRequest;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\PengeluaranStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

final class PengeluaranStoreController extends Controller
{
    public function __construct(
        private readonly PengeluaranStoreService $pengeluaranService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(FilterPengeluaranStoreRequest $request): View
    {
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($user instanceof User && $storeUnit !== null, 403);

        $filters = $request->validated();
        $tab = $filters['tab'] ?? 'permintaan';
        if (! in_array($tab, ['pemindahan', 'permintaan', 'langsung', 'histori'], true)) {
            $tab = 'permintaan';
        }

        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? ($filters['q'] ?? ''));
        $canCreatePengeluaran = $this->pengeluaranService->canCreateTransfers($user);

        if (in_array($tab, ['pemindahan', 'langsung'], true) && ! $canCreatePengeluaran) {
            $tab = 'permintaan';
        }

        ['countMenunggu' => $countMenunggu, 'countSiapProses' => $countSiapProses] = $this->pengeluaranService->getNoticeCounters();

        if ($tab === 'permintaan') {
            return view('store.permintaan.index', [
                'tab' => 'permintaan',
                'status' => $status,
                'search' => $search,
                'countMenunggu' => $countMenunggu,
                'countSiapProses' => $countSiapProses,
                'pos' => $this->pengeluaranService->getPoGuListing(compact('status', 'search')),
                'canCreatePengeluaran' => $canCreatePengeluaran,
            ]);
        }

        if ($tab === 'histori') {
            $tglAwal = $filters['tgl_awal'] ?? null;
            $tglAkhir = $filters['tgl_akhir'] ?? null;
            $historiData = $this->pengeluaranService->getHistoriDocuments(
                $storeUnit,
                compact('search', 'status', 'tglAwal', 'tglAkhir'),
            );

            return view('store.pengeluaran.histori', [
                'tab' => 'histori',
                'status' => $status,
                'search' => $search,
                'tglAwal' => $tglAwal,
                'tglAkhir' => $tglAkhir,
                'countMenunggu' => $countMenunggu,
                'countSiapProses' => $countSiapProses,
                'transfers' => $historiData['transfers'],
                'internalIssues' => $historiData['internalIssues'],
                'canCreatePengeluaran' => $canCreatePengeluaran,
            ]);
        }

        $poId = isset($filters['po_id']) ? (int) $filters['po_id'] : null;

        return view('store.pengeluaran.pemindahan', [
            'tab' => $tab,
            'status' => $status,
            'countMenunggu' => $countMenunggu,
            'countSiapProses' => $countSiapProses,
            'canCreatePengeluaran' => $canCreatePengeluaran,
            'storeUnit' => $storeUnit,
            ...$this->pengeluaranService->getPemindahanFormData($storeUnit, $poId),
        ]);
    }

    public function storeInternal(Request $request): RedirectResponse
    {
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($user instanceof User && $storeUnit !== null, 403);

        $validated = $request->validate([
            'tanggal_pengeluaran' => ['required', 'date'],
            'penerima_nama' => ['required', 'string', 'min:2', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', Rule::exists('barangs', 'id')],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $header = $this->pengeluaranService->recordInternalIssue($storeUnit, $user, $validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengeluaran internal {$header->nomor_pengeluaran} berhasil dicatat dan stok Store telah dipotong.");
    }

    public function cariBarangPemindahan(SearchBarangStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json([
            'data' => $this->pengeluaranService->searchBarang(trim($validated['q'])),
        ]);
    }
}
