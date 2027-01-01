<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\FilterTransaksiAdminGURequest;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\StorePengembalianRequest;
use App\Models\Pengembalian;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\PengembalianGudangUmumService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        $canCreate = Gate::forUser($request->user())->allows('create', Pengembalian::class);
        $rawTab = (string) ($filters['tab'] ?? '');

        if ($rawTab === 'pengembalian_baru') {
            $activeTab = $canCreate ? 'pengembalian_baru' : 'riwayat';
        } elseif ($rawTab === 'daftar' || $rawTab === 'riwayat') {
            $activeTab = 'riwayat';
        } else {
            $hasHistoryFilter = filled($filters['q'] ?? null)
                || filled($filters['status'] ?? null)
                || filled($filters['divisi_id'] ?? null)
                || filled($filters['dari'] ?? null)
                || filled($filters['sampai'] ?? null)
                || $request->has('page');
            $activeTab = $canCreate && ! $hasHistoryFilter ? 'pengembalian_baru' : 'riwayat';
        }

        return view('unit-bisnis.admin-gudang-umum.transaksi.pengembalian.index', [
            'unit' => $unit,
            'activeTab' => $activeTab,
            'canCreate' => $canCreate,
            'tanggal' => now()->toDateString(),
            'pengembalians' => $this->pengembalianService->paginate($unit, $filters),
            'filters' => $filters,
            ...$this->pengembalianService->formData($unit),
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        Gate::authorize('create', Pengembalian::class);
        $this->unit($request);

        $params = ['tab' => 'pengembalian_baru'];
        if ($request->filled('pengeluaran_asal_id')) {
            $params['pengeluaran_asal_id'] = (int) $request->input('pengeluaran_asal_id');
        }

        return redirect()->route('unit-bisnis.admin-gu.transaksi.pengembalian.index', $params);
    }

    public function store(StorePengembalianRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unit($request);

        $pengembalian = $this->pengembalianService->createAndPost($unit, $user, $request->validated());

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengembalian.index', ['tab' => 'riwayat'])
            ->with('success', "Pengembalian {$pengembalian->nomor_pengembalian} berhasil disimpan dan diposting. Hanya qty layak pakai yang menambah stok.");
    }

    public function inspect(Request $request, Pengembalian $pengembalian): RedirectResponse
    {
        Gate::authorize('create', Pengembalian::class);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unit($request);
        $inspected = $this->pengembalianService->inspect($unit, $user, $pengembalian);

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.pengembalian.index', ['tab' => 'riwayat'])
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
            ->route('unit-bisnis.admin-gu.transaksi.pengembalian.index', ['tab' => 'riwayat'])
            ->with('success', "Pengembalian {$posted->nomor_pengembalian} diposting. Hanya barang layak pakai yang menambah stok.");
    }

    private function unit(Request $request): UnitBisnis
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
