<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\FilterPengeluaranStoreRequest;
use App\Http\Requests\Store\SearchBarangStoreRequest;
use App\Http\Requests\Store\StorePengeluaranStoreRequest;
use App\Models\Pengeluaran;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\PengeluaranStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $storeUnit = $this->unitResolver->resolve($user, 'store');
        $unitBisnisId = $storeUnit?->id;
        $canCreatePengeluaran = $this->pengeluaranService->canCreate($user);
        $canPostPengeluaran = $this->pengeluaranService->canPost($user);

        $tab = $filters['tab'] ?? ($canCreatePengeluaran ? 'langsung' : 'histori');
        if (! in_array($tab, ['langsung', 'histori'], true)) {
            $tab = 'histori';
        }
        if ($tab === 'langsung' && ! $canCreatePengeluaran) {
            $tab = 'histori';
        }

        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? ($filters['q'] ?? ''));

        $printDoc = null;
        if (session('print_sj')) {
            $printDoc = $this->pengeluaranService->getPrintDocument((string) session('print_sj'), $unitBisnisId);
        }

        if ($tab === 'histori') {
            $tglAwal = $filters['tgl_awal'] ?? null;
            $tglAkhir = $filters['tgl_akhir'] ?? null;

            $pengeluaranList = $this->pengeluaranService->getHistoriListing(
                compact('search', 'status', 'tglAwal', 'tglAkhir'),
                15,
                $unitBisnisId,
            );

            return view('store.pengeluaran.histori', compact(
                'tab',
                'status',
                'search',
                'tglAwal',
                'tglAkhir',
                'pengeluaranList',
                'printDoc',
                'canCreatePengeluaran',
                'canPostPengeluaran',
            ));
        }

        $formData = $this->pengeluaranService->getFormData($unitBisnisId, (array) old('items', []));

        return view('store.pengeluaran.form', [
            'tab' => 'langsung',
            'canCreatePengeluaran' => $canCreatePengeluaran,
            'tujuanUnits' => $formData['tujuanUnits'],
            'divisis' => $formData['divisis'],
            'pelaksanaFisiks' => $formData['pelaksanaFisiks'],
            'nomorKeluar' => $formData['nomorKeluar'],
            'oldItems' => $formData['oldItems'],
            'printDoc' => $printDoc,
        ]);
    }

    public function store(StorePengeluaranStoreRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($storeUnit !== null, 403, 'Unit Store tidak ditemukan.');

        $validated = $request->validated();

        $fotoPath = null;
        if ($request->hasFile('foto_dokumen')) {
            $fotoPath = $request->file('foto_dokumen')->store('pengeluaran_store', 'public');
        }

        $nomorPengeluaran = $this->pengeluaranService->createPengeluaran(
            $validated,
            (int) $user->id,
            (int) $storeUnit->id,
            $fotoPath,
        );

        $response = redirect()
            ->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengeluaran Store {$nomorPengeluaran} berhasil dicatat.");

        if (($validated['status'] ?? 'posted') === 'posted') {
            $response->with('print_sj', $nomorPengeluaran);
        }

        return $response;
    }

    public function post(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($this->pengeluaranService->canPost($user), 403);

        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($storeUnit !== null, 403, 'Unit Store tidak ditemukan.');

        try {
            $posted = $this->pengeluaranService->postDraft($pengeluaran, (int) $user->id, (int) $storeUnit->id);
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengeluaran Store {$posted->nomor_pengeluaran} berhasil diposting ke stok.")
            ->with('print_sj', $posted->nomor_pengeluaran);
    }

    public function searchBarang(SearchBarangStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $storeUnit = $user instanceof User ? $this->unitResolver->resolve($user, 'store') : null;

        $results = $storeUnit === null
            ? collect()
            : $this->pengeluaranService->searchBarang(trim($validated['q']), 20, (int) $storeUnit->id);

        return response()->json(['data' => $results]);
    }
}
