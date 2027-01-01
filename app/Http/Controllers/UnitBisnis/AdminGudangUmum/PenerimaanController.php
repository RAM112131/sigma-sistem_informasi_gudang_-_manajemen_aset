<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\FilterTransaksiAdminGURequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StorePenerimaanHarianRequest;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\UnitBisnis;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\TransaksiAdminGudangUmumQueryService;
use App\Services\UnitBisnis\TransaksiGudangUmumService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $canCreate = Gate::forUser($request->user())->allows('create', [Penerimaan::class, 'unit_bisnis']);
        $rawTab = (string) ($filters['tab'] ?? '');
        $defaultSource = (string) old('sumber_penerimaan', '');

        if ($rawTab === 'antrean_store') {
            $activeTab = $canCreate ? 'penerimaan_baru' : 'riwayat';
            $defaultSource = 'store';
        } elseif ($rawTab === 'penerimaan_baru') {
            $activeTab = $canCreate ? 'penerimaan_baru' : 'riwayat';
        } elseif ($rawTab === 'daftar' || $rawTab === 'riwayat') {
            $activeTab = 'riwayat';
        } else {
            $hasHistoryFilter = filled($filters['q'] ?? null)
                || filled($filters['status'] ?? null)
                || filled($filters['sumber'] ?? null)
                || filled($filters['dari'] ?? null)
                || filled($filters['sampai'] ?? null)
                || $request->has('page');
            $activeTab = $canCreate && ! $hasHistoryFilter ? 'penerimaan_baru' : 'riwayat';
        }

        $pengeluarans = $this->queryService->storeQueue($unit);
        $storeQueueCount = $pengeluarans->count();
        $storeUnitName = (string) ($pengeluarans->first()?->unitBisnis?->nama
            ?? UnitBisnis::query()
                ->where('is_aktif', true)
                ->whereRaw("LOWER(nama) LIKE '%store%'")
                ->orderBy('id')
                ->value('nama')
            ?? 'Store');

        if ($defaultSource === '' || $defaultSource === 'supplier') {
            $defaultSource = $storeQueueCount > 0 ? 'store' : 'lainnya';
        }

        $formData = $this->queryService->receiptFormData($unit);

        return view('unit-bisnis.admin-gudang-umum.transaksi.penerimaan.index', [
            'unit' => $unit,
            'activeTab' => $activeTab,
            'defaultSource' => $defaultSource,
            'storeUnitName' => $storeUnitName,
            'canCreate' => $canCreate,
            'tanggal' => now()->toDateString(),
            'nomorPenerimaanPreview' => $this->transaksiService->previewNomorPenerimaan($unit),
            'storeQueueCount' => $storeQueueCount,
            'pengeluarans' => $pengeluarans,
            'penerimaans' => $this->queryService->penerimaanList($unit, $filters),
            'filters' => $filters,
            ...$formData,
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        Gate::authorize('create', [Penerimaan::class, 'unit_bisnis']);
        $this->unit($request);

        return redirect()->route('unit-bisnis.admin-gu.transaksi.penerimaan.index', [
            'tab' => 'penerimaan_baru',
        ]);
    }

    public function store(StorePenerimaanHarianRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validated();
        $validated['status'] = 'posted';
        unset($validated['nomor_penerimaan']);

        try {
            $penerimaan = DB::transaction(function () use ($unit, $user, $validated): Penerimaan {
                $created = $this->transaksiService->recordPenerimaan($unit, $user, $validated);

                if ($created->status === 'draft') {
                    return $this->transaksiService->postDraftPenerimaan(
                        $unit,
                        $user,
                        $created,
                        confirmZeroCost: true,
                    );
                }

                return $created;
            });
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat'])
            ->with('success', "Penerimaan {$penerimaan->nomor_penerimaan} berhasil disimpan dan langsung masuk ke stok.");
    }

    public function storeQueue(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', Penerimaan::class);
        $this->unit($request);

        return redirect()->route('unit-bisnis.admin-gu.transaksi.penerimaan.index', [
            'tab' => 'antrean_store',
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
            'items.*.qty_return' => ['nullable', 'numeric', 'min:0'],
            'items.*.tindak_lanjut_return' => ['nullable', 'string', 'in:retur_store,berita_acara'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $itemsInput = $validated['items'] ?? [];

        $receivedByDetailId = collect($itemsInput)
            ->mapWithKeys(static fn (array $item, int|string $detailId): array => [
                (int) $detailId => (float) ($item['qty'] ?? 0),
            ])
            ->all();

        $returnedByDetailId = collect($itemsInput)
            ->mapWithKeys(static fn (array $item, int|string $detailId): array => [
                (int) $detailId => (float) ($item['qty_return'] ?? 0),
            ])
            ->all();

        $notesByDetailId = collect($itemsInput)
            ->filter(static fn (array $item): bool => isset($item['catatan']) && trim((string) $item['catatan']) !== '')
            ->mapWithKeys(static fn (array $item, int|string $detailId): array => [
                (int) $detailId => trim((string) $item['catatan']),
            ])
            ->all();

        $returnDispositionByDetailId = collect($itemsInput)
            ->filter(static fn (array $item): bool => (float) ($item['qty_return'] ?? 0) > 0)
            ->mapWithKeys(static fn (array $item, int|string $detailId): array => [
                (int) $detailId => (string) ($item['tindak_lanjut_return'] ?? 'retur_store'),
            ])
            ->all();

        try {
            $penerimaan = $this->transaksiService->receiveStorePengeluaranFromStore(
                $unit,
                $user,
                $pengeluaran,
                isset($validated['pelaksana_fisik_id']) ? (int) $validated['pelaksana_fisik_id'] : null,
                $validated['tanggal_penerimaan'],
                $receivedByDetailId,
                $validated['catatan'] ?? null,
                $returnedByDetailId,
                $notesByDetailId,
                $returnDispositionByDetailId,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $response = redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat'])
            ->with('success', "Draft penerimaan {$penerimaan->nomor_penerimaan} dari Store berhasil dibuat. Stok belum berubah sampai diposting.");

        $hasZeroCost = $penerimaan->details->contains(
            static fn ($detail): bool => (float) $detail->qty_real > 0 && (float) ($detail->cost ?? 0) <= 0,
        );
        if ($hasZeroCost) {
            $response->with(
                'warning',
                'Sebagian barang dari Store memiliki HPP Rp 0. Saat Posting nanti, isi harga acuan atau konfirmasi barang bonus/gratis.',
            );
        }

        return $response;
    }

    public function destroy(Request $request, Penerimaan $penerimaan): RedirectResponse
    {
        Gate::authorize('delete', $penerimaan);
        $unit = $this->unit($request);

        try {
            $this->transaksiService->deleteDraftPenerimaan($unit, $penerimaan);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index')
            ->with('success', "Draft penerimaan {$penerimaan->nomor_penerimaan} berhasil dihapus.");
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

        $validated = $request->validate([
            'override_costs' => ['nullable', 'array'],
            'override_costs.*' => ['nullable', 'numeric', 'min:0'],
            'confirm_zero_cost' => ['nullable', 'boolean'],
        ]);

        $overrideCosts = collect($validated['override_costs'] ?? [])
            ->filter(static fn (mixed $value): bool => $value !== null && $value !== '')
            ->mapWithKeys(static fn (mixed $value, int|string $detailId): array => [
                (int) $detailId => (float) $value,
            ])
            ->all();

        $confirmZeroCost = $request->boolean('confirm_zero_cost');

        try {
            $posted = $this->transaksiService->postDraftPenerimaan(
                $unit,
                $user,
                $penerimaan,
                $overrideCosts,
                $confirmZeroCost,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat'])
            ->with('success', "Penerimaan {$posted->nomor_penerimaan} berhasil diposting ke stok dan HPP.");
    }

    private function unit(Request $request)
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
