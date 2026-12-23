<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Laporan\LaporanQueryService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LaporanStoreController extends Controller
{
    private const array JENIS_LAPORAN = ['persediaan', 'penerimaan', 'pengeluaran'];

    public function index(Request $request, LaporanQueryService $queryService): View
    {
        $periodeDefault = now()->format('Y-m');
        $periodeDiminta = $request->query('periode');
        $periode = is_string($periodeDiminta)
            && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periodeDiminta) === 1
            && $periodeDiminta <= $periodeDefault
                ? $periodeDiminta
                : $periodeDefault;
        $jenisDiminta = $request->query('jenis');
        $jenisAktif = is_string($jenisDiminta)
            && in_array($jenisDiminta, self::JENIS_LAPORAN, true)
                ? $jenisDiminta
                : 'persediaan';
        $jumlahHari = $queryService->jumlahHariTersediaDalamPeriode($periode);
        $tanggalDefault = $periode === $periodeDefault ? min(now()->day, $jumlahHari) : 1;
        $tanggalDiminta = $request->query('tanggal');
        $tanggalAktif = $tanggalDefault;
        if (
            is_scalar($tanggalDiminta)
            && filter_var($tanggalDiminta, FILTER_VALIDATE_INT) !== false
            && (int) $tanggalDiminta >= 1
            && (int) $tanggalDiminta <= $jumlahHari
        ) {
            $tanggalAktif = (int) $tanggalDiminta;
        }
        $hanyaPerluRestock = $jenisAktif === 'persediaan' && $request->boolean('hanya_perlu_restock');
        $canExport = PermissionAccess::allows($request->user(), 'store_laporan.export');
        $menuLaporan = [
            ['jenis' => 'penerimaan', 'nama' => 'Penerimaan'],
            ['jenis' => 'pengeluaran', 'nama' => 'Pengeluaran'],
            ['jenis' => 'persediaan', 'nama' => 'Persediaan'],
        ];

        return view('store.laporan.index', compact(
            'periode',
            'jenisAktif',
            'tanggalAktif',
            'hanyaPerluRestock',
            'canExport',
            'menuLaporan',
        ));
    }
}
