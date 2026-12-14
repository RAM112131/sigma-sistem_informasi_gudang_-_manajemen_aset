<?php

declare(strict_types=1);

namespace App\Http\Controllers\Svp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Svp\ApprovePoRequest;
use App\Http\Requests\Svp\RejectPoRequest;
use App\Models\Pembelian;
use App\Services\Svp\SvpPoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

final class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly SvpPoService $svpPoService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Pembelian::class);

        $filters = [
            'status' => $request->string('status')->toString() ?: null,
            'unit_bisnis_id' => $request->integer('unit_bisnis_id') ?: null,
            'search' => $request->string('search')->toString() ?: null,
        ];

        return view('svp.po.index', [
            'purchaseOrders' => $this->svpPoService->listPurchaseOrders($filters),
            'unitBisnisList' => $this->svpPoService->listActiveUnits(),
            'filters' => $filters,
        ]);
    }

    public function show(Pembelian $pembelian): View
    {
        Gate::authorize('view', $pembelian);

        return view('svp.po.show', [
            'pembelian' => $this->svpPoService->getPurchaseOrderDetail($pembelian),
        ]);
    }

    public function approve(ApprovePoRequest $request, Pembelian $pembelian): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        try {
            $this->svpPoService->approve(
                $pembelian,
                $user,
                $request->validated('catatan_approval'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('svp.po.show', $pembelian)
            ->with('success', "PO {$pembelian->nomor_po} berhasil disetujui.");
    }

    public function reject(RejectPoRequest $request, Pembelian $pembelian): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        try {
            $this->svpPoService->reject(
                $pembelian,
                $user,
                (string) $request->validated('alasan_penolakan'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('svp.po.show', $pembelian)
            ->with('success', "PO {$pembelian->nomor_po} telah ditolak.");
    }
}
