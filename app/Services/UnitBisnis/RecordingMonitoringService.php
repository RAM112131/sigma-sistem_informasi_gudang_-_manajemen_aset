<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class RecordingMonitoringService
{
    public function getDashboardData(UnitBisnis $unit): array
    {
        $totalItems = Stok::query()->where('unit_bisnis_id', $unit->id)->count();
        $lowStockCount = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereColumn('qty', '<=', 'minimum_stok')
            ->where('minimum_stok', '>', 0)
            ->count();

        $incomingStorePengeluarans = Pengeluaran::query()
            ->with(['unitBisnis:id,nama'])
            ->withCount('details')
            ->where('unit_tujuan_id', $unit->id)
            ->where('jenis_penerima', 'unit_bisnis')
            ->where('status', 'posted')
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->limit(8)
            ->get();

        $incomingStorePengeluaranCount = Pengeluaran::query()
            ->where('unit_tujuan_id', $unit->id)
            ->where('jenis_penerima', 'unit_bisnis')
            ->where('status', 'posted')
            ->count();

        return [
            'unit' => $unit,
            'totalItems' => $totalItems,
            'lowStockCount' => $lowStockCount,
            'incomingStorePengeluarans' => $incomingStorePengeluarans,
            'incomingStorePengeluaranCount' => $incomingStorePengeluaranCount,
        ];
    }

    public function getPenerimaanMonitoring(UnitBisnis $unit): LengthAwarePaginator
    {
        return Penerimaan::query()
            ->with([
                'details:id,penerimaan_id,barang_id,qty_real,satuan_id',
                'details.barang:id,kode,nama',
                'details.satuan:id_satuan,nama',
                'supplier:id_supplier,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->latest('tanggal_penerimaan')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function getPengeluaranMonitoring(
        UnitBisnis $unit,
        ?User $user = null,
        ?string $kategoriPenggunaan = null,
    ): LengthAwarePaginator
    {
        $allowedKategoris = $user?->allowedRecordingKategoriPenggunaan() ?? [];
        $allowedDivisiIds = $user?->allowedRecordingDivisiIds() ?? [];

        return Pengeluaran::query()
            ->with([
                'details' => static function ($query) use ($allowedKategoris, $allowedDivisiIds): void {
                    $query->select(
                        'id',
                        'pengeluaran_id',
                        'barang_id',
                        'qty',
                        'satuan_id',
                        'divisi_peminta_id',
                        'kategori_penggunaan',
                        'keterangan_detail',
                    )
                        ->when(
                            $allowedKategoris !== [],
                            static fn ($details) => $details->whereIn('kategori_penggunaan', $allowedKategoris),
                        )
                        ->when(
                            $allowedDivisiIds !== [],
                            static fn ($details) => $details->whereIn('divisi_peminta_id', $allowedDivisiIds),
                        );
                },
                'details.barang:id,kode,nama',
                'details.satuan:id_satuan,nama',
                'details.divisiPeminta:id_divisi_peminta,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->when(
                $allowedKategoris !== [] || $allowedDivisiIds !== [],
                static function ($query) use ($user, $allowedKategoris, $allowedDivisiIds): void {
                    $query->where(static function ($inner) use ($user, $allowedKategoris, $allowedDivisiIds): void {
                        if ($user !== null) {
                            $inner->where('dicatat_oleh', $user->id)
                                ->orWhere('pelaksana_fisik_id', $user->id);
                        }
                        $inner->orWhereHas('details', static function ($dq) use ($allowedKategoris, $allowedDivisiIds): void {
                            if ($allowedKategoris !== []) {
                                $dq->whereIn('kategori_penggunaan', $allowedKategoris);
                            }
                            if ($allowedDivisiIds !== []) {
                                $dq->whereIn('divisi_peminta_id', $allowedDivisiIds);
                            }
                        });
                    });
                }
            )
            ->when(
                $kategoriPenggunaan !== null,
                static fn ($query) => $query->whereHas(
                    'details',
                    static fn ($details) => $details->where('kategori_penggunaan', $kategoriPenggunaan),
                ),
            )
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
    }

}
