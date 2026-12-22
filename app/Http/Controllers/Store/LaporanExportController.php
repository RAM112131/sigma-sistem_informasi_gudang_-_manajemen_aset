<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Exports\BarangKeluarExport;
use App\Exports\BarangMasukExport;
use App\Exports\PembelianTunaiTransferExport;
use App\Exports\StokExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\LaporanExportRequest;
use App\Http\Requests\Store\LaporanPreviewRequest;
use App\Models\User;
use App\Services\Laporan\LaporanPreviewService;
use App\Services\Laporan\LaporanQueryService;
use App\Services\Shared\UnitBisnisContextResolver;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class LaporanExportController extends Controller
{
    private const JENIS_LAPORAN = [
        'stok',
        'barang_masuk',
        'barang_keluar',
        'pembelian_tunai_transfer',
    ];

    public function preview(
        LaporanPreviewRequest $request,
        string $jenis,
        LaporanPreviewService $previewService,
        LaporanQueryService $queryService,
        UnitBisnisContextResolver $unitResolver,
    ): View|RedirectResponse {
        abort_unless(in_array($jenis, self::JENIS_LAPORAN, true), 404);

        $data = $request->validated();
        if (! $request->ajax()) {
            return redirect()->route('store.laporan.index', [
                'periode' => $data['periode'],
                'jenis' => $jenis,
                'tanggal' => (int) $data['tanggal'],
                'hanya_perlu_restock' => $request->boolean('hanya_perlu_restock') ? 1 : null,
            ]);
        }

        $user = $request->user();
        $gudang = $unitResolver->resolve($user instanceof User ? $user : null, 'store');
        abort_if($gudang === null, 404, 'Unit Store tidak ditemukan.');

        $preview = $previewService->preview(
            $jenis,
            $data['periode'],
            (int) $data['tanggal'],
            $request->boolean('hanya_perlu_restock'),
            $queryService,
            (int) $gudang->id,
        );
        $jumlahHari = $jenis === 'stok'
            ? $queryService->jumlahHariTersediaDalamPeriode($data['periode'])
            : Carbon::parse($data['periode'].'-01')->daysInMonth;

        return view('store.laporan._preview', [
            ...$preview,
            'jenis' => $jenis,
            'periode' => $data['periode'],
            'tanggal' => (int) $data['tanggal'],
            'jumlahHari' => $jumlahHari,
            'hanyaPerluRestock' => $request->boolean('hanya_perlu_restock'),
            'namaFile' => sprintf('laporan-%s-%s.xlsx', $jenis, $data['periode']),
            'gudang' => $gudang,
        ]);
    }

    public function export(
        LaporanExportRequest $request,
        string $jenis,
        UnitBisnisContextResolver $unitResolver,
    ): BinaryFileResponse {
        abort_unless(in_array($jenis, self::JENIS_LAPORAN, true), 404);

        $data = $request->validated();
        $periode = $data['periode'];
        $user = $request->user();
        $storeUnit = $unitResolver->resolve($user instanceof User ? $user : null, 'store');
        $unitBisnisId = $storeUnit?->id;
        $export = match ($jenis) {
            'stok' => new StokExport(
                $periode,
                $request->boolean('hanya_perlu_restock'),
                $unitBisnisId,
            ),
            'barang_masuk' => new BarangMasukExport($periode, $unitBisnisId),
            'barang_keluar' => new BarangKeluarExport($periode, $unitBisnisId),
            'pembelian_tunai_transfer' => new PembelianTunaiTransferExport($periode, $unitBisnisId),
        };

        $namaFile = sprintf('laporan-%s-%s.xlsx', $jenis, $periode);

        return Excel::download($export, $namaFile);
    }
}
