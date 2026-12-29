<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\FilterTransaksiAdminGURequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StorePenerimaanHarianRequest;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\TransaksiAdminGudangUmumQueryService;
use App\Services\UnitBisnis\TransaksiGudangUmumService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

final class PenerimaanController extends Controller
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

        return view('unit-bisnis.admin-gudang-umum.transaksi.penerimaan.index', [
            'unit' => $unit,
            'penerimaans' => $this->queryService->penerimaanList($unit, $filters),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', [Penerimaan::class, 'unit_bisnis']);
        $unit = $this->unit($request);

        return view('unit-bisnis.admin-gudang-umum.transaksi.penerimaan.create', [
            'unit' => $unit,
            'tanggal' => now()->toDateString(),
            ...$this->queryService->receiptFormData($unit),
        ]);
    }

    public function store(StorePenerimaanHarianRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validated();
        $validated['status'] = 'draft';

        try {
            $penerimaan = $this->transaksiService->recordPenerimaan($unit, $user, $validated);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index')
            ->with('success', "Draft penerimaan {$penerimaan->nomor_penerimaan} berhasil disimpan.");
    }

    public function storeQueue(Request $request): View
    {
        Gate::authorize('viewAny', Penerimaan::class);
        $unit = $this->unit($request);

        return view('unit-bisnis.admin-gudang-umum.transaksi.penerimaan.store-queue', [
            'unit' => $unit,
            'pengeluarans' => $this->queryService->storeQueue($unit),
            'pelaksanaFisiks' => $this->queryService->receiptFormData($unit)['pelaksanaFisiks'],
        ]);
    }

    public function receiveStore(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        Gate::authorize('create', [Penerimaan::class, 'unit_bisnis']);
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'tanggal_penerimaan' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0'],
        ]);

        $receivedByDetailId = collect($validated['items'] ?? [])
            ->mapWithKeys(static fn (array $item, int|string $detailId): array => [
                (int) $detailId => (float) ($item['qty'] ?? 0),
            ])
            ->all();

        try {
            $penerimaan = $this->transaksiService->receiveStorePengeluaranFromStore(
                $unit,
                $user,
                $pengeluaran,
                $validated['pelaksana_fisik_id'] ?? null,
                $validated['tanggal_penerimaan'],
                $receivedByDetailId,
                $validated['catatan'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index')
            ->with('success', "Draft penerimaan {$penerimaan->nomor_penerimaan} dari Store berhasil dibuat; stok belum berubah.");
    }

    public function show(Request $request, Penerimaan $penerimaan): View
    {
        Gate::authorize('view', $penerimaan);
        $unit = $this->unit($request);
        abort_if((int) $penerimaan->unit_bisnis_id !== (int) $unit->getKey(), 404);

        $penerimaan->load([
            'supplier:id_supplier,nama,telepon,alamat',
            'pengeluaranStore:id,nomor_pengeluaran,tanggal_pengeluaran',
            'pelaksanaFisik:id,name',
            'pencatat:id,name',
            'postedBy:id,name',
            'details.barang:id,kode,nama,satuan_id',
            'details.barang.satuan:id_satuan,nama',
            'details.satuan:id_satuan,nama',
        ]);

        return view('unit-bisnis.admin-gudang-umum.transaksi.penerimaan.show', [
            'unit' => $unit,
            'penerimaan' => $penerimaan,
        ]);
    }

    public function post(Request $request, Penerimaan $penerimaan): RedirectResponse
    {
        Gate::authorize('post', $penerimaan);
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $posted = $this->transaksiService->postDraftPenerimaan($unit, $user, $penerimaan);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index')
            ->with('success', "Penerimaan {$posted->nomor_penerimaan} berhasil diposting ke stok dan HPP.");
    }

    private function unit(Request $request)
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
