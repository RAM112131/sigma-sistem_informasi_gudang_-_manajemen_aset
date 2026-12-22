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
use Illuminate\Support\Facades\Cache;

final class DashboardStoreService
{
    public function __construct(
        private readonly StokService $stokService,
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function getDashboardData(?int $unitBisnisId = null): array
    {
        $todayStart = today();
        $tomorrowStart = $todayStart->copy()->addDay();
        $storeUnit = $this->resolveStoreUnit($unitBisnisId);
        $cacheKey = $storeUnit instanceof UnitBisnis
            ? "dashboard_store_summary:{$storeUnit->id}"
            : 'dashboard_store_summary:none';

        $summary = Cache::remember($cacheKey, 30, function () use ($todayStart, $tomorrowStart, $storeUnit): array {
            if (! $storeUnit instanceof UnitBisnis) {
                return [
                    'jumlahStokKritis' => 0,
                    'kritisLevels' => [],
                    'jumlahPermintaanBelumDiproses' => 0,
                    'jumlahPemindahanBerjalan' => 0,
                    'totalPenerimaanHariIni' => 0,
                    'totalPemindahanHariIni' => 0,
                ];
            }

            $stokRows = Stok::query()
                ->with(['barang:id,minimum_stok,is_aktif'])
                ->where('unit_bisnis_id', $storeUnit->id)
                ->where('is_aktif', true)
                ->whereHas('barang', static fn ($query) => $query->where('is_aktif', true))
                ->get(['id', 'unit_bisnis_id', 'barang_id', 'qty', 'minimum_stok', 'hpp_terakhir']);

            $barangKritis = $stokRows
                ->map(static function (Stok $stok): ?array {
                    $barang = $stok->barang;
                    if (! $barang instanceof Barang) {
                        return null;
                    }
                    $minimum = (float) ($stok->minimum_stok ?? $barang->minimum_stok ?? 0);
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
                'jumlahPermintaanBelumDiproses' => Pembelian::query()
                    ->where('tujuan_type', 'internal_store')
                    ->where('tujuan_unit_bisnis_id', $storeUnit->id)
                    ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
                    ->whereDoesntHave('transferStok')
                    ->count(),
                'jumlahPemindahanBerjalan' => TransferStok::query()
                    ->where('unit_asal_id', $storeUnit->id)
                    ->where('status', 'DIKIRIM')
                    ->count(),
                'totalPenerimaanHariIni' => Penerimaan::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->whereDate('tanggal_penerimaan', $todayStart->toDateString())
                    ->count(),
                'totalPemindahanHariIni' => TransferStok::query()
                    ->where('unit_asal_id', $storeUnit->id)
                    ->where('dikirim_at', '>=', $todayStart)
                    ->where('dikirim_at', '<', $tomorrowStart)
                    ->count(),
            ];
        });

        if (! $storeUnit instanceof UnitBisnis) {
            return [
                'stokKritis' => collect(),
                'jumlahStokKritis' => 0,
                'permintaanBelumDiproses' => collect(),
                'jumlahPermintaanBelumDiproses' => 0,
                'pemindahanBerjalan' => collect(),
                'jumlahPemindahanBerjalan' => 0,
                'totalPenerimaanHariIni' => 0,
                'totalPemindahanHariIni' => 0,
            ];
        }

        $barangKritisTerpilih = collect($summary['kritisLevels']);
        $barangsById = $barangKritisTerpilih->isEmpty()
            ? collect()
            : Barang::query()
                ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
                ->whereKey($barangKritisTerpilih->pluck('id'))
                ->get(['id', 'kode', 'nama', 'minimum_stok', 'kategori_id', 'satuan_id'])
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

        return [
            'stokKritis' => $stokKritis,
            'jumlahStokKritis' => $summary['jumlahStokKritis'],
            'permintaanBelumDiproses' => $summary['jumlahPermintaanBelumDiproses'] === 0
                ? collect()
                : Pembelian::query()
                    ->with('unitBisnis:id,nama')
                    ->where('tujuan_type', 'internal_store')
                    ->where('tujuan_unit_bisnis_id', $storeUnit->id)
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
                    ->where('unit_asal_id', $storeUnit->id)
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

    private function resolveStoreUnit(?int $unitBisnisId = null): ?UnitBisnis
    {
        if ($unitBisnisId === null) {
            return null;
        }

        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))
            ->resolve(null, 'store', $unitBisnisId);
    }
}
