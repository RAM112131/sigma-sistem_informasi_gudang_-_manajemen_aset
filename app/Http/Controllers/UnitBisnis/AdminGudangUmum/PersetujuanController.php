<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\MutasiStok;
use App\Models\Pengembalian;
use App\Models\StokOpname;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PersetujuanController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        $unitId = (int) $unit->getKey();

        $pendingOpnames = StokOpname::query()
            ->with(['dibuatOleh:id,name'])
            ->withCount('details')
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'diajukan')
            ->orderByDesc('diajukan_at')
            ->orderByDesc('id')
            ->get();

        $pendingReturns = Pengembalian::query()
            ->with(['pengeluaranAsal:id,nomor_pengeluaran', 'pencatat:id,name'])
            ->withCount('details')
            ->where('unit_bisnis_id', $unitId)
            ->whereIn('status', ['draft', 'diperiksa'])
            ->orderByDesc('tanggal_pengembalian')
            ->orderByDesc('id')
            ->get();

        $recentReversals = MutasiStok::query()
            ->with(['barang:id,kode,nama', 'creator:id,name'])
            ->where('unit_bisnis_id', $unitId)
            ->where('jenis_mutasi', MutasiStok::JENIS_REVERSAL)
            ->whereNotNull('reversal_of_id')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('unit-bisnis.admin-gudang-umum.persetujuan.index', [
            'unit' => $unit,
            'pendingOpnames' => $pendingOpnames,
            'pendingReturns' => $pendingReturns,
            'recentReversals' => $recentReversals,
        ]);
    }
}
