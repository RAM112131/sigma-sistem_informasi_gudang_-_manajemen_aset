<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StoreKwhRequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StorePenerimaanHarianRequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StorePengeluaranHarianRequest;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\TransferStok;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\LembarKerjaHarianService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

final class LembarKerjaController extends Controller
{
    public function __construct(
        private readonly LembarKerjaHarianService $lembarKerjaService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $tanggal = $request->string('tanggal')->toString() ?: now()->toDateString();

        return view('unit-bisnis.admin-gudang-umum.lembar-kerja.index', $this->lembarKerjaService->getWorkspaceData($unit, $tanggal));
    }

    public function storePenerimaan(StorePenerimaanHarianRequest $request): RedirectResponse
    {
        Gate::authorize('create', [Penerimaan::class, 'unit_bisnis']);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $header = $this->lembarKerjaService->recordPenerimaanHarian($unit, $user, $request->validated());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => $request->validated('tanggal_penerimaan')])
            ->with('success', "Penerimaan {$header->nomor_penerimaan} ({$header->status}) berhasil dicatat.");
    }

    public function receiveStorePengeluaran(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        Gate::authorize('create', [Penerimaan::class, 'unit_bisnis']);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'pelaksana_fisik_id' => ['nullable', 'integer', 'exists:users,id'],
            'tanggal_penerimaan' => ['nullable', 'date'],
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
            $header = $this->lembarKerjaService->receiveStorePengeluaranFromStore(
                $unit,
                $user,
                $pengeluaran,
                $validated['pelaksana_fisik_id'] ?? null,
                $validated['tanggal_penerimaan'] ?? null,
                $receivedByDetailId,
                $validated['catatan'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan'])
            ->with('success', "Pengeluaran Store {$pengeluaran->nomor_pengeluaran} diterima sebagai {$header->nomor_penerimaan} menggunakan HPP snapshot Store.");
    }

    public function receiveTransfer(Request $request, TransferStok $transferStok): RedirectResponse
    {
        Gate::authorize('receive', $transferStok);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $header = $this->lembarKerjaService->receiveTransferFromStore(
                $unit,
                $user,
                $transferStok,
                $request->integer('pelaksana_fisik_id') ?: null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index')
            ->with('success', "Transfer {$transferStok->nomor_sj} diterima sebagai {$header->nomor_penerimaan} menggunakan HPP snapshot Store.");
    }

    public function storePengeluaran(StorePengeluaranHarianRequest $request): RedirectResponse
    {
        Gate::authorize('create', Pengeluaran::class);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $header = $this->lembarKerjaService->recordPengeluaranHarian($unit, $user, $request->validated());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => $request->validated('tanggal_pengeluaran')])
            ->with('success', "Pengeluaran {$header->nomor_pengeluaran} ({$header->status}) berhasil dicatat.");
    }

    public function storeKwh(StoreKwhRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $this->lembarKerjaService->recordKwh($unit, $user, $request->validated());

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tanggal' => $request->validated('tanggal_catat')])
            ->with('success', 'Catatan KWH harian berhasil disimpan.');
    }

    public function postPenerimaan(Request $request, Penerimaan $penerimaan): RedirectResponse
    {
        Gate::authorize('post', $penerimaan);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        try {
            $posted = $this->lembarKerjaService->postDraftPenerimaan($unit, $user, $penerimaan);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan'])
            ->with('success', "Draft penerimaan {$posted->nomor_penerimaan} berhasil diposting ke stok & HPP.");
    }

    public function reconcilePengeluaran(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        Gate::authorize('post', $pengeluaran);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.qty' => ['nullable', 'numeric', 'gt:0'],
            'items.*.divisi_peminta_id' => ['nullable', 'integer'],
            'items.*.kategori_penggunaan' => ['nullable', 'string'],
        ]);

        try {
            $posted = $this->lembarKerjaService->reconcileAndPostPengeluaran(
                $unit,
                $user,
                $pengeluaran,
                $validated['items'] ?? [],
                $validated['catatan'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'pengeluaran'])
            ->with('success', "Pengeluaran {$posted->nomor_pengeluaran} berhasil direkonsiliasi & diposting.");
    }

    public function rejectPengeluaran(Request $request, Pengeluaran $pengeluaran): RedirectResponse
    {
        Gate::authorize('post', $pengeluaran);

        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $rejected = $this->lembarKerjaService->rejectPengeluaranDraft($unit, $user, $pengeluaran, $validated['alasan']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'pengeluaran'])
            ->with('success', "Catatan {$rejected->nomor_pengeluaran} telah ditolak/dibatalkan.");
    }
}
