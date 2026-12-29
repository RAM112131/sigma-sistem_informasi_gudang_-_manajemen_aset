<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\DetailRekomendasiPengadaan;
use App\Models\RekomendasiPengadaan;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RekomendasiPengadaanService
{
    public function listForUnit(UnitBisnis $unit): LengthAwarePaginator
    {
        return RekomendasiPengadaan::query()
            ->with(['creator:id,name', 'finalizedBy:id,name'])
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->getKey())
            ->orderByDesc('tanggal_laporan')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function minimumConfigurationStats(UnitBisnis $unit): array
    {
        $row = DB::table('stoks as s')
            ->join('barangs as b', 'b.id', '=', 's.barang_id')
            ->where('s.unit_bisnis_id', $unit->getKey())
            ->where('s.is_aktif', true)
            ->where('b.is_aktif', true)
            ->whereNull('b.deleted_at')
            ->selectRaw('COUNT(*) AS total_sku')
            ->selectRaw('SUM(CASE WHEN COALESCE(s.minimum_stok, 0) > 0 THEN 1 ELSE 0 END) AS configured_sku')
            ->selectRaw('SUM(CASE WHEN COALESCE(s.qty, 0) <= 0 OR (COALESCE(s.minimum_stok, 0) > 0 AND COALESCE(s.qty, 0) <= COALESCE(s.minimum_stok, 0)) THEN 1 ELSE 0 END) AS critical_sku')
            ->first();

        $total = (int) ($row->total_sku ?? 0);
        $configured = (int) ($row->configured_sku ?? 0);

        return [
            'total_sku' => $total,
            'configured_sku' => $configured,
            'unconfigured_sku' => max(0, $total - $configured),
            'critical_sku' => (int) ($row->critical_sku ?? 0),
        ];
    }

    public function generateDraft(UnitBisnis $unit, User $actor, array $input): RekomendasiPengadaan
    {
        $unitId = (int) $unit->getKey();
        $tanggalLaporan = Carbon::parse((string) $input['tanggal_laporan'])->toDateString();
        $periodeAwal = isset($input['periode_awal']) && $input['periode_awal'] !== ''
            ? Carbon::parse((string) $input['periode_awal'])->toDateString()
            : Carbon::parse($tanggalLaporan)->subDays(29)->toDateString();
        $periodeAkhir = isset($input['periode_akhir']) && $input['periode_akhir'] !== ''
            ? Carbon::parse((string) $input['periode_akhir'])->toDateString()
            : $tanggalLaporan;

        return DB::transaction(function () use ($unitId, $actor, $tanggalLaporan, $periodeAwal, $periodeAkhir, $input): RekomendasiPengadaan {
            $criticalStocks = DB::table('stoks as s')
                ->join('barangs as b', 'b.id', '=', 's.barang_id')
                ->where('s.unit_bisnis_id', $unitId)
                ->where('s.is_aktif', true)
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at')
                ->whereRaw('(COALESCE(s.qty, 0) <= 0 OR (COALESCE(s.minimum_stok, 0) > 0 AND COALESCE(s.qty, 0) <= COALESCE(s.minimum_stok, 0)))')
                ->select([
                    's.barang_id',
                    's.qty',
                    's.minimum_stok',
                    's.maksimum_stok',
                    's.hpp_terakhir',
                ])
                ->orderBy('b.kode')
                ->get();

            if ($criticalStocks->isEmpty()) {
                throw ValidationException::withMessages([
                    'rekomendasi' => 'Tidak ada barang dengan stok habis atau di bawah minimum pada unit ini.',
                ]);
            }

            $barangIds = $criticalStocks->pluck('barang_id')->map(static fn ($id): int => (int) $id)->all();
            $usageByBarang = DB::table('detail_pengeluarans as d')
                ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
                ->where('h.unit_bisnis_id', $unitId)
                ->where('h.status', 'posted')
                ->whereBetween('h.tanggal_pengeluaran', [$periodeAwal, $periodeAkhir])
                ->whereIn('d.barang_id', $barangIds)
                ->groupBy('d.barang_id')
                ->select('d.barang_id')
                ->selectRaw('COALESCE(SUM(COALESCE(d.qty, 0)), 0) AS total_usage')
                ->pluck('total_usage', 'barang_id');

            $draftReceiptByBarang = DB::table('detail_penerimaans as d')
                ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
                ->where('h.unit_bisnis_id', $unitId)
                ->where('h.status', 'draft')
                ->whereIn('d.barang_id', $barangIds)
                ->groupBy('d.barang_id')
                ->select('d.barang_id')
                ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_draft_qty')
                ->pluck('total_draft_qty', 'barang_id');

            $receivedPerDetailSub = DB::table('detail_penerimaans as dp')
                ->join('penerimaans as p', 'p.id', '=', 'dp.penerimaan_id')
                ->where('p.unit_bisnis_id', $unitId)
                ->whereIn('p.status', ['draft', 'posted'])
                ->whereNotNull('dp.detail_pengeluaran_id')
                ->groupBy('dp.detail_pengeluaran_id')
                ->select('dp.detail_pengeluaran_id')
                ->selectRaw('SUM(COALESCE(dp.qty_real, 0)) AS received_qty');

            $pendingStoreByBarang = DB::table('detail_pengeluarans as de')
                ->join('pengeluarans as pe', 'pe.id', '=', 'de.pengeluaran_id')
                ->join('unit_bisnis as src_unit', 'src_unit.id', '=', 'pe.unit_bisnis_id')
                ->leftJoinSub($receivedPerDetailSub, 'rcv', 'rcv.detail_pengeluaran_id', '=', 'de.id')
                ->where('pe.unit_tujuan_id', $unitId)
                ->where('pe.jenis_penerima', 'unit_bisnis')
                ->where('pe.status', 'posted')
                ->whereRaw("LOWER(src_unit.nama) LIKE '%store%'")
                ->whereIn('de.barang_id', $barangIds)
                ->groupBy('de.barang_id')
                ->select('de.barang_id')
                ->selectRaw('COALESCE(SUM(CASE WHEN de.qty > COALESCE(rcv.received_qty, 0) THEN de.qty - COALESCE(rcv.received_qty, 0) ELSE 0 END), 0) AS total_pending_qty')
                ->pluck('total_pending_qty', 'barang_id');

            $number = 'REK-'.Carbon::parse($tanggalLaporan)->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            $rekomendasi = RekomendasiPengadaan::query()->create([
                'nomor_rekomendasi' => $number,
                'unit_bisnis_id' => $unitId,
                'tanggal_laporan' => $tanggalLaporan,
                'periode_awal' => $periodeAwal,
                'periode_akhir' => $periodeAkhir,
                'status' => 'draft',
                'catatan' => trim((string) ($input['catatan'] ?? '')) ?: null,
                'dibuat_oleh' => $actor->getKey(),
            ]);

            $now = now();
            $formatQty = static fn (float $value): string => rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',') ?: '0';
            $rows = $criticalStocks->map(static function (object $stock) use (
                $rekomendasi,
                $usageByBarang,
                $draftReceiptByBarang,
                $pendingStoreByBarang,
                $formatQty,
                $now,
            ): array {
                $barangId = (int) $stock->barang_id;
                $qty = round((float) $stock->qty, 4);
                $min = $stock->minimum_stok !== null ? round((float) $stock->minimum_stok, 4) : 0.0;
                $max = $stock->maksimum_stok !== null ? round((float) $stock->maksimum_stok, 4) : 0.0;
                $usage = round((float) ($usageByBarang[$barangId] ?? 0), 4);
                $inFlight = round(
                    (float) ($draftReceiptByBarang[$barangId] ?? 0) + (float) ($pendingStoreByBarang[$barangId] ?? 0),
                    4,
                );
                $effectiveQty = round($qty + $inFlight, 4);
                $target = $max > 0 ? $max : max($min, $usage);
                $suggested = round(max(0.0, $target - $effectiveQty), 4);

                $notes = [match (true) {
                    $qty <= 0 && $min > 0 => 'Stok habis & di bawah minimum',
                    $qty <= 0 => 'Stok habis (minimum belum diatur)',
                    default => 'Stok mencapai/di bawah batas minimum',
                }];

                if ($max > 0) {
                    $notes[] = "target maksimum {$formatQty($max)}";
                    if ($usage > $max) {
                        $notes[] = 'pemakaian periode melebihi maksimum stok';
                    }
                }

                if ($inFlight > 0) {
                    $notes[] = $suggested <= 0
                        ? "tertutup stok dalam perjalanan ({$formatQty($inFlight)})"
                        : "dikurangi in-flight {$formatQty($inFlight)}";
                }

                return [
                    'rekomendasi_id' => $rekomendasi->getKey(),
                    'barang_id' => $barangId,
                    'qty_stok_saat_laporan' => $qty,
                    'minimum_stok' => $min > 0 ? $min : null,
                    'qty_pemakaian_periode' => $usage,
                    'qty_rekomendasi' => $suggested,
                    'estimasi_hpp' => round((float) ($stock->hpp_terakhir ?? 0), 6),
                    'alasan' => implode(' · ', $notes),
                    'catatan' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })->all();

            DetailRekomendasiPengadaan::query()->insert($rows);

            return $rekomendasi;
        }, attempts: 3);
    }

    public function updateDraft(UnitBisnis $unit, RekomendasiPengadaan $rekomendasi, array $input): RekomendasiPengadaan
    {
        return DB::transaction(function () use ($unit, $rekomendasi, $input): RekomendasiPengadaan {
            $locked = RekomendasiPengadaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($rekomendasi->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Laporan kebutuhan yang sudah difinalisasi tidak dapat diubah.',
                ]);
            }

            $locked->update([
                'catatan' => trim((string) ($input['catatan'] ?? '')) ?: null,
            ]);

            foreach ($input['items'] ?? [] as $detailId => $item) {
                $detail = $locked->details()->whereKey((int) $detailId)->first();
                if (! $detail instanceof DetailRekomendasiPengadaan) {
                    continue;
                }

                $detail->update([
                    'qty_rekomendasi' => round(max(0.0, (float) ($item['qty_rekomendasi'] ?? 0)), 4),
                    'catatan' => trim((string) ($item['catatan'] ?? '')) ?: null,
                ]);
            }

            return $locked->fresh();
        }, attempts: 3);
    }

    public function finalize(UnitBisnis $unit, User $actor, RekomendasiPengadaan $rekomendasi): RekomendasiPengadaan
    {
        return DB::transaction(function () use ($unit, $actor, $rekomendasi): RekomendasiPengadaan {
            $locked = RekomendasiPengadaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($rekomendasi->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Laporan kebutuhan ini sudah difinalisasi.',
                ]);
            }

            if ($locked->details()->count() === 0) {
                throw ValidationException::withMessages([
                    'items' => 'Laporan kebutuhan tidak memiliki detail barang.',
                ]);
            }

            $locked->update([
                'status' => 'final',
                'finalized_by' => $actor->getKey(),
                'finalized_at' => now(),
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }

    public function updateExternalRefs(UnitBisnis $unit, RekomendasiPengadaan $rekomendasi, array $input): RekomendasiPengadaan
    {
        $locked = RekomendasiPengadaan::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->findOrFail($rekomendasi->getKey());

        $locked->update([
            'nomor_pr_eksternal' => trim((string) ($input['nomor_pr_eksternal'] ?? '')) ?: null,
            'nomor_po_eksternal' => trim((string) ($input['nomor_po_eksternal'] ?? '')) ?: null,
        ]);

        return $locked->fresh();
    }
}
