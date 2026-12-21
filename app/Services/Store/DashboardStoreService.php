<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\Pembelian;
use App\Models\Penerimaan;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

final class DashboardStoreService
{
    public function __construct(
        private readonly StokService $stokService,
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function getDashboardData(): array
    {
        $todayStart = today();
        $tomorrowStart = $todayStart->copy()->addDay();

        $summary = Cache::remember('dashboard_store_summary', 30, function () use ($todayStart, $tomorrowStart): array {
            $barangStore = Barang::query()
                ->where('is_aktif', true)
                ->where('minimum_stok', '>', 0)
                ->get(['id', 'minimum_stok']);

            $totals = $this->stokService->totals($barangStore->modelKeys(), 'store');
            $levelStok = $barangStore->map(fn (Barang $barang): array => [
                'id' => (int) $barang->id,
                'minimum_stok' => (int) $barang->minimum_stok,
                'stok_aktual' => max(
                    0,
                    (int) ($totals['awal'][$barang->id] ?? 0)
                        + (int) ($totals['masuk'][$barang->id] ?? 0)
                        - (int) ($totals['keluar'][$barang->id] ?? 0),
                ),
            ]);

            $barangKritis = $levelStok
                ->filter(fn (array $level): bool => $level['stok_aktual'] <= $level['minimum_stok'])
                ->sort(fn (array $first, array $second): int => ($first['stok_aktual'] <=> $second['stok_aktual'])
                    ?: ($second['minimum_stok'] <=> $first['minimum_stok']))
                ->values();

            return [
                'jumlahStokKritis' => $barangKritis->count(),
                'kritisLevels' => $barangKritis->take(5)->all(),
                'jumlahPermintaanBelumDiproses' => Pembelian::query()
                    ->where('tujuan_type', 'internal_store')
                    ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
                    ->whereDoesntHave('transferStok')
                    ->count(),
                'jumlahPemindahanBerjalan' => TransferStok::query()
                    ->where('status', 'DIKIRIM')
                    ->count(),
                'totalPenerimaanHariIni' => Penerimaan::query()
                    ->whereDate('tanggal_penerimaan', $todayStart->toDateString())
                    ->count(),
                'totalPemindahanHariIni' => TransferStok::query()
                    ->where('dikirim_at', '>=', $todayStart)
                    ->where('dikirim_at', '<', $tomorrowStart)
                    ->count(),
            ];
        });

        $barangKritisTerpilih = collect($summary['kritisLevels']);
        $stockLevelsById = $barangKritisTerpilih->keyBy('id');
        $hppByBarang = $this->storeHppByBarangId($barangKritisTerpilih->pluck('id'));
        $stokKritis = $barangKritisTerpilih->isEmpty()
            ? collect()
            : Barang::query()
                ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
                ->whereKey($barangKritisTerpilih->pluck('id'))
                ->get(['id', 'kode', 'nama', 'minimum_stok', 'harga_satuan', 'kategori_id', 'satuan_id'])
                ->map(function (Barang $barang) use ($stockLevelsById, $hppByBarang): Barang {
                    $level = $stockLevelsById->get($barang->id);
                    $stokAktual = (int) $level['stok_aktual'];
                    $hargaPerUnit = (float) ($hppByBarang[$barang->id] ?? 0);
                    if ($hargaPerUnit <= 0) {
                        $hargaPerUnit = (float) ($barang->harga_satuan ?? 0);
                    }

                    $barang->setAttribute('stok_aktual', $stokAktual);
                    $barang->setAttribute('harga_per_unit', $hargaPerUnit);
                    $barang->setAttribute('total_harga', round($stokAktual * $hargaPerUnit, 2));

                    return $barang;
                })
                ->values();

        return [
            'stokKritis' => $stokKritis,
            'jumlahStokKritis' => $summary['jumlahStokKritis'],
            'permintaanBelumDiproses' => $summary['jumlahPermintaanBelumDiproses'] === 0
                ? collect()
                : Pembelian::query()
                    ->with('unitBisnis:id,nama')
                    ->where('tujuan_type', 'internal_store')
                    ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
                    ->whereDoesntHave('transferStok')
                    ->select(['id', 'nomor_po', 'unit_bisnis_id', 'tanggal', 'approved_at'])
                    ->withCount('details')
                    ->orderByDesc('approved_at')
                    ->limit(5)
                    ->get(),
            'jumlahPermintaanBelumDiproses' => $summary['jumlahPermintaanBelumDiproses'],
            'pemindahanBerjalan' => $summary['jumlahPemindahanBerjalan'] === 0
                ? collect()
                : TransferStok::query()
                    ->where('status', 'DIKIRIM')
                    ->with(['unitTujuan', 'details.barang'])
                    ->orderByDesc('dikirim_at')
                    ->limit(5)
                    ->get(),
            'jumlahPemindahanBerjalan' => $summary['jumlahPemindahanBerjalan'],
            'totalPenerimaanHariIni' => $summary['totalPenerimaanHariIni'],
            'totalPemindahanHariIni' => $summary['totalPemindahanHariIni'],
        ];
    }

    private function storeHppByBarangId(Collection|array $barangIds): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        $storeUnit = ($this->unitResolver ?? app(UnitBisnisContextResolver::class))->resolve(null, 'store');
        if (! $storeUnit instanceof UnitBisnis) {
            return collect();
        }

        return Stok::query()
            ->where('unit_bisnis_id', $storeUnit->id)
            ->whereIn('barang_id', $ids)
            ->where('is_aktif', true)
            ->pluck('hpp_terakhir', 'barang_id');
    }
}
