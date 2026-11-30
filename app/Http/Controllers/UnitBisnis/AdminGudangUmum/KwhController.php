<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\IndexKwhRequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StoreKwhRequest;
use App\Models\User;
use App\Services\AdminGu\KwhService;
use App\Services\Shared\ActiveGudangResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class KwhController extends Controller
{
    public function __construct(
        private readonly KwhService $service,
        private readonly ActiveGudangResolver $gudangResolver,
    ) {}

    public function index(IndexKwhRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.kwh.index', [
            'activeGudang' => $gudang,
            'records' => $this->service->pageData($gudang, $request->validated()),
        ]);
    }

    public function store(StoreKwhRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $gudang = $this->gudangResolver->resolveUnit($request);
        $this->service->save($user, $gudang, $request->validated());

        return back()->with('success', 'Pencatatan KWH berhasil disimpan.');
    }

    public function report(IndexKwhRequest $request): View
    {
        $gudang = $this->gudangResolver->resolveUnit($request);

        return view('unit-bisnis.admin-gudang-umum.kwh.laporan', [
            'activeGudang' => $gudang,
            'records' => $this->service->pageData($gudang, $request->validated()),
        ]);
    }
}
