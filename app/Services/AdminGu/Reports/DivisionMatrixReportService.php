<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DivisionMatrixReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'matriks', $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate): array {
            $monthStart = Carbon::parse($period.'-01');
            $selectedDay = isset($filters['day']) && $filters['day'] !== '' ? (int) $filters['day'] : null;
            if ($selectedDay !== null) {
                $clampedDay = min(max(1, $selectedDay), (int) $monthStart->daysInMonth);
                $start = $monthStart->copy()->day($clampedDay)->toDateString();
                $end = $start;
            } else {
                $start = $monthStart->toDateString();
                $end = $monthStart->copy()->endOfMonth()->toDateString();
            }
            $divisions = DB::table('divisi_pemintas')
                ->where('unit_bisnis_id', $unitBisnisId)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama'])
                ->map(static fn (object $division): array => [
                    'id' => (int) $division->id_divisi_peminta,
                    'nama' => $division->nama,
                ])
                ->all();

            $outboundRows = DB::table('detail_pengeluarans as d')
                ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'd.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->where('h.unit_bisnis_id', $unitBisnisId)
                ->where('h.status', 'posted')
                ->whereDate('h.tanggal_pengeluaran', '>=', $start)
                ->whereDate('h.tanggal_pengeluaran', '<=', $end)
                ->whereNotNull('d.barang_id')
                ->where('d.qty', '>', 0)
                ->select([
                    'd.barang_id',
                    'd.divisi_peminta_id',
                    DB::raw('d.qty as net_qty'),
                    DB::raw('COALESCE(NULLIF(d.nilai_pengeluaran, 0), COALESCE(d.qty, 0) * COALESCE(NULLIF(d.hpp_unit_saat_transaksi, 0), s.hpp_terakhir, 0)) as net_value'),
                ]);

            // Deduct usable ('layak') returns per division so reports reflect net consumption
            $returnRows = DB::table('detail_pengembalians as dp')
                ->join('pengembalians as r', 'r.id', '=', 'dp.pengembalian_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'dp.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->where('r.unit_bisnis_id', $unitBisnisId)
                ->where('r.status', 'posted')
                ->whereDate('r.tanggal_pengembalian', '>=', $start)
                ->whereDate('r.tanggal_pengembalian', '<=', $end)
                ->where('dp.qty_layak_pakai', '>', 0)
                ->select([
                    'dp.barang_id',
                    'r.divisi_peminta_id',
                    DB::raw('(-1 * dp.qty_layak_pakai) as net_qty'),
                    DB::raw('(-1 * dp.qty_layak_pakai * COALESCE(NULLIF(dp.nilai_unit_referensi, 0), s.hpp_terakhir, 0)) as net_value'),
                ]);

            $unionSub = $outboundRows->unionAll($returnRows);
            $activeDivisionIds = array_map('intval', array_column($divisions, 'id'));
            $unassignedCondition = $activeDivisionIds !== []
                ? '(d.divisi_peminta_id IS NULL OR d.divisi_peminta_id NOT IN ('.implode(',', $activeDivisionIds).'))'
                : '1 = 1';

            $aggregates = DB::query()
                ->fromSub(clone $unionSub, 'd')
                ->select('d.barang_id');

            foreach ($divisions as $division) {
                $id = $division['id'];
                $divisionMatch = 'd.divisi_peminta_id = ?';
                $aggregates->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$divisionMatch} THEN d.net_qty ELSE 0 END), 0) AS division_{$id}_qty",
                    [$id],
                )->selectRaw(
                    "COALESCE(SUM(CASE WHEN {$divisionMatch} THEN d.net_value ELSE 0 END), 0) AS division_{$id}_value",
                    [$id],
                );
            }

            $aggregates
                ->selectRaw("COALESCE(SUM(CASE WHEN {$unassignedCondition} THEN d.net_qty ELSE 0 END), 0) AS division_0_qty")
                ->selectRaw("COALESCE(SUM(CASE WHEN {$unassignedCondition} THEN d.net_value ELSE 0 END), 0) AS division_0_value")
                ->selectRaw('COALESCE(SUM(d.net_qty), 0) AS total_qty')
                ->selectRaw('COALESCE(SUM(d.net_value), 0) AS total_value')
                ->groupBy('d.barang_id');

            $itemsQuery = DB::table('barangs as b')
                ->join('stoks as st', static function ($join) use ($unitBisnisId): void {
                    $join->on('st.barang_id', '=', 'b.id')
                        ->where('st.unit_bisnis_id', '=', $unitBisnisId)
                        ->where('st.is_aktif', '=', true);
                })
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->leftJoinSub($aggregates, 'm', 'm.barang_id', '=', 'b.id')
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at');
            $this->applyItemFilters($itemsQuery, $filters);

            $totalsQuery = clone $itemsQuery;
            $totalsQuery->selectRaw('COALESCE(SUM(COALESCE(m.total_qty, 0)), 0) AS total_qty')
                ->selectRaw('COALESCE(SUM(COALESCE(m.total_value, 0)), 0) AS total_value')
                ->selectRaw('COALESCE(SUM(COALESCE(m.division_0_qty, 0)), 0) AS division_0_qty')
                ->selectRaw('COALESCE(SUM(COALESCE(m.division_0_value, 0)), 0) AS division_0_value');
            foreach ($divisions as $division) {
                $id = $division['id'];
                $totalsQuery->selectRaw("COALESCE(SUM(COALESCE(m.division_{$id}_qty, 0)), 0) AS division_{$id}_qty")
                    ->selectRaw("COALESCE(SUM(COALESCE(m.division_{$id}_value, 0)), 0) AS division_{$id}_value");
            }
            $totalsRow = $totalsQuery->first();

            $hasUnassigned = abs((float) ($totalsRow->division_0_qty ?? 0)) > 0.0001
                || abs((float) ($totalsRow->division_0_value ?? 0)) > 0.0001;
            if ($hasUnassigned) {
                $divisions[] = ['id' => 0, 'nama' => 'Tanpa Divisi'];
            }

            $itemsQuery->select(['b.id', 'b.kode', 'b.nama', 'c.nama as kategori', 'u.nama as satuan'])
                ->selectRaw('COALESCE(m.total_qty, 0) AS total_qty')
                ->selectRaw('COALESCE(m.total_value, 0) AS total_value');

            foreach ($divisions as $division) {
                $id = $division['id'];
                $itemsQuery->selectRaw("COALESCE(m.division_{$id}_qty, 0) AS division_{$id}_qty")
                    ->selectRaw("COALESCE(m.division_{$id}_value, 0) AS division_{$id}_value");
            }

            $itemsQuery->orderBy('b.kode');
            $itemsPage = $paginate
                ? $itemsQuery->paginate(self::PAGE_SIZE)->withQueryString()
                : null;
            $rows = $itemsPage?->getCollection() ?? $itemsQuery->get();
            $totals = [
                'qty' => (float) ($totalsRow->total_qty ?? 0),
                'value' => (float) ($totalsRow->total_value ?? 0),
                'divisions' => [],
            ];
            foreach ($divisions as $division) {
                $id = $division['id'];
                $totals['divisions'][$id] = [
                    'qty' => (float) ($totalsRow->{'division_'.$id.'_qty'} ?? 0),
                    'value' => (float) ($totalsRow->{'division_'.$id.'_value'} ?? 0),
                ];
            }

            $items = $rows->map(static function (object $row) use ($divisions): array {
                $divisionValues = [];
                foreach ($divisions as $division) {
                    $id = $division['id'];
                    $qty = (float) ($row->{'division_'.$id.'_qty'} ?? 0);
                    $value = (float) ($row->{'division_'.$id.'_value'} ?? 0);
                    $divisionValues[$id] = ['qty' => $qty, 'value' => $value];
                }

                $qty = (float) $row->total_qty;
                $value = (float) $row->total_value;

                return [
                    'kode' => $row->kode,
                    'nama' => $row->nama,
                    'kategori' => $row->kategori ?? 'Umum',
                    'satuan' => $row->satuan ?? '—',
                    'divisions' => $divisionValues,
                    'total_qty' => $qty,
                    'total_value' => $value,
                ];
            });
            if ($itemsPage !== null) {
                $itemsPage->setCollection($items);
                $items = $itemsPage;
            } else {
                $items = $items->all();
            }

            return ['divisions' => $divisions, 'items' => $items, 'totals' => $totals];
        });
    }

    /**
     * Fetch all posted outbound and usable-return rows for the month grouped by day (1..daysInMonth)
     * in a single query for fast multi-sheet Excel export.
     *
     * @param  array<int, array{id: int, nama: string}>|null  $divisions
     * @return array<int, array{divisions: array<int, array{id: int, nama: string}>, items: array<int, array<string, mixed>>}>
     */
    public function dailySheetsData(int $unitBisnisId, string $period, array $filters, ?array $divisions = null): array
    {
        $start = $period.'-01';
        $endDate = Carbon::parse($start)->endOfMonth();
        $end = $endDate->toDateString();

        if ($divisions === null) {
            $divisions = DB::table('divisi_pemintas')
                ->where('unit_bisnis_id', $unitBisnisId)
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama'])
                ->map(static fn (object $division): array => [
                    'id' => (int) $division->id_divisi_peminta,
                    'nama' => $division->nama,
                ])
                ->all();
        }

        $activeDivisionIds = array_values(array_filter(
            array_map(static fn (array $div): int => (int) $div['id'], $divisions),
            static fn (int $id): bool => $id > 0,
        ));
        $hasUnassignedColumn = in_array(0, array_map(static fn (array $div): int => (int) $div['id'], $divisions), true);

        $outboundRows = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                $join->on('s.barang_id', '=', 'd.barang_id')
                    ->where('s.unit_bisnis_id', '=', $unitBisnisId);
            })
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->whereDate('h.tanggal_pengeluaran', '>=', $start)
            ->whereDate('h.tanggal_pengeluaran', '<=', $end)
            ->whereNotNull('d.barang_id')
            ->where('d.qty', '>', 0)
            ->select([
                DB::raw('h.tanggal_pengeluaran as trx_date'),
                'd.barang_id',
                'd.divisi_peminta_id',
                DB::raw('d.qty as net_qty'),
                DB::raw('COALESCE(NULLIF(d.nilai_pengeluaran, 0), COALESCE(d.qty, 0) * COALESCE(NULLIF(d.hpp_unit_saat_transaksi, 0), s.hpp_terakhir, 0)) as net_value'),
            ]);

        $returnRows = DB::table('detail_pengembalians as dp')
            ->join('pengembalians as r', 'r.id', '=', 'dp.pengembalian_id')
            ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                $join->on('s.barang_id', '=', 'dp.barang_id')
                    ->where('s.unit_bisnis_id', '=', $unitBisnisId);
            })
            ->where('r.unit_bisnis_id', $unitBisnisId)
            ->where('r.status', 'posted')
            ->whereDate('r.tanggal_pengembalian', '>=', $start)
            ->whereDate('r.tanggal_pengembalian', '<=', $end)
            ->where('dp.qty_layak_pakai', '>', 0)
            ->select([
                DB::raw('r.tanggal_pengembalian as trx_date'),
                'dp.barang_id',
                'r.divisi_peminta_id',
                DB::raw('(-1 * dp.qty_layak_pakai) as net_qty'),
                DB::raw('(-1 * dp.qty_layak_pakai * COALESCE(NULLIF(dp.nilai_unit_referensi, 0), s.hpp_terakhir, 0)) as net_value'),
            ]);

        $query = DB::query()
            ->fromSub($outboundRows->unionAll($returnRows), 'm')
            ->join('barangs as b', 'b.id', '=', 'm.barang_id')
            ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
            ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
            ->whereNull('b.deleted_at');

        $this->applyItemFilters($query, $filters);

        $rows = $query
            ->select([
                'm.trx_date',
                'm.barang_id',
                'm.divisi_peminta_id',
                'm.net_qty',
                'm.net_value',
                'b.kode',
                'b.nama',
                'c.nama as kategori',
                'u.nama as satuan',
            ])
            ->orderBy('m.trx_date')
            ->orderBy('b.kode')
            ->get();

        $grouped = [];
        $foundUnassigned = false;

        foreach ($rows as $row) {
            $day = (int) Carbon::parse((string) $row->trx_date)->format('j');
            $bId = (int) $row->barang_id;
            $rawDivId = $row->divisi_peminta_id !== null ? (int) $row->divisi_peminta_id : 0;
            $divId = in_array($rawDivId, $activeDivisionIds, true) ? $rawDivId : 0;
            if ($divId === 0) {
                $foundUnassigned = true;
            }

            if (! isset($grouped[$day][$bId])) {
                $grouped[$day][$bId] = [
                    'kode' => (string) $row->kode,
                    'nama' => (string) $row->nama,
                    'kategori' => (string) ($row->kategori ?? 'Umum'),
                    'satuan' => (string) ($row->satuan ?? '—'),
                    'divisions' => [],
                    'total_qty' => 0.0,
                    'total_value' => 0.0,
                ];
            }

            $qty = (float) $row->net_qty;
            $val = (float) $row->net_value;
            $grouped[$day][$bId]['divisions'][$divId]['qty'] = ($grouped[$day][$bId]['divisions'][$divId]['qty'] ?? 0.0) + $qty;
            $grouped[$day][$bId]['divisions'][$divId]['value'] = ($grouped[$day][$bId]['divisions'][$divId]['value'] ?? 0.0) + $val;
            $grouped[$day][$bId]['total_qty'] += $qty;
            $grouped[$day][$bId]['total_value'] += $val;
        }

        if ($foundUnassigned && ! $hasUnassignedColumn) {
            $divisions[] = ['id' => 0, 'nama' => 'Tanpa Divisi'];
        }

        $sheetsByDay = [];
        for ($day = 1; $day <= $endDate->daysInMonth; $day++) {
            $dayItems = [];
            foreach ($grouped[$day] ?? [] as $item) {
                $divisionValues = [];
                foreach ($divisions as $division) {
                    $id = $division['id'];
                    $divisionValues[$id] = [
                        'qty' => round((float) ($item['divisions'][$id]['qty'] ?? 0.0), 4),
                        'value' => round((float) ($item['divisions'][$id]['value'] ?? 0.0), 2),
                    ];
                }

                $dayItems[] = [
                    'kode' => $item['kode'],
                    'nama' => $item['nama'],
                    'kategori' => $item['kategori'],
                    'satuan' => $item['satuan'],
                    'divisions' => $divisionValues,
                    'total_qty' => round($item['total_qty'], 4),
                    'total_value' => round($item['total_value'], 2),
                ];
            }

            $sheetsByDay[$day] = [
                'divisions' => $divisions,
                'items' => $dayItems,
            ];
        }

        return $sheetsByDay;
    }

    private function applyItemFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category_id'])) {
            $query->where('b.kategori_id', (int) $filters['category_id']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['b.kode', 'b.nama']);
        }
    }
}
