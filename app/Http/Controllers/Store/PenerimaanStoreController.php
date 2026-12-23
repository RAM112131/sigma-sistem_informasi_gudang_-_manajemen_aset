<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\FilterPenerimaanStoreRequest;
use App\Http\Requests\Store\StorePenerimaanStoreRequest;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\PenerimaanStoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class PenerimaanStoreController extends Controller
{
    public function __construct(
        private readonly PenerimaanStoreService $penerimaanService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(FilterPenerimaanStoreRequest $request): View
    {
        $activeTab = $request->query('tab');
        $activeTab = is_string($activeTab) ? $activeTab : 'penerimaan_baru';
        $supplier = $request->query('supplier');
        $supplier = is_string($supplier) ? trim($supplier) : '';

        $dateFilters = $request->validated();

        $search = trim($dateFilters['search'] ?? ($dateFilters['q'] ?? ''));

        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user instanceof User ? $user : null, 'store');

        $listingData = $this->penerimaanService->getListingData(
            [
                'search' => $search,
                'supplier' => $supplier,
                'date_from' => $dateFilters['date_from'] ?? null,
                'date_to' => $dateFilters['date_to'] ?? null,
            ],
            20,
            $storeUnit?->id,
        );

        return view('store.penerimaan.index', array_merge($listingData, [
            'activeTab' => $activeTab,
            'search' => $search,
            'unitBisnisId' => $storeUnit?->id,
            'scope' => 'store',
        ]));
    }

    public function store(StorePenerimaanStoreRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_unless($storeUnit !== null, 403, 'Unit Store tidak ditemukan.');

        $tanpaSj = $request->boolean('tanpa_surat_jalan');
        $validated = $request->validated();

        $sanitizedSourceGroups = $this->penerimaanService->sanitizeSourceGroups($tanpaSj, $validated);

        $fotoPath = null;
        if ($request->hasFile('foto_dokumen')) {
            $fotoPath = $request->file('foto_dokumen')->store('penerimaan_store', 'public');
        }

        $receiptResult = $this->penerimaanService->createReceipts(
            $validated,
            $sanitizedSourceGroups,
            $fotoPath,
            (int) $user->id,
            (int) $storeUnit->id,
        );

        $nomorPenerimaan = $receiptResult['numbers'];
        $itemCount = $receiptResult['item_count'];

        return redirect()->route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan'])
            ->with('success', 'Penerimaan Barang berhasil disimpan dengan No Penerimaan: '.implode(', ', $nomorPenerimaan)." ({$itemCount} baris barang); stok ter-update!");
    }
}
