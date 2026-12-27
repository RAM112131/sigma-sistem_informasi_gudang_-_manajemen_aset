<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\DetailStokOpname;
use App\Models\HppHistory;
use App\Models\MutasiStok;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class DailyHppReportService
{
    private const int PAGE_SIZE = 50;

    public function latestCalculatedDate(int $unitBisnisId): ?string
    {
        $date = HppHistory::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->max('tanggal_efektif');

        return is_string($date) ? Carbon::parse($date)->toDateString() : null;
    }

    public function hasHistoryOnDate(int $unitBisnisId, int $barangId, string $tanggal): bool
    {
        return HppHistory::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('barang_id', $barangId)
            ->whereDate('tanggal_efektif', $tanggal)
            ->exists();
    }

    public function forDate(int $unitBisnisId, string $tanggal, array $filters = []): LengthAwarePaginator
    {
        $histories = $this->historyQueryForDate($unitBisnisId, $tanggal, $filters)
            ->leftJoin('barangs as hpp_barang', 'hpp_barang.id', '=', 'hpp_histories.barang_id')
            ->leftJoin('stoks as hpp_stok', static function ($join) use ($unitBisnisId): void {
                $join->on('hpp_stok.barang_id', '=', 'hpp_histories.barang_id')
                    ->where('hpp_stok.unit_bisnis_id', '=', $unitBisnisId);
            })
            ->select([
                'hpp_histories.*',
                'hpp_stok.qty as unit_stok_qty_aktual',
            ])
            ->with([
                'barang:id,kode,nama,kategori_id,satuan_id',
                'barang.kategori:id_kategori,nama',
                'barang.satuan:id_satuan,nama',
                'costSourceDetail:id,penerimaan_id,qty_real,cost,source_sheet,source_row_number',
                'costSourceDetail.penerimaan:id,nomor_penerimaan,tanggal_penerimaan',
                'calculatedBy:id,name',
            ])
            ->orderBy('hpp_barang.kode')
            ->orderBy('hpp_histories.barang_id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();
        $physicalCounts = $this->physicalCountsForDate(
            $unitBisnisId,
            $tanggal,
            $histories->getCollection(),
        );
        $correctionBreakdowns = $this->correctionBreakdownsForDate(
            $unitBisnisId,
            $tanggal,
            $histories->getCollection(),
        );
        $latestDate = $this->latestCalculatedDate($unitBisnisId);

        return $histories->through(function (HppHistory $history) use ($tanggal, $physicalCounts, $correctionBreakdowns, $latestDate): HppHistory {
            $historyDate = $history->tanggal_efektif->toDateString();
            $history->setAttribute('is_carry_forward', $historyDate !== $tanggal);
            $history->setAttribute('source_history_date', $historyDate);
            $physicalCount = $physicalCounts->get((int) $history->barang_id);
            $history->setAttribute('qty_fisik_opname', $physicalCount?->qty_fisik);
            $history->setAttribute('selisih_qty_opname', $physicalCount?->selisih_qty);
            $history->setAttribute('nilai_selisih_opname', $physicalCount?->nilai_selisih);
            $history->setAttribute('nomor_opname', $physicalCount?->nomor_opname);
            $history->setAttribute(
                'koreksi_breakdown',
                $historyDate === $tanggal ? ($correctionBreakdowns[(int) $history->barang_id] ?? []) : [],
            );
            $stokQtyAktual = $history->getAttribute('unit_stok_qty_aktual');
            $hasStokDrift = $latestDate !== null
                && $tanggal >= $latestDate
                && $stokQtyAktual !== null
                && abs((float) $stokQtyAktual - (float) $history->qty_akhir) > 0.0001;
            $history->setAttribute('has_stok_drift', $hasStokDrift);

            if ($historyDate === $tanggal) {
                return $history;
            }

            $closingQuantity = (float) $history->qty_akhir;
            $closingValue = (float) $history->nilai_akhir;
            $closingHpp = (float) $history->hpp_harian;

            foreach ([
                'qty_awal' => $closingQuantity,
                'hpp_awal' => $closingHpp,
                'nilai_awal' => $closingValue,
                'qty_beli' => 0,
                'cost_vlookup' => null,
                'nilai_beli' => 0,
                'qty_koreksi' => 0,
                'nilai_koreksi' => 0,
                'qty_tersedia' => $closingQuantity,
                'nilai_tersedia' => $closingValue,
                'hpp_harian' => $closingHpp,
                'qty_keluar' => 0,
                'nilai_keluar' => 0,
                'qty_akhir' => $closingQuantity,
                'nilai_akhir' => $closingValue,
            ] as $attribute => $value) {
                $history->setAttribute($attribute, $value);
            }

            return $history;
        });
    }

    /**
     * @return array<string, float|int>
     */
    public function summaryForDate(int $unitBisnisId, string $tanggal, array $filters = []): array
    {
        $summary = $this->historyQueryForDate($unitBisnisId, $tanggal, $filters)
            ->getQuery()
            ->selectRaw('COUNT(*) AS barang_count')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.qty_awal ELSE hpp_histories.qty_akhir END), 0) AS qty_awal',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.nilai_awal ELSE hpp_histories.nilai_akhir END), 0) AS nilai_awal',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.qty_beli ELSE 0 END), 0) AS qty_beli',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.nilai_beli ELSE 0 END), 0) AS nilai_beli',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.qty_koreksi ELSE 0 END), 0) AS qty_koreksi',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.nilai_koreksi ELSE 0 END), 0) AS nilai_koreksi',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.qty_tersedia ELSE hpp_histories.qty_akhir END), 0) AS qty_tersedia',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.nilai_tersedia ELSE hpp_histories.nilai_akhir END), 0) AS nilai_tersedia',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.qty_keluar ELSE 0 END), 0) AS qty_keluar',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.nilai_keluar ELSE 0 END), 0) AS nilai_keluar',
                [$tanggal],
            )
            ->selectRaw('COALESCE(SUM(hpp_histories.qty_akhir), 0) AS qty_akhir')
            ->selectRaw('COALESCE(SUM(hpp_histories.nilai_akhir), 0) AS nilai_akhir')
            ->first();

        $result = (array) $summary;

        return collect($result)
            ->map(static fn (mixed $value, string $key): int|float => $key === 'barang_count'
                ? (int) $value
                : (float) $value)
            ->all();
    }

    /**
     * @return array{days: array<int, array<string, int|float|string>>, totals: array<string, int|float>}
     */
    public function monthlySummary(int $unitBisnisId, string $bulan, array $filters = []): array
    {
        $periodStart = Carbon::createFromFormat('Y-m-d', $bulan.'-01')->startOfDay();
        $periodEnd = $periodStart->copy()->endOfMonth()->toDateString();
        $startString = $periodStart->toDateString();
        $search = trim((string) ($filters['q'] ?? ''));
        $kategoriId = isset($filters['kategori_id']) && $filters['kategori_id'] !== ''
            ? (int) $filters['kategori_id']
            : null;

        $rows = HppHistory::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereDate('tanggal_efektif', '>=', $startString)
            ->whereDate('tanggal_efektif', '<=', $periodEnd)
            ->when($kategoriId !== null, static fn (Builder $query): Builder => $query
                ->whereHas('barang', static fn (Builder $barang) => $barang->where('kategori_id', $kategoriId)))
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $needle = '%'.mb_strtolower($search).'%';
                $query->whereHas('barang', static fn (Builder $barang) => $barang
                    ->whereRaw('LOWER(kode) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(nama) LIKE ?', [$needle]));
            })
            ->get([
                'tanggal_efektif',
                'barang_id',
                'qty_beli',
                'nilai_beli',
                'qty_koreksi',
                'nilai_koreksi',
                'qty_keluar',
                'nilai_keluar',
                'has_multi_cost_warning',
            ]);

        $grouped = [];
        $totals = [
            'sku_mutasi_total' => 0,
            'qty_beli' => 0.0,
            'nilai_beli' => 0.0,
            'qty_koreksi' => 0.0,
            'nilai_koreksi' => 0.0,
            'qty_keluar' => 0.0,
            'nilai_keluar' => 0.0,
            'warning_count' => 0,
        ];

        foreach ($rows as $row) {
            $dateKey = Carbon::parse($row->tanggal_efektif)->toDateString();
            $grouped[$dateKey] ??= [
                'tanggal' => $dateKey,
                'day' => (int) Carbon::parse($dateKey)->format('d'),
                'sku_count' => 0,
                'qty_beli' => 0.0,
                'nilai_beli' => 0.0,
                'qty_koreksi' => 0.0,
                'nilai_koreksi' => 0.0,
                'qty_keluar' => 0.0,
                'nilai_keluar' => 0.0,
                'warning_count' => 0,
            ];

            $grouped[$dateKey]['sku_count']++;
            $grouped[$dateKey]['qty_beli'] += (float) $row->qty_beli;
            $grouped[$dateKey]['nilai_beli'] += (float) $row->nilai_beli;
            $grouped[$dateKey]['qty_koreksi'] += (float) $row->qty_koreksi;
            $grouped[$dateKey]['nilai_koreksi'] += (float) $row->nilai_koreksi;
            $grouped[$dateKey]['qty_keluar'] += (float) $row->qty_keluar;
            $grouped[$dateKey]['nilai_keluar'] += (float) $row->nilai_keluar;
            if ($row->has_multi_cost_warning) {
                $grouped[$dateKey]['warning_count']++;
            }

            $totals['sku_mutasi_total']++;
            $totals['qty_beli'] += (float) $row->qty_beli;
            $totals['nilai_beli'] += (float) $row->nilai_beli;
            $totals['qty_koreksi'] += (float) $row->qty_koreksi;
            $totals['nilai_koreksi'] += (float) $row->nilai_koreksi;
            $totals['qty_keluar'] += (float) $row->qty_keluar;
            $totals['nilai_keluar'] += (float) $row->nilai_keluar;
            if ($row->has_multi_cost_warning) {
                $totals['warning_count']++;
            }
        }

        ksort($grouped);

        return [
            'days' => array_values($grouped),
            'totals' => $totals,
        ];
    }

    /**
     * @param  Collection<int, HppHistory>  $histories
     * @return array<int, array<string, array{qty: float, nilai: float}>>
     */
    private function correctionBreakdownsForDate(int $unitBisnisId, string $tanggal, Collection $histories): array
    {
        $barangIds = $histories
            ->filter(static fn (HppHistory $history): bool => $history->tanggal_efektif->toDateString() === $tanggal
                && (abs((float) $history->qty_koreksi) > 0.0001 || abs((float) $history->nilai_koreksi) > 0.0001))
            ->pluck('barang_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($barangIds === []) {
            return [];
        }

        $movements = MutasiStok::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereIn('barang_id', $barangIds)
            ->where('status', 'posted')
            ->whereIn('jenis_mutasi', [
                MutasiStok::JENIS_OPNAME,
                MutasiStok::JENIS_RETUR,
                MutasiStok::JENIS_REVERSAL,
            ])
            ->whereDate('tanggal', $tanggal)
            ->get(['barang_id', 'jenis_mutasi', 'qty_perubahan', 'nilai_mutasi']);

        $result = [];
        foreach ($movements as $movement) {
            $bId = (int) $movement->barang_id;
            $type = (string) $movement->jenis_mutasi;
            $result[$bId][$type] ??= ['qty' => 0.0, 'nilai' => 0.0];
            $result[$bId][$type]['qty'] += (float) $movement->qty_perubahan;
            $result[$bId][$type]['nilai'] += (float) $movement->nilai_mutasi;
        }

        return $result;
    }

    /**
     * @param  Collection<int, HppHistory>  $histories
     * @return Collection<int, DetailStokOpname>
     */
    private function physicalCountsForDate(int $unitBisnisId, string $tanggal, Collection $histories): Collection
    {
        $barangIds = $histories->pluck('barang_id')->map(static fn ($id): int => (int) $id)->all();

        if ($barangIds === []) {
            return collect();
        }

        return DetailStokOpname::query()
            ->select([
                'detail_stok_opname.barang_id',
                'detail_stok_opname.qty_fisik',
                'detail_stok_opname.selisih_qty',
                'detail_stok_opname.nilai_selisih',
                'stok_opnames.nomor_opname',
            ])
            ->join('stok_opnames', 'stok_opnames.id', '=', 'detail_stok_opname.stok_opname_id')
            ->where('stok_opnames.unit_bisnis_id', $unitBisnisId)
            ->whereDate('stok_opnames.tanggal_opname', $tanggal)
            ->where('stok_opnames.status', 'selesai')
            ->whereNotNull('detail_stok_opname.qty_fisik')
            ->whereIn('detail_stok_opname.barang_id', $barangIds)
            ->orderByDesc('stok_opnames.posted_at')
            ->orderByDesc('stok_opnames.id')
            ->get()
            ->unique('barang_id')
            ->keyBy(static fn (DetailStokOpname $detail): int => (int) $detail->barang_id);
    }

    private function historyQueryForDate(int $unitBisnisId, string $tanggal, array $filters = []): Builder
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $kategoriId = isset($filters['kategori_id']) && $filters['kategori_id'] !== ''
            ? (int) $filters['kategori_id']
            : null;
        $tampilan = (string) ($filters['tampilan'] ?? 'semua');

        return HppHistory::query()
            ->where('hpp_histories.unit_bisnis_id', $unitBisnisId)
            ->whereDate('hpp_histories.tanggal_efektif', '<=', $tanggal)
            ->when($tampilan === 'bermutasi', static fn (Builder $query): Builder => $query
                ->whereDate('hpp_histories.tanggal_efektif', $tanggal))
            ->when($tampilan === 'peringatan', static fn (Builder $query): Builder => $query
                ->whereDate('hpp_histories.tanggal_efektif', $tanggal)
                ->where('hpp_histories.has_multi_cost_warning', true))
            ->when($kategoriId !== null, static fn (Builder $query): Builder => $query
                ->whereHas('barang', static fn (Builder $barang) => $barang->where('kategori_id', $kategoriId)))
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $needle = '%'.mb_strtolower($search).'%';
                $query->whereHas('barang', static fn (Builder $barang) => $barang
                    ->whereRaw('LOWER(kode) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(nama) LIKE ?', [$needle]));
            })
            ->whereNotExists(static function (QueryBuilder $query) use ($tanggal): void {
                $query->selectRaw('1')
                    ->from('hpp_histories as later_history')
                    ->whereColumn('later_history.unit_bisnis_id', 'hpp_histories.unit_bisnis_id')
                    ->whereColumn('later_history.barang_id', 'hpp_histories.barang_id')
                    ->whereDate('later_history.tanggal_efektif', '<=', $tanggal)
                    ->where(static function (QueryBuilder $query): void {
                        $query->whereColumn('later_history.tanggal_efektif', '>', 'hpp_histories.tanggal_efektif')
                            ->orWhere(static function (QueryBuilder $query): void {
                                $query->whereColumn('later_history.tanggal_efektif', 'hpp_histories.tanggal_efektif')
                                    ->whereColumn('later_history.id', '>', 'hpp_histories.id');
                            });
                    });
            })
            ->where(static function (Builder $query) use ($tanggal): void {
                $query->whereDate('hpp_histories.tanggal_efektif', $tanggal)
                    ->orWhere(static function (Builder $query) use ($tanggal): void {
                        $query->whereDate('hpp_histories.tanggal_efektif', '<', $tanggal)
                            ->where(static function (Builder $query): void {
                                $query->where('hpp_histories.qty_akhir', '>', 0)
                                    ->orWhere('hpp_histories.nilai_akhir', '!=', 0);
                            });
                    });
            });
    }
}
