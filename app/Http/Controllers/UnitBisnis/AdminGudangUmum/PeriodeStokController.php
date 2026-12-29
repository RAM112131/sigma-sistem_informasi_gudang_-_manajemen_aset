<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\PeriodeStok;
use App\Models\StokOpname;
use App\Services\AdminGu\Reports\ReportCache;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\PeriodeStokService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PeriodeStokController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly PeriodeStokService $periodeStokService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $periodes = PeriodeStok::query()
            ->with(['pembuka:id,name', 'penutup:id,name'])
            ->where('unit_bisnis_id', $unit->id)
            ->latest('tanggal_mulai')
            ->paginate(15);

        $pendingReceipts = Penerimaan::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'draft')
            ->count();

        $pendingIssues = Pengeluaran::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('status', ['draft', 'menunggu_rekonsiliasi'])
            ->count();

        $pendingOpnames = StokOpname::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'diajukan')
            ->count();

        $pendingReturns = Pengembalian::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('status', ['draft', 'diperiksa'])
            ->count();

        return view('unit-bisnis.admin-gudang-umum.periode.index', [
            'unit' => $unit,
            'periodes' => $periodes,
            'pendingReceipts' => $pendingReceipts,
            'pendingIssues' => $pendingIssues,
            'pendingOpnames' => $pendingOpnames,
            'pendingReturns' => $pendingReturns,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'kode_periode' => [
                'required',
                'string',
                'max:20',
                Rule::unique('periode_stoks', 'kode_periode')->where('unit_bisnis_id', $unit->id),
            ],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
        ], [
            'kode_periode.max' => 'Kode periode maksimal 20 karakter.',
            'kode_periode.unique' => 'Kode periode sudah terdaftar untuk unit bisnis ini.',
        ]);

        PeriodeStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'kode_periode' => trim((string) $validated['kode_periode']),
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'status' => 'terbuka',
            'dibuka_oleh' => $user->id,
        ]);

        return redirect()
            ->route('unit-bisnis.admin-gu.periode.index')
            ->with('success', "Periode {$validated['kode_periode']} berhasil dibuka.");
    }

    public function close(Request $request, PeriodeStok $periode): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null || (int) $periode->unit_bisnis_id !== (int) $unit->id, 403);

        if ($periode->status === 'ditutup') {
            return back()->with('error', 'Periode ini sudah ditutup.');
        }

        $pendingReceipts = Penerimaan::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereBetween('tanggal_penerimaan', [$periode->tanggal_mulai, $periode->tanggal_selesai])
            ->where('status', 'draft')
            ->count();

        $pendingIssues = Pengeluaran::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereBetween('tanggal_pengeluaran', [$periode->tanggal_mulai, $periode->tanggal_selesai])
            ->whereIn('status', ['draft', 'menunggu_rekonsiliasi'])
            ->count();

        $pendingOpnames = StokOpname::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereBetween('tanggal_opname', [
                $periode->tanggal_mulai->toDateString().' 00:00:00',
                $periode->tanggal_selesai->toDateString().' 23:59:59',
            ])
            ->where('status', 'diajukan')
            ->count();

        $pendingReturns = Pengembalian::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereBetween('tanggal_pengembalian', [
                $periode->tanggal_mulai->toDateString().' 00:00:00',
                $periode->tanggal_selesai->toDateString().' 23:59:59',
            ])
            ->whereIn('status', ['draft', 'diperiksa'])
            ->count();

        $pendingCount = $pendingReceipts + $pendingIssues + $pendingOpnames + $pendingReturns;

        if ($pendingCount > 0) {
            $parts = array_filter([
                $pendingReceipts > 0 ? "{$pendingReceipts} draft penerimaan" : null,
                $pendingIssues > 0 ? "{$pendingIssues} pengeluaran draft/menunggu rekonsiliasi" : null,
                $pendingOpnames > 0 ? "{$pendingOpnames} pengajuan stok opname" : null,
                $pendingReturns > 0 ? "{$pendingReturns} pengembalian draft/diperiksa" : null,
            ]);

            return back()->with('error', 'Masih ada '.implode(', ', $parts).' dalam rentang periode ini. Selesaikan sebelum menutup periode.');
        }

        $snapshotCount = $this->periodeStokService->closeWithSnapshot($unit, $user, $periode);

        return redirect()
            ->route('unit-bisnis.admin-gu.periode.index')
            ->with('success', "Periode {$periode->kode_periode} berhasil ditutup dengan snapshot {$snapshotCount} barang pada saldo_stok_periode.");
    }

    public function reopen(Request $request, PeriodeStok $periode): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null || (int) $periode->unit_bisnis_id !== (int) $unit->id, 403);

        $validated = $request->validate([
            'alasan_buka_kembali' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $periode->update([
            'status' => 'terbuka',
            'alasan_buka_kembali' => trim((string) $validated['alasan_buka_kembali']),
        ]);

        app(ReportCache::class)->forgetForUnit((int) $unit->id);

        return redirect()
            ->route('unit-bisnis.admin-gu.periode.index')
            ->with('success', "Periode {$periode->kode_periode} dibuka kembali dengan alasan tercatat.");
    }
}
