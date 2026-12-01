<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\DeleteGudangRequest;
use App\Http\Requests\SuperAdmin\IndexGudangRequest;
use App\Http\Requests\SuperAdmin\SearchSuperAdminRequest;
use App\Http\Requests\SuperAdmin\StoreGudangRequest;
use App\Http\Requests\SuperAdmin\UpdateGudangRequest;
use App\Models\Gudang;
use App\Models\User;
use App\Services\SuperAdmin\AdminSearchService;
use App\Services\SuperAdmin\GudangService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class GudangController extends Controller
{
    public function __construct(
        private readonly GudangService $gudangService,
    ) {}

    public function index(IndexGudangRequest $request): View
    {
        return view('super-admin.gudang.index', [
            'gudangs' => $this->gudangService->paginate($request->validated()),
            'filters' => $request->validated(),
        ]);
    }

    public function search(SearchSuperAdminRequest $request, AdminSearchService $search): JsonResponse
    {
        $query = $request->validated('q');
        $data = $search->gudangs($query);

        return response()->json([
            'query' => $query,
            'data' => $data,
            'message' => $data === [] ? "Tidak ditemukan gudang yang cocok untuk \"{$query}\"." : null,
        ]);
    }

    public function create(): View
    {
        return view('super-admin.gudang.form', ['gudang' => null]);
    }

    public function store(StoreGudangRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $gudang = $this->gudangService->create(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.gudang.index')
            ->with('success', "Gudang '{$gudang->nama}' berhasil dibuat.");
    }

    public function edit(Gudang $gudang): View
    {
        return view('super-admin.gudang.form', ['gudang' => $gudang]);
    }

    public function update(UpdateGudangRequest $request, Gudang $gudang): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $gudang = $this->gudangService->update(
            $gudang,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.gudang.index')
            ->with('success', "Gudang '{$gudang->nama}' berhasil diperbarui.");
    }

    public function destroy(DeleteGudangRequest $request, Gudang $gudang): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $name = $gudang->nama;
        $this->gudangService->delete($gudang, $actor, $request->ip(), $request->userAgent());

        return redirect()->route('admin.gudang.index')
            ->with('success', "Gudang '{$name}' berhasil dihapus.");
    }
}
