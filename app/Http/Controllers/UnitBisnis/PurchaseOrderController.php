<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\StorePoGuRequest;
use App\Models\Pembelian;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Svp\SvpPoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

final class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly SvpPoService $poService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Pembelian::class);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $status = $request->string('status')->toString() ?: null;

        return view('unit-bisnis.po.index', [
            'unit' => $unit,
            'status' => $status,
            'purchaseOrders' => $this->poService->listUnitPurchaseOrders($unit, $status),
            'isRecordingGu' => $user !== null
                && $user->hasRole('Recording Gudang Umum')
                && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Pembelian::class);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $revisiDariId = $request->integer('revisi_dari_id') ?: null;

        return view('unit-bisnis.po.create', $this->poService->getUnitCreateFormData($unit, $user, $revisiDariId));
    }

    public function store(StorePoGuRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $pembelian = $this->poService->createPoGu($unit, $user, $request->validated());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.po.show', $pembelian)
            ->with('success', "PO {$pembelian->nomor_po} berhasil dibuat ({$pembelian->status}).");
    }

    public function show(Request $request, Pembelian $pembelian): View
    {
        Gate::authorize('view', $pembelian);

        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if($unit === null, 403);

        return view('unit-bisnis.po.show', [
            'unit' => $unit,
            'pembelian' => $this->poService->getPurchaseOrderDetail($pembelian),
        ]);
    }

    public function submit(Request $request, Pembelian $pembelian): RedirectResponse
    {
        Gate::authorize('submit', $pembelian);

        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if($unit === null, 403);

        try {
            $this->poService->submitDraft($pembelian, $unit);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.po.show', $pembelian)
            ->with('success', "PO {$pembelian->nomor_po} berhasil diajukan ke SVP.");
    }
}
