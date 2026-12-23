<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Exports\PenerimaanStoreExport;
use App\Exports\PengeluaranStoreExport;
use App\Exports\PersediaanStoreExport;
use App\Exports\SemuaLaporanStoreExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\LaporanExportRequest;
use App\Http\Requests\Store\LaporanPreviewRequest;
use App\Models\User;
use App\Services\Laporan\LaporanPreviewService;
use App\Services\Laporan\LaporanQueryService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class LaporanExportController extends Controller
{
    private const array JENIS_LAPORAN = [
        'persediaan',
        'penerimaan',
        'pengeluaran',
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
        $storeUnit = $unitResolver->resolve($user instanceof User ? $user : null, 'store');
        abort_if($storeUnit === null, 404, 'Unit Store tidak ditemukan.');

        $preview = $previewService->preview(
            $jenis,
            $data['periode'],
            (int) $data['tanggal'],
            $request->boolean('hanya_perlu_restock'),
            $queryService,
            (int) $storeUnit->id,
        );
        $jumlahHari = $queryService->jumlahHariTersediaDalamPeriode($data['periode']);

        return view('store.laporan._preview', [
            ...$preview,
            'jenis' => $jenis,
            'periode' => $data['periode'],
            'tanggal' => (int) $data['tanggal'],
            'jumlahHari' => $jumlahHari,
            'hanyaPerluRestock' => $request->boolean('hanya_perlu_restock'),
            'gudang' => $storeUnit,
        ]);
    }

    public function exportSemua(
        LaporanExportRequest $request,
        UnitBisnisContextResolver $unitResolver,
    ): BinaryFileResponse {
        $data = $request->validated();
        $periode = $data['periode'];
        $user = $request->user();
        $storeUnit = $unitResolver->resolve($user instanceof User ? $user : null, 'store');
        abort_if($storeUnit === null, 404, 'Unit Store tidak ditemukan.');
        $export = new SemuaLaporanStoreExport(
            $periode,
            $request->boolean('hanya_perlu_restock'),
            (int) $storeUnit->id,
        );

        return Excel::download($export, sprintf('laporan-store-%s.xlsx', $periode));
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
        abort_if($storeUnit === null, 404, 'Unit Store tidak ditemukan.');
        $unitBisnisId = (int) $storeUnit->id;
        $export = match ($jenis) {
            'persediaan' => new PersediaanStoreExport(
                $periode,
                $request->boolean('hanya_perlu_restock'),
                $unitBisnisId,
            ),
            'penerimaan' => new PenerimaanStoreExport($periode, $unitBisnisId),
            'pengeluaran' => new PengeluaranStoreExport($periode, $unitBisnisId),
        };

        $namaFile = sprintf('laporan-%s-%s.xlsx', $jenis, $periode);

        return Excel::download($export, $namaFile);
    }
}
