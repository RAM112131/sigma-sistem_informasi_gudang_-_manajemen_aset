<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Support\Facades\Cache;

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

            $stokRows = Stok::query()
                ->with(['barang:id,is_aktif'])
                ->where('unit_bisnis_id', $storeUnit->id)
                ->where('is_aktif', true)
                ->whereHas('barang', static fn ($query) => $query->where('is_aktif', true))
                ->get(['id', 'unit_bisnis_id', 'barang_id', 'qty', 'nilai_persediaan', 'minimum_stok', 'hpp_terakhir']);

            $barangKritis = $stokRows
                ->map(static function (Stok $stok): ?array {
                    $barang = $stok->barang;
                    if (! $barang instanceof Barang) {
                        return null;
                    }

                    $minimum = (float) ($stok->minimum_stok ?? 0);
                    if ($minimum <= 0) {
                        return null;
                    }

                    return [
                        'id' => (int) $barang->id,
                        'minimum_stok' => (int) $minimum,
                        'stok_aktual' => max(0, (int) round((float) $stok->qty)),
                        'hpp_terakhir' => (float) ($stok->hpp_terakhir ?? 0),
                    ];
                })
                ->filter()
                ->filter(static fn (array $level): bool => $level['stok_aktual'] <= $level['minimum_stok'])
                ->sort(static fn (array $first, array $second): int => ($first['stok_aktual'] <=> $second['stok_aktual'])
                    ?: ($second['minimum_stok'] <=> $first['minimum_stok']))
                ->values();

            return [
                'jumlahStokKritis' => $barangKritis->count(),
                'kritisLevels' => $barangKritis->take(5)->all(),
                'totalItemStok' => $stokRows->count(),
                'totalHargaStok' => round(
                    (float) $stokRows->sum(static fn (Stok $stok): float => (float) ($stok->nilai_persediaan ?? 0)),
                    2,
                ),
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
                $pengeluaran->setAttribute('pelaksana_label', $pengeluaran->pelaksanaLabel());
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
