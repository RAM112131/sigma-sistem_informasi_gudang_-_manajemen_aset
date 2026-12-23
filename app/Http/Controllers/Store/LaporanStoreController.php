<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Laporan\LaporanQueryService;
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
                : null;
        $tanggalDiminta = $request->query('tanggal');
        $tanggalAktif = null;
        if (
            is_scalar($tanggalDiminta)
            && filter_var($tanggalDiminta, FILTER_VALIDATE_INT) !== false
            && (int) $tanggalDiminta >= 1
            && (int) $tanggalDiminta <= $queryService->jumlahHariTersediaDalamPeriode($periode)
        ) {
            $tanggalAktif = (int) $tanggalDiminta;
        }
        $hanyaPerluRestock = $request->boolean('hanya_perlu_restock');

        return view('store.laporan.index', compact('periode', 'jenisAktif', 'tanggalAktif', 'hanyaPerluRestock'));
    }
}
