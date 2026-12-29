<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\FilterTransaksiAdminGURequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StorePengeluaranHarianRequest;
use App\Models\Pengeluaran;
use App\Models\UnitBisnis;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\TransaksiAdminGudangUmumQueryService;
use App\Services\UnitBisnis\TransaksiGudangUmumService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

final class PengeluaranController extends Controller
{
    public function __construct(
        private readonly TransaksiGudangUmumService $transaksiService,
        private readonly TransaksiAdminGudangUmumQueryService $queryService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(FilterTransaksiAdminGURequest $request): View
    {
        $unit = $this->unit($request);
        $filters = $request->validated();

        return view('unit-bisnis.admin-gudang-umum.transaksi.pengeluaran.index', [
            'unit' => $unit,
            'pengeluarans' => $this->queryService->pengeluaranList($unit, $filters),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Pengeluaran::class);
        $unit = $this->unit($request);

        return view('unit-bisnis.admin-gudang-umum.transaksi.pengeluaran.create', [
            'unit' => $unit,
            'tanggal' => now()->toDateString(),
            ...$this->queryService->issueFormData($unit),
        ]);
    }

    public function store(StorePengeluaranHarianRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validated();
        $validated['status'] = 'draft';

        try {
            $pengeluaran = $this->transaksiService->recordPengeluaran($unit, $user, $validated);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengeluaran.index')
            ->with('success', "Draft pengeluaran {$pengeluaran->nomor_pengeluaran} berhasil disimpan; stok belum berubah.");
    }

    public function show(Request $request, Pengeluaran $pengeluaran): View
    {
        Gate::authorize('view', $pengeluaran);
        $unit = $this->unit($request);
        abort_if((int) $pengeluaran->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $pengeluaran->load([
            'unitTujuan:id,nama',
            'pelaksanaFisik:id,name',
            'pencatat:id,name',
            'postedBy:id,name',
            'details.barang:id,kode,nama,satuan_id',
            'details.barang.satuan:id_satuan,nama',
            'details.satuan:id_satuan,nama',
            'details.divisiPeminta:id_divisi_peminta,nama',
        ]);

        return view('unit-bisnis.admin-gudang-umum.transaksi.pengeluaran.show', [
            'unit' => $unit,
            'pengeluaran' => $pengeluaran,
        ]);
    }

    public function post(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        Gate::authorize('post', $pengeluaran);
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $posted = $this->transaksiService->postDraftPengeluaran($unit, $user, $pengeluaran);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengeluaran.index')
            ->with('success', "Pengeluaran {$posted->nomor_pengeluaran} berhasil diposting.");
    }

    public function reject(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        Gate::authorize('post', $pengeluaran);
        $validated = $request->validate([
            'alasan' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $rejected = $this->transaksiService->rejectPengeluaranDraft(
                $unit,
                $user,
                $pengeluaran,
                $validated['alasan'],
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengeluaran.index')
            ->with('success', "Draft pengeluaran {$rejected->nomor_pengeluaran} dibatalkan.");
    }

    private function unit(Request $request): UnitBisnis
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
