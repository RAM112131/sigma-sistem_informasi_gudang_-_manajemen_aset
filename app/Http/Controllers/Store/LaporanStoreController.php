<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LaporanStoreController extends Controller
{
    /**
     * Display the monthly export menu for Store reports.
     */
    public function index(Request $request): View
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
            && in_array($jenisDiminta, ['stok', 'barang_masuk', 'barang_keluar', 'pembelian_tunai_transfer'], true)
                ? $jenisDiminta
                : null;
        $tanggalDiminta = $request->query('tanggal');
        $tanggalAktif = is_scalar($tanggalDiminta) && filter_var($tanggalDiminta, FILTER_VALIDATE_INT) !== false
            ? (int) $tanggalDiminta
            : null;
        $hanyaPerluRestock = $request->boolean('hanya_perlu_restock');

        return view('store.laporan.index', compact('periode', 'jenisAktif', 'tanggalAktif', 'hanyaPerluRestock'));
    }
}
