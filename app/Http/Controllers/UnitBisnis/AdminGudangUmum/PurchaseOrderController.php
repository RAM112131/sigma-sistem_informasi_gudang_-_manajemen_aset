<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\IndexPurchaseOrderRequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StoreSupplierPurchaseOrderRequest;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AdminGu\PurchaseOrderService;
use App\Services\Shared\ActiveGudangResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderService $service,
        private readonly ActiveGudangResolver $gudangResolver,
    ) {}

    public function index(IndexPurchaseOrderRequest $request): View
    {
        $user = $this->user($request);
        $gudang = $this->gudangResolver->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.purchase-order.index', [
            'activeGudang' => $gudang,
            ...$this->service->pageData($gudang, $request->validated()),
        ]);
    }

    public function createSupplier(IndexPurchaseOrderRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.purchase-order.create-supplier', [
            ...$this->service->createPageData($gudang),
        ]);
    }

    public function storeSupplier(StoreSupplierPurchaseOrderRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $gudang = $this->gudangResolver->resolveUnit($request);
        $order = $this->service->createSupplierOrder($user, $gudang, $request->validated());

        return redirect()->route('unit-bisnis.admin-gu.po.show', $order)
            ->with('success', "PO {$order->nomor_po} berhasil dibuat dan menunggu approval.");
    }

    public function createStore(): RedirectResponse
    {
        return redirect()->route('unit-bisnis.admin-gu.permintaan.index', [
            'tab' => 'buat_permintaan',
        ])->with('info', 'PO ke Store menggunakan alur Permintaan Barang yang sudah terintegrasi dengan Gudang Store.');
    }

    public function show(IndexPurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.purchase-order.show', [
            'activeGudang' => $gudang,
            'order' => $this->service->findForGudang($purchaseOrder, $gudang),
        ]);
    }

    private function user(IndexPurchaseOrderRequest|StoreSupplierPurchaseOrderRequest $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
