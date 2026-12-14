<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Pembelian;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class RecordingMonitoringService
{
    /**
     * Monitoring dashboard data for Recording GU (strictly qty/status only, no Rupiah/HPP).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(UnitBisnis $unit): array
    {
        $totalItems = Stok::query()->where('unit_bisnis_id', $unit->id)->count();
        $lowStockCount = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereColumn('qty', '<=', 'minimum_stok')
            ->where('minimum_stok', '>', 0)
            ->count();

        $recentPos = Pembelian::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('tujuan_type', 'internal_store')
            ->withCount('details')
            ->latest('tanggal')
            ->latest('id')
            ->limit(8)
            ->get();

        $incomingTransfers = TransferStok::query()
            ->with(['unitAsal:id,nama', 'pembelian:id,nomor_po'])
            ->withCount('details')
            ->where('unit_tujuan_id', $unit->id)
            ->latest('tanggal')
            ->limit(8)
            ->get();

        return [
            'unit' => $unit,
            'totalItems' => $totalItems,
            'lowStockCount' => $lowStockCount,
            'recentPos' => $recentPos,
            'incomingTransfers' => $incomingTransfers,
        ];
    }

    public function getPenerimaanMonitoring(UnitBisnis $unit): LengthAwarePaginator
    {
        return Penerimaan::query()
            ->with([
                'details:id,penerimaan_id,barang_id,qty_real,satuan_id',
                'details.barang:id,kode,nama',
                'details.satuan:id,nama',
                'supplier:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->latest('tanggal_penerimaan')
            ->latest('id')
            ->paginate(15);
    }

    public function getPengeluaranMonitoring(UnitBisnis $unit): LengthAwarePaginator
    {
        return Pengeluaran::query()
            ->with([
                'details:id,pengeluaran_id,barang_id,qty,satuan_id,divisi_peminta_id,kategori_penggunaan',
                'details.barang:id,kode,nama',
                'details.satuan:id,nama',
                'details.divisiPeminta:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->paginate(15);
    }
}
