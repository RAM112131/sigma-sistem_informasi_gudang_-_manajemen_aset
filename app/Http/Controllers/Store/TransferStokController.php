<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StoreTransferStokRequest;
use App\Models\Pembelian;
use App\Models\TransferStok;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\TransferStokService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

final class TransferStokController extends Controller
{
    public function __construct(
        private readonly TransferStokService $transferStokService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $storeUnit = $this->unitResolver->resolve($request->user(), 'store');
        abort_if($storeUnit === null, 404, 'Unit Store tidak ditemukan.');

        return view('store.transfer.index', [
            'storeUnit' => $storeUnit,
            'approvedPos' => $this->transferStokService->listApprovedInternalStorePos(),
            'transfers' => $this->transferStokService->listTransfers($storeUnit),
        ]);
    }

    public function show(TransferStok $transferStok): View
    {
        Gate::authorize('view', $transferStok);

        return view('store.transfer.show', [
            'transfer' => $this->transferStokService->getTransferDetail($transferStok),
        ]);
    }

    public function store(StoreTransferStokRequest $request): RedirectResponse
    {
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_if($user === null || $storeUnit === null, 403);

        $pembelian = Pembelian::query()->findOrFail((int) $request->validated('pembelian_id'));
        Gate::authorize('createFromPo', [TransferStok::class, $pembelian]);

        try {
            $transfer = $this->transferStokService->createFromPo(
                $storeUnit,
                $user,
                $pembelian,
                $request->validated(),
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('store.transfer.show', $transfer)
            ->with('success', "Transfer {$transfer->nomor_sj} berhasil dikirim ke {$transfer->unitTujuan?->nama}.");
    }
}
