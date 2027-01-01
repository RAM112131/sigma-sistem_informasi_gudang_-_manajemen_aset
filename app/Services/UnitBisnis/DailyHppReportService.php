<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailStokOpname;
use App\Models\HppHistory;
use App\Models\MutasiStok;
use App\Services\SemanticSearchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DailyHppReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function latestCalculatedDate(int $unitBisnisId): ?string
    {
        $date = HppHistory::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->max('tanggal_efektif');

        return is_string($date) ? Carbon::parse($date)->toDateString() : null;
    }

    /**
     * Suggest barang items scoped to the active business unit matching kode or nama barang only.
     *
     * @return array<int, array{id: int, primary: string, secondary: string}>
     */
    public function suggestItems(int $unitBisnisId, string $query, int $limit = 8): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $builder = Barang::query()
            ->select(['barangs.id', 'barangs.kode', 'barangs.nama'])
            ->where(static function (Builder $scope) use ($unitBisnisId): void {
                $scope->whereExists(static function (QueryBuilder $stok) use ($unitBisnisId): void {
                    $stok->selectRaw('1')
                        ->from('stoks')
                        ->whereColumn('stoks.barang_id', 'barangs.id')
                        ->where('stoks.unit_bisnis_id', $unitBisnisId)
                        ->where('stoks.is_aktif', true);
                })->orWhereExists(static function (QueryBuilder $history) use ($unitBisnisId): void {
                    $history->selectRaw('1')
                        ->from('hpp_histories')
                        ->whereColumn('hpp_histories.barang_id', 'barangs.id')
                        ->where('hpp_histories.unit_bisnis_id', $unitBisnisId);
                });
            });

        $results = ($this->semanticSearch ?? app(SemanticSearchService::class))
            ->applyTextSearchColumns($builder, $query, ['barangs.kode', 'barangs.nama'])
            ->orderBy('barangs.kode')
            ->limit(max(1, min($limit, 20)))
            ->get();

        return $results->map(static fn (Barang $barang): array => [
            'id' => (int) $barang->getKey(),
            'primary' => (string) $barang->kode,
            'secondary' => (string) $barang->nama,
        ])->values()->all();
    }

    /**
     * Resolve matching barang IDs strictly by kode or nama barang.
     *
     * @return array<int, int>
     */
    private function matchingBarangIds(string $search): array
    {
        return ($this->semanticSearch ?? app(SemanticSearchService::class))
            ->applyTextSearchColumns(
                Barang::query()->select('barangs.id'),
                $search,
                ['barangs.kode', 'barangs.nama'],
            )
            ->limit(250)
            ->pluck('barangs.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function hasHistoryOnDate(int $unitBisnisId, int $barangId, string $tanggal): bool
    {
        return HppHistory::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('barang_id', $barangId)
            ->whereDate('tanggal_efektif', $tanggal)
            ->exists();
    }

    /**
     * Detect active unit stock rows that already have posted mutations
     * but no hpp_histories row yet.
     *
     * @return array{count: int, total_nilai_missing: float, sample_codes: array<int, string>}
     */
    public function unsyncedStockSummary(int $unitBisnisId): array
    {
        $baseQuery = DB::table('stoks as s')
            ->join('barangs as b', 'b.id', '=', 's.barang_id')
            ->where('s.unit_bisnis_id', $unitBisnisId)
            ->where('s.is_aktif', true)
            ->whereNotExists(static function (QueryBuilder $query): void {
                $query->selectRaw('1')
                    ->from('hpp_histories as hh')
                    ->whereColumn('hh.unit_bisnis_id', 's.unit_bisnis_id')
                    ->whereColumn('hh.barang_id', 's.barang_id');
            })
            ->whereExists(static function (QueryBuilder $query): void {
                $query->selectRaw('1')
                    ->from('mutasi_stoks as m')
                    ->whereColumn('m.unit_bisnis_id', 's.unit_bisnis_id')
                    ->whereColumn('m.barang_id', 's.barang_id')
                    ->where('m.status', 'posted');
            });

        $aggregate = (clone $baseQuery)
            ->selectRaw('COUNT(*) AS total_count')
            ->selectRaw('COALESCE(SUM(s.nilai_persediaan), 0) AS total_nilai')
            ->first();

        $count = (int) ($aggregate->total_count ?? 0);
        if ($count === 0) {
            return [
                'count' => 0,
                'total_nilai_missing' => 0.0,
                'sample_codes' => [],
            ];
        }

        $sampleCodes = (clone $baseQuery)
            ->orderBy('b.kode')
            ->limit(5)
            ->pluck('b.kode')
            ->map(static fn (mixed $code): string => (string) $code)
            ->values()
            ->all();

        return [
            'count' => $count,
            'total_nilai_missing' => round((float) ($aggregate->total_nilai ?? 0), 2),
            'sample_codes' => $sampleCodes,
        ];
    }

    public function forDate(int $unitBisnisId, string $tanggal, array $filters = []): LengthAwarePaginator
    {
        $histories = $this->baseDateQuery($unitBisnisId, $tanggal, $filters)
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();

        return $histories->setCollection(
            $this->enrichDateCollection($unitBisnisId, $tanggal, $histories->getCollection()),
        );
    }

    /**
     * @return Collection<int, HppHistory>
     */
    public function forDateAll(int $unitBisnisId, string $tanggal, array $filters = []): Collection
    {
        $histories = $this->baseDateQuery($unitBisnisId, $tanggal, $filters)->get();

        return $this->enrichDateCollection($unitBisnisId, $tanggal, $histories);
    }

    private function baseDateQuery(int $unitBisnisId, string $tanggal, array $filters = []): Builder
    {
        return $this->historyQueryForDate($unitBisnisId, $tanggal, $filters)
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
            ->orderBy('hpp_histories.barang_id');
    }

    /**
     * @param  Collection<int, HppHistory>  $histories
     * @return Collection<int, HppHistory>
     */
    private function enrichDateCollection(int $unitBisnisId, string $tanggal, Collection $histories): Collection
    {
        $physicalCounts = $this->physicalCountsForDate($unitBisnisId, $tanggal, $histories);
        $correctionBreakdowns = $this->correctionBreakdownsForDate($unitBisnisId, $tanggal, $histories);
        $multiCostComparisons = $this->multiCostComparisonsForDate($unitBisnisId, $tanggal, $histories);
        $latestDate = $this->latestCalculatedDate($unitBisnisId);

        return $histories->map(function (HppHistory $history) use ($tanggal, $physicalCounts, $correctionBreakdowns, $multiCostComparisons, $latestDate): HppHistory {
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
            $history->setAttribute(
                'multi_cost_comparison',
                $historyDate === $tanggal ? ($multiCostComparisons[(int) $history->barang_id] ?? null) : null,
            );
            $stokQtyAktual = $history->getAttribute('unit_stok_qty_aktual');
            $hasStokDrift = $latestDate !== null
                && $tanggal >= $latestDate
                && $stokQtyAktual !== null
                && abs((float) $stokQtyAktual - (float) $history->qty_akhir) > 0.0001;
            $history->setAttribute('has_stok_drift', $hasStokDrift);

            if ($historyDate === $tanggal) {
                $history->setAttribute('detail_payload', $this->detailPayload($history, $tanggal));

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

            $history->setAttribute('detail_payload', $this->detailPayload($history, $tanggal));

            return $history;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function detailPayload(HppHistory $history, string $displayDate): array
    {
        $isCarry = (bool) $history->getAttribute('is_carry_forward');
        $sourceDate = $history->tanggal_efektif->toDateString();
        $sourceDateLabel = $history->tanggal_efektif->locale('id')->translatedFormat('d M Y');
        $koreksiBreakdown = $history->getAttribute('koreksi_breakdown') ?? [];
        $koreksiLabels = [
            'penyesuaian_opname' => 'Opname',
            'retur' => 'Retur',
            'reversal' => 'Koreksi historis',
        ];
        $rincianKoreksi = [];
        foreach ($koreksiBreakdown as $jenis => $totals) {
            $rincianKoreksi[] = [
                'label' => $koreksiLabels[$jenis] ?? ucfirst(str_replace('_', ' ', (string) $jenis)),
                'qty' => round((float) ($totals['qty'] ?? 0), 4),
                'nilai' => round((float) ($totals['nilai'] ?? 0), 2),
            ];
        }

        $sourceDetail = $history->costSourceDetail;
        $sumberDokumen = null;
        if ($sourceDetail !== null) {
            $sumberDokumen = $sourceDetail->penerimaan?->nomor_penerimaan ?? ('Penerimaan #'.$sourceDetail->penerimaan_id);
        }

        $multiCost = $history->getAttribute('multi_cost_comparison');

        return [
            'barang_id' => (int) $history->barang_id,
            'kode' => (string) ($history->barang?->kode ?? 'Diarsipkan'),
            'nama' => (string) ($history->barang?->nama ?? 'Barang tidak tersedia'),
            'kategori' => (string) ($history->barang?->kategori?->nama ?? 'Umum'),
            'satuan' => (string) ($history->barang?->satuan?->nama ?? ''),
            'tanggal_tampilan' => $displayDate,
            'tanggal_sumber' => $sourceDate,
            'is_carry_forward' => $isCarry,
            'status_label' => $isCarry
                ? "Tidak ada mutasi — saldo dari {$sourceDateLabel}"
                : "Dihitung pada {$sourceDateLabel}",
            'awal' => [
                'qty' => round((float) $history->qty_awal, 4),
                'hpp' => round((float) $history->hpp_awal, 4),
                'nilai' => round((float) $history->nilai_awal, 2),
            ],
            'masuk' => [
                'qty' => round((float) $history->qty_beli, 4),
                'harga_rata' => $history->cost_vlookup !== null ? round((float) $history->cost_vlookup, 4) : null,
                'nilai' => round((float) $history->nilai_beli, 2),
            ],
            'koreksi' => [
                'qty' => round((float) $history->qty_koreksi, 4),
                'nilai' => round((float) $history->nilai_koreksi, 2),
                'rincian' => $rincianKoreksi,
            ],
            'tersedia' => [
                'qty' => round((float) $history->qty_tersedia, 4),
                'nilai' => round((float) $history->nilai_tersedia, 2),
            ],
            'keluar' => [
                'qty' => round((float) $history->qty_keluar, 4),
                'nilai' => round((float) $history->nilai_keluar, 2),
            ],
            'akhir' => [
                'qty' => round((float) $history->qty_akhir, 4),
                'hpp' => round((float) $history->hpp_harian, 4),
                'nilai' => round((float) $history->nilai_akhir, 2),
            ],
            'opname' => [
                'fisik' => $history->qty_fisik_opname !== null ? round((float) $history->qty_fisik_opname, 4) : null,
                'selisih_qty' => $history->selisih_qty_opname !== null ? round((float) $history->selisih_qty_opname, 4) : null,
                'nilai_selisih' => $history->nilai_selisih_opname !== null ? round((float) $history->nilai_selisih_opname, 2) : null,
                'nomor' => $history->nomor_opname !== null ? (string) $history->nomor_opname : null,
            ],
            'multi_cost' => [
                'warning' => (bool) $history->has_multi_cost_warning,
                'actual_total' => is_array($multiCost) ? round((float) $multiCost['actual_total'], 2) : null,
                'formula_total' => is_array($multiCost) ? round((float) $multiCost['formula_total'], 2) : null,
                'diff' => is_array($multiCost) ? round((float) $multiCost['diff'], 2) : null,
                'line_count' => is_array($multiCost) ? (int) $multiCost['line_count'] : 0,
            ],
            'audit' => [
                'sumber_dokumen' => $sumberDokumen,
                'versi' => (int) $history->versi_kalkulasi,
                'dihitung_pada' => $history->calculated_at?->locale('id')->translatedFormat('d M Y, H:i'),
                'oleh' => $history->calculatedBy?->name,
            ],
            'has_stok_drift' => (bool) $history->getAttribute('has_stok_drift'),
            'unit_stok_aktual' => $history->getAttribute('unit_stok_qty_aktual') !== null
                ? round((float) $history->getAttribute('unit_stok_qty_aktual'), 4)
                : null,
        ];
    }

    /**
     * @param  Collection<int, HppHistory>  $histories
     * @return array<int, array{actual_total: float, formula_total: float, diff: float, line_count: int}>
     */
    private function multiCostComparisonsForDate(int $unitBisnisId, string $tanggal, Collection $histories): array
    {
        $warningHistories = $histories->filter(
            static fn (HppHistory $history): bool => $history->tanggal_efektif->toDateString() === $tanggal
                && (bool) $history->has_multi_cost_warning,
        );

        if ($warningHistories->isEmpty()) {
            return [];
        }

        $barangIds = $warningHistories->pluck('barang_id')->map(static fn ($id): int => (int) $id)->unique()->all();
        $actualTotals = DetailPenerimaan::query()
            ->join('penerimaans', 'penerimaans.id', '=', 'detail_penerimaans.penerimaan_id')
            ->where('penerimaans.unit_bisnis_id', $unitBisnisId)
            ->whereIn('detail_penerimaans.barang_id', $barangIds)
            ->whereIn(DB::raw('LOWER(penerimaans.status)'), ['posted', 'reversed'])
            ->whereDate('penerimaans.tanggal_penerimaan', $tanggal)
            ->groupBy('detail_penerimaans.barang_id')
            ->select('detail_penerimaans.barang_id')
            ->selectRaw('COUNT(*) AS line_count')
            ->selectRaw('COALESCE(SUM(COALESCE(detail_penerimaans.qty_real, 0) * COALESCE(detail_penerimaans.cost, 0)), 0) AS actual_total')
            ->get()
            ->keyBy(static fn ($row): int => (int) $row->barang_id);

        $result = [];
        foreach ($warningHistories as $history) {
            $bId = (int) $history->barang_id;
            $row = $actualTotals->get($bId);
            if ($row === null) {
                continue;
            }

            $actual = round((float) $row->actual_total, 2);
            $formula = round((float) $history->nilai_beli, 2);
            $result[$bId] = [
                'actual_total' => $actual,
                'formula_total' => $formula,
                'diff' => round($actual - $formula, 2),
                'line_count' => (int) $row->line_count,
            ];
        }

        return $result;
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
                'COALESCE(SUM(CASE WHEN (CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? THEN hpp_histories.qty_awal ELSE hpp_histories.qty_akhir END) > 0 THEN 1 ELSE 0 END), 0) AS awal_count',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? AND hpp_histories.qty_beli > 0 THEN 1 ELSE 0 END), 0) AS masuk_count',
                [$tanggal],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN DATE(hpp_histories.tanggal_efektif) = ? AND hpp_histories.qty_keluar > 0 THEN 1 ELSE 0 END), 0) AS keluar_count',
                [$tanggal],
            )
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
            ->map(static fn (mixed $value, string $key): int|float => in_array($key, ['barang_count', 'awal_count', 'masuk_count', 'keluar_count'], true)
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

        $rows = DB::table('hpp_histories as hh')
            ->join('barangs as b', 'b.id', '=', 'hh.barang_id')
            ->where('hh.unit_bisnis_id', $unitBisnisId)
            ->where('hh.tanggal_efektif', '>=', $startString)
            ->where('hh.tanggal_efektif', '<=', $periodEnd)
            ->when($kategoriId !== null, static fn (QueryBuilder $query): QueryBuilder => $query
                ->where('b.kategori_id', $kategoriId))
            ->when($search !== '', function (QueryBuilder $query) use ($search): void {
                $matchingIds = $this->matchingBarangIds($search);
                if ($matchingIds === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereIn('hh.barang_id', $matchingIds);
            })
            ->select('hh.tanggal_efektif')
            ->selectRaw('COUNT(*) AS sku_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN hh.qty_beli > 0 THEN 1 ELSE 0 END), 0) AS masuk_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN hh.qty_keluar > 0 THEN 1 ELSE 0 END), 0) AS keluar_count')
            ->selectRaw('COALESCE(SUM(hh.qty_beli), 0) AS qty_beli')
            ->selectRaw('COALESCE(SUM(hh.nilai_beli), 0) AS nilai_beli')
            ->selectRaw('COALESCE(SUM(hh.qty_koreksi), 0) AS qty_koreksi')
            ->selectRaw('COALESCE(SUM(hh.nilai_koreksi), 0) AS nilai_koreksi')
            ->selectRaw('COALESCE(SUM(hh.qty_keluar), 0) AS qty_keluar')
            ->selectRaw('COALESCE(SUM(hh.nilai_keluar), 0) AS nilai_keluar')
            ->selectRaw('SUM(CASE WHEN hh.has_multi_cost_warning THEN 1 ELSE 0 END) AS warning_count')
            ->groupBy('hh.tanggal_efektif')
            ->orderBy('hh.tanggal_efektif')
            ->get();

        $days = [];
        $totals = [
            'sku_mutasi_total' => 0,
            'masuk_count' => 0,
            'keluar_count' => 0,
            'qty_beli' => 0.0,
            'nilai_beli' => 0.0,
            'qty_koreksi' => 0.0,
            'nilai_koreksi' => 0.0,
            'qty_keluar' => 0.0,
            'nilai_keluar' => 0.0,
            'warning_count' => 0,
        ];

        foreach ($rows as $row) {
            $dateKey = Carbon::parse((string) $row->tanggal_efektif)->toDateString();
            $dayEntry = [
                'tanggal' => $dateKey,
                'day' => (int) Carbon::parse($dateKey)->format('d'),
                'sku_count' => (int) $row->sku_count,
                'masuk_count' => (int) $row->masuk_count,
                'keluar_count' => (int) $row->keluar_count,
                'qty_beli' => round((float) $row->qty_beli, 4),
                'nilai_beli' => round((float) $row->nilai_beli, 2),
                'qty_koreksi' => round((float) $row->qty_koreksi, 4),
                'nilai_koreksi' => round((float) $row->nilai_koreksi, 2),
                'qty_keluar' => round((float) $row->qty_keluar, 4),
                'nilai_keluar' => round((float) $row->nilai_keluar, 2),
                'warning_count' => (int) $row->warning_count,
            ];
            $days[] = $dayEntry;

            $totals['sku_mutasi_total'] += $dayEntry['sku_count'];
            $totals['masuk_count'] += $dayEntry['masuk_count'];
            $totals['keluar_count'] += $dayEntry['keluar_count'];
            $totals['qty_beli'] += $dayEntry['qty_beli'];
            $totals['nilai_beli'] += $dayEntry['nilai_beli'];
            $totals['qty_koreksi'] += $dayEntry['qty_koreksi'];
            $totals['nilai_koreksi'] += $dayEntry['nilai_koreksi'];
            $totals['qty_keluar'] += $dayEntry['qty_keluar'];
            $totals['nilai_keluar'] += $dayEntry['nilai_keluar'];
            $totals['warning_count'] += $dayEntry['warning_count'];
        }

        return [
            'days' => $days,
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
            ->when($search !== '', function (Builder $query) use ($search): void {
                $matchingIds = $this->matchingBarangIds($search);
                if ($matchingIds === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereIn('hpp_histories.barang_id', $matchingIds);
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
