<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\PeriodeStok;
use App\Models\SaldoStokPeriode;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\ReportCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PeriodeStokService
{
    public function __construct(
        private readonly ?ReportCache $reportCache = null,
    ) {}

    public function closeWithSnapshot(UnitBisnis $unit, User $actor, PeriodeStok $periode): int
    {
        $unitId = (int) $unit->getKey();
        $start = Carbon::parse($periode->tanggal_mulai)->toDateString();
        $end = Carbon::parse($periode->tanggal_selesai)->toDateString();

        $snapshotCount = DB::transaction(function () use ($unitId, $actor, $periode, $start, $end): int {
            $locked = PeriodeStok::query()
                ->where('unit_bisnis_id', $unitId)
                ->lockForUpdate()
                ->findOrFail($periode->getKey());

            // Replace any prior snapshot (handles reopen -> close without duplicate NULL lokasi rows)
            SaldoStokPeriode::query()
                ->where('periode_stok_id', $locked->getKey())
                ->delete();

            $activeStocks = DB::table('stoks')
                ->where('unit_bisnis_id', $unitId)
                ->where('is_aktif', true)
                ->get(['barang_id', 'lokasi_id', 'qty', 'hpp_terakhir', 'nilai_persediaan']);

            $historiesInRange = DB::table('hpp_histories')
                ->where('unit_bisnis_id', $unitId)
                ->where('tanggal_efektif', '>=', $start)
                ->where('tanggal_efektif', '<=', $end)
                ->orderBy('tanggal_efektif')
                ->orderBy('id')
                ->get([
                    'barang_id',
                    'qty_awal',
                    'hpp_awal',
                    'nilai_awal',
                    'qty_beli',
                    'nilai_beli',
                    'qty_koreksi',
                    'nilai_koreksi',
                    'qty_keluar',
                    'nilai_keluar',
                    'qty_akhir',
                    'hpp_harian',
                    'nilai_akhir',
                ])
                ->groupBy('barang_id');

            $barangIdsWithoutRangeHistory = $activeStocks
                ->pluck('barang_id')
                ->map(static fn ($id): int => (int) $id)
                ->reject(static fn (int $barangId): bool => $historiesInRange->has($barangId))
                ->values()
                ->all();

            $carryForwardHistories = collect();
            $fallbackMutations = collect();

            if ($barangIdsWithoutRangeHistory !== []) {
                $carryForwardHistories = DB::table('hpp_histories')
                    ->where('unit_bisnis_id', $unitId)
                    ->whereIn('barang_id', $barangIdsWithoutRangeHistory)
                    ->where('tanggal_efektif', '<', $start)
                    ->orderByDesc('tanggal_efektif')
                    ->orderByDesc('id')
                    ->get([
                        'barang_id',
                        'qty_akhir',
                        'hpp_harian',
                        'nilai_akhir',
                    ])
                    ->unique('barang_id')
                    ->keyBy('barang_id');

                $barangIdsWithoutAnyHistory = array_values(array_filter(
                    $barangIdsWithoutRangeHistory,
                    static fn (int $barangId): bool => ! $carryForwardHistories->has($barangId),
                ));

                if ($barangIdsWithoutAnyHistory !== []) {
                    $fallbackMutations = DB::table('mutasi_stoks')
                        ->where('unit_bisnis_id', $unitId)
                        ->whereIn('barang_id', $barangIdsWithoutAnyHistory)
                        ->where('status', 'posted')
                        ->where('tanggal', '<=', $end)
                        ->orderByDesc('tanggal')
                        ->orderByDesc('id')
                        ->get([
                            'barang_id',
                            'saldo_sesudah',
                            'harga_satuan',
                            'saldo_nilai_setelah',
                        ])
                        ->unique('barang_id')
                        ->keyBy('barang_id');
                }
            }

            $now = now();
            $rows = [];
            foreach ($activeStocks as $stock) {
                $barangId = (int) $stock->barang_id;
                $barangHistory = $historiesInRange->get($barangId);

                if ($barangHistory !== null && $barangHistory->isNotEmpty()) {
                    $first = $barangHistory->first();
                    $last = $barangHistory->last();
                    $qtyMasuk = 0.0;
                    $nilaiMasuk = 0.0;
                    $qtyKeluar = 0.0;
                    $nilaiKeluar = 0.0;

                    foreach ($barangHistory as $entry) {
                        $qtyKoreksi = (float) ($entry->qty_koreksi ?? 0);
                        $nilaiKoreksi = (float) ($entry->nilai_koreksi ?? 0);

                        $qtyMasuk += (float) $entry->qty_beli + max(0.0, $qtyKoreksi);
                        $qtyKeluar += (float) $entry->qty_keluar + max(0.0, -$qtyKoreksi);

                        $nilaiMasuk += (float) $entry->nilai_beli + max(0.0, $nilaiKoreksi);
                        $nilaiKeluar += (float) $entry->nilai_keluar + max(0.0, -$nilaiKoreksi);
                    }

                    $rows[] = [
                        'periode_stok_id' => $locked->getKey(),
                        'unit_bisnis_id' => $unitId,
                        'barang_id' => $barangId,
                        'lokasi_id' => $stock->lokasi_id,
                        'qty_awal' => round((float) $first->qty_awal, 4),
                        'hpp_awal' => round((float) $first->hpp_awal, 6),
                        'nilai_awal' => round((float) $first->nilai_awal, 4),
                        'qty_masuk' => round($qtyMasuk, 4),
                        'nilai_masuk' => round($nilaiMasuk, 4),
                        'qty_keluar' => round($qtyKeluar, 4),
                        'nilai_keluar' => round($nilaiKeluar, 4),
                        'qty_akhir' => round((float) $last->qty_akhir, 4),
                        'hpp_akhir' => round((float) $last->hpp_harian, 6),
                        'nilai_akhir' => round((float) $last->nilai_akhir, 4),
                        'status' => 'closed',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } else {
                    $carry = $carryForwardHistories->get($barangId);
                    $mutation = $carry === null ? $fallbackMutations->get($barangId) : null;

                    if ($carry !== null) {
                        $qty = round((float) $carry->qty_akhir, 4);
                        $hpp = round((float) $carry->hpp_harian, 6);
                        $nilai = round((float) $carry->nilai_akhir, 4);
                    } elseif ($mutation !== null) {
                        $qty = round((float) $mutation->saldo_sesudah, 4);
                        $hpp = round((float) ($mutation->harga_satuan ?? 0), 6);
                        $nilai = round((float) ($mutation->saldo_nilai_setelah ?? ($qty * $hpp)), 4);
                    } else {
                        $qty = 0.0;
                        $hpp = 0.0;
                        $nilai = 0.0;
                    }

                    $rows[] = [
                        'periode_stok_id' => $locked->getKey(),
                        'unit_bisnis_id' => $unitId,
                        'barang_id' => $barangId,
                        'lokasi_id' => $stock->lokasi_id,
                        'qty_awal' => $qty,
                        'hpp_awal' => $hpp,
                        'nilai_awal' => $nilai,
                        'qty_masuk' => 0,
                        'nilai_masuk' => 0,
                        'qty_keluar' => 0,
                        'nilai_keluar' => 0,
                        'qty_akhir' => $qty,
                        'hpp_akhir' => $hpp,
                        'nilai_akhir' => $nilai,
                        'status' => 'closed',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($rows, 250) as $chunk) {
                SaldoStokPeriode::query()->insert($chunk);
            }

            $locked->update([
                'status' => 'ditutup',
                'ditutup_oleh' => $actor->getKey(),
                'ditutup_at' => $now,
            ]);

            return count($rows);
        }, attempts: 3);

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit($unitId);

        return $snapshotCount;
    }
}
