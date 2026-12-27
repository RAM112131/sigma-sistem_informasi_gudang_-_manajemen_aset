<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\UnitBisnis;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DashboardStoreService
{
    public function __construct(
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function getDashboardData(?int $unitBisnisId = null): array
    {
        $todayStart = today();
        $storeUnit = $this->resolveStoreUnit($unitBisnisId);
        $cacheKey = $storeUnit instanceof UnitBisnis
            ? "dashboard_store_summary:{$storeUnit->id}"
            : 'dashboard_store_summary:none';

        $summary = Cache::remember($cacheKey, 30, function () use ($todayStart, $storeUnit): array {
            if (! $storeUnit instanceof UnitBisnis) {
                return $this->emptySummary();
            }

            $roundedQtySql = 'CASE WHEN COALESCE(stoks.qty, 0) <= 0 THEN 0 ELSE ROUND(stoks.qty, 0) END';
            $roundedMinSql = 'ROUND(COALESCE(stoks.minimum_stok, 0), 0)';

            $aggregate = DB::table('stoks')
                ->join('barangs', 'barangs.id', '=', 'stoks.barang_id')
                ->where('stoks.unit_bisnis_id', $storeUnit->id)
                ->where('stoks.is_aktif', true)
                ->where('barangs.is_aktif', true)
                ->whereNull('barangs.deleted_at')
                ->selectRaw('COUNT(*) AS total_item_stok')
                ->selectRaw('COALESCE(SUM(COALESCE(stoks.nilai_persediaan, 0)), 0) AS total_harga_stok')
                ->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$roundedMinSql} > 0 AND {$roundedQtySql} <= {$roundedMinSql} THEN 1 ELSE 0 END), 0) AS jumlah_stok_kritis",
                )
                ->first();

            $kritisLevels = ((int) ($aggregate->jumlah_stok_kritis ?? 0)) === 0
                ? []
                : DB::table('stoks')
                    ->join('barangs', 'barangs.id', '=', 'stoks.barang_id')
                    ->where('stoks.unit_bisnis_id', $storeUnit->id)
                    ->where('stoks.is_aktif', true)
                    ->where('barangs.is_aktif', true)
                    ->whereNull('barangs.deleted_at')
                    ->whereRaw("{$roundedMinSql} > 0 AND {$roundedQtySql} <= {$roundedMinSql}")
                    ->selectRaw("barangs.id AS id, {$roundedMinSql} AS minimum_stok, {$roundedQtySql} AS stok_aktual, COALESCE(stoks.hpp_terakhir, 0) AS hpp_terakhir")
                    ->orderByRaw("{$roundedQtySql} ASC, {$roundedMinSql} DESC")
                    ->limit(5)
                    ->get()
                    ->map(static fn (object $row): array => [
                        'id' => (int) $row->id,
                        'minimum_stok' => (int) $row->minimum_stok,
                        'stok_aktual' => max(0, (int) $row->stok_aktual),
                        'hpp_terakhir' => (float) $row->hpp_terakhir,
                    ])
                    ->all();

            return [
                'jumlahStokKritis' => (int) ($aggregate->jumlah_stok_kritis ?? 0),
                'kritisLevels' => $kritisLevels,
                'totalItemStok' => (int) ($aggregate->total_item_stok ?? 0),
                'totalHargaStok' => round((float) ($aggregate->total_harga_stok ?? 0), 2),
                'totalPenerimaanHariIni' => Penerimaan::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('status', 'posted')
                    ->whereDate('tanggal_penerimaan', $todayStart->toDateString())
                    ->count(),
                'totalPengeluaranHariIni' => Pengeluaran::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('status', 'posted')
                    ->whereDate('tanggal_pengeluaran', $todayStart->toDateString())
                    ->count(),
            ];
        });

        if (! $storeUnit instanceof UnitBisnis) {
            return [
                ...$this->emptySummary(),
                'stokKritis' => collect(),
                'pengeluaranTerbaru' => collect(),
            ];
        }

        $barangKritisTerpilih = collect($summary['kritisLevels']);
        $barangsById = $barangKritisTerpilih->isEmpty()
            ? collect()
            : Barang::query()
                ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
                ->whereKey($barangKritisTerpilih->pluck('id'))
                ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id'])
                ->keyBy('id');

        $stokKritis = $barangKritisTerpilih
            ->map(static function (array $level) use ($barangsById): ?Barang {
                $barang = $barangsById->get((int) $level['id']);
                if (! $barang instanceof Barang) {
                    return null;
                }

                $stokAktual = (int) $level['stok_aktual'];
                $hargaPerUnit = (float) ($level['hpp_terakhir'] ?? 0);
                $totalHarga = $hargaPerUnit > 0 ? round($stokAktual * $hargaPerUnit, 2) : 0.0;

                $barang->setAttribute('stok_aktual', $stokAktual);
                $barang->setAttribute('minimum_stok', (int) $level['minimum_stok']);
                $barang->setAttribute('harga_per_unit', $hargaPerUnit);
                $barang->setAttribute('total_harga', $totalHarga);

                return $barang;
            })
            ->filter()
            ->values();

        $pengeluaranTerbaru = Pengeluaran::query()
            ->where('unit_bisnis_id', $storeUnit->id)
            ->where('status', 'posted')
            ->with([
                'unitTujuan:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
                'details.divisiPeminta:id_divisi_peminta,nama',
            ])
            ->withCount('details')
            ->withSum('details', 'nilai_pengeluaran')
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->each(static function (Pengeluaran $pengeluaran): void {
                $pengeluaran->setAttribute('penerima_label', $pengeluaran->penerimaLabel());
                $pengeluaran->setAttribute('petugas_label', $pengeluaran->petugasLabel());
            });

        return [
            'stokKritis' => $stokKritis,
            'jumlahStokKritis' => $summary['jumlahStokKritis'],
            'totalItemStok' => $summary['totalItemStok'],
            'totalHargaStok' => $summary['totalHargaStok'],
            'totalPenerimaanHariIni' => $summary['totalPenerimaanHariIni'],
            'totalPengeluaranHariIni' => $summary['totalPengeluaranHariIni'],
            'pengeluaranTerbaru' => $pengeluaranTerbaru,
        ];
    }

    /**
     * @return array{
     *     jumlahStokKritis:int,
     *     kritisLevels:array<int, array{id:int, minimum_stok:int, stok_aktual:int, hpp_terakhir:float}>,
     *     totalItemStok:int,
     *     totalHargaStok:float,
     *     totalPenerimaanHariIni:int,
     *     totalPengeluaranHariIni:int
     * }
     */
    private function emptySummary(): array
    {
        return [
            'jumlahStokKritis' => 0,
            'kritisLevels' => [],
            'totalItemStok' => 0,
            'totalHargaStok' => 0.0,
            'totalPenerimaanHariIni' => 0,
            'totalPengeluaranHariIni' => 0,
        ];
    }

    private function resolveStoreUnit(?int $unitBisnisId = null): ?UnitBisnis
    {
        if ($unitBisnisId === null) {
            return null;
        }

        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))
            ->resolve(null, 'store', $unitBisnisId);
    }
}
