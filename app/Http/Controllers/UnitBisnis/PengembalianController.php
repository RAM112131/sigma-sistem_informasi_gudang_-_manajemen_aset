<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\FilterTransaksiAdminGURequest;
use App\Models\Pengembalian;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\PengembalianGudangUmumService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PengembalianController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly PengembalianGudangUmumService $pengembalianService,
    ) {}

    public function adminIndex(FilterTransaksiAdminGURequest $request): View
    {
        $unit = $this->unit($request);
        $filters = $request->validated();

        return view('unit-bisnis.admin-gudang-umum.transaksi.pengembalian.index', [
            'unit' => $unit,
            'pengembalians' => $this->pengembalianService->paginate($unit, $filters),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Pengembalian::class);
        $unit = $this->unit($request);

        return view('unit-bisnis.admin-gudang-umum.transaksi.pengembalian.create', [
            'unit' => $unit,
            'tanggal' => now()->toDateString(),
            ...$this->pengembalianService->formData($unit),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Pengembalian::class);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unit($request);

        $validated = $request->validate([
            'pengeluaran_asal_id' => [
                'required',
                'integer',
                Rule::exists('pengeluarans', 'id')->where('unit_bisnis_id', $unit->getKey())->where('status', 'posted'),
            ],
            'tanggal_pengembalian' => ['required', 'date'],
            'dikembalikan_oleh_nama' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', Rule::exists('barangs', 'id')],
            'items.*.qty_dikembalikan' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.qty_layak_pakai' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.qty_rusak' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.kondisi' => ['required', 'string', Rule::in(['layak', 'rusak', 'karantina'])],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $pengembalian = $this->pengembalianService->createDraft($unit, $user, $validated);

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengembalian.index')
            ->with('success', "Draft pengembalian {$pengembalian->nomor_pengembalian} berhasil disimpan untuk diperiksa.");
    }

    public function inspect(Request $request, Pengembalian $pengembalian): RedirectResponse
    {
        Gate::authorize('create', Pengembalian::class);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unit($request);
        $inspected = $this->pengembalianService->inspect($unit, $user, $pengembalian);

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengembalian.index')
            ->with('success', "Pengembalian {$inspected->nomor_pengembalian} sudah diperiksa dan menunggu permission khusus untuk posting.");
    }

    public function post(Request $request, Pengembalian $pengembalian): RedirectResponse
    {
        Gate::authorize('post', $pengembalian);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unit($request);
        $posted = $this->pengembalianService->post($unit, $user, $pengembalian);

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengembalian.index')
            ->with('success', "Pengembalian {$posted->nomor_pengembalian} diposting. Hanya barang layak pakai yang menambah stok.");
    }

    private function unit(Request $request): UnitBisnis
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
