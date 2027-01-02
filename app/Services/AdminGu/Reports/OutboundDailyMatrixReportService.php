<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class OutboundDailyMatrixReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'pengeluaran_matrix', $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate): array {
            $startDate = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();
            $endDate = $startDate->copy()->endOfMonth();
            $daysInMonth = $endDate->daysInMonth;
            $start = $startDate->toDateString();
            $end = $endDate->toDateString();

            $startDateTime = $start.' 00:00:00';
            $endDateTime = $end.' 23:59:59';

            $baseQuery = DB::table('detail_pengeluarans as d')
                ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
                ->join('barangs as b', 'b.id', '=', 'd.barang_id')
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'd.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->where('h.unit_bisnis_id', $unitBisnisId)
                ->where('h.status', 'posted')
                ->whereDate('h.tanggal_pengeluaran', '>=', $start)
                ->whereDate('h.tanggal_pengeluaran', '<=', $end);

            $this->applyFilters($baseQuery, $filters);

            $valueExpr = 'COALESCE(NULLIF(d.nilai_pengeluaran, 0), COALESCE(d.qty, 0) * COALESCE(NULLIF(d.hpp_unit_saat_transaksi, 0), s.hpp_terakhir, 0))';

            $dailyRows = (clone $baseQuery)
                ->select([
                    'd.barang_id',
                    'h.tanggal_pengeluaran as trx_date',
                ])
                ->selectRaw('COALESCE(SUM(COALESCE(d.qty, 0)), 0) AS total_qty')
                ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
                ->groupBy('d.barang_id', 'h.tanggal_pengeluaran')
                ->get();

            $columnTotals = [];
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $columnTotals[$day] = ['qty' => 0.0, 'value' => 0.0];
            }

            $grandQty = 0.0;
            $grandValue = 0.0;
            $matrixByBarang = [];
            foreach ($dailyRows as $row) {
                $bId = (int) $row->barang_id;
                $day = (int) Carbon::parse((string) $row->trx_date)->format('j');
                $qty = round((float) $row->total_qty, 4);
                $val = round((float) $row->total_value, 2);

                $matrixByBarang[$bId][$day] = [
                    'qty' => $qty,
                    'value' => $val,
                    'price' => $qty > 0 ? round($val / $qty, 2) : 0.0,
                ];
                $columnTotals[$day]['qty'] += $qty;
                $columnTotals[$day]['value'] += $val;
                $grandQty += $qty;
                $grandValue += $val;
            }

            $itemQuery = (clone $baseQuery)
                ->select([
                    'b.id',
                    'b.kode',
                    'b.nama',
                    'c.nama as kategori',
                    'u.nama as satuan',
                ])
                ->selectRaw('COALESCE(SUM(COALESCE(d.qty, 0)), 0) AS total_qty')
                ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
                ->groupBy('b.id', 'b.kode', 'b.nama', 'c.nama', 'u.nama')
                ->orderBy('b.kode');

            $page = $paginate
                ? $itemQuery->paginate(self::PAGE_SIZE, ['*'], 'page', (int) ($filters['page'] ?? 1))->withQueryString()
                : null;
            $rows = $page?->getCollection() ?? $itemQuery->get();

            $items = $rows->map(static function (object $row) use ($daysInMonth, $matrixByBarang): array {
                $bId = (int) $row->id;
                $days = [];
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $days[$day] = $matrixByBarang[$bId][$day] ?? ['qty' => 0.0, 'value' => 0.0, 'price' => 0.0];
                }

                return [
                    'barang_id' => $bId,
                    'kode' => $row->kode,
                    'nama' => $row->nama,
                    'kategori' => $row->kategori ?? 'Umum',
                    'satuan' => $row->satuan ?? '—',
                    'days' => $days,
                    'total_qty' => round((float) $row->total_qty, 4),
                    'total_value' => round((float) $row->total_value, 2),
                ];
            });

            if ($page instanceof LengthAwarePaginator) {
                $page->setCollection($items);
                $itemsResult = $page;
            } else {
                $itemsResult = $items->all();
            }

            return [
                'days_in_month' => $daysInMonth,
                'period' => $period,
                'items' => $itemsResult,
                'column_totals' => $columnTotals,
                'totals' => [
                    'qty' => round($grandQty, 4),
                    'value' => round($grandValue, 2),
                ],
            ];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function drillDown(int $unitBisnisId, int $barangId, string $tanggal, ?int $divisionId = null): array
    {
        return DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->leftJoin('divisi_pemintas as div', 'div.id_divisi_peminta', '=', 'd.divisi_peminta_id')
            ->leftJoin('satuans as u', 'u.id_satuan', '=', 'd.satuan_id')
            ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                $join->on('s.barang_id', '=', 'd.barang_id')
                    ->where('s.unit_bisnis_id', '=', $unitBisnisId);
            })
            ->where('h.unit_bisnis_id', $unitBisnisId)
            ->where('h.status', 'posted')
            ->where('d.barang_id', $barangId)
            ->whereDate('h.tanggal_pengeluaran', $tanggal)
            ->when($divisionId !== null, static fn (Builder $query): Builder => $query->where('d.divisi_peminta_id', $divisionId))
            ->orderBy('h.id')
            ->orderBy('d.id')
            ->get([
                'd.id as detail_id',
                'h.id as pengeluaran_id',
                'h.nomor_pengeluaran',
                'h.tanggal_pengeluaran',
                'div.nama as area_nama',
                'd.qty',
                'u.nama as satuan',
                'd.hpp_unit_saat_transaksi',
                'd.nilai_pengeluaran',
                's.hpp_terakhir',
                'd.kategori_penggunaan',
                'd.keterangan_detail',
            ])
            ->map(static function (object $row): array {
                $qty = round((float) $row->qty, 4);
                $hpp = (float) ($row->hpp_unit_saat_transaksi ?? 0) > 0
                    ? (float) $row->hpp_unit_saat_transaksi
                    : (float) ($row->hpp_terakhir ?? 0);
                $nilai = (float) ($row->nilai_pengeluaran ?? 0) > 0
                    ? (float) $row->nilai_pengeluaran
                    : $qty * $hpp;

                return [
                    'detail_id' => (int) $row->detail_id,
                    'pengeluaran_id' => (int) $row->pengeluaran_id,
                    'nomor_pengeluaran' => (string) $row->nomor_pengeluaran,
                    'tanggal' => Carbon::parse((string) $row->tanggal_pengeluaran)->format('d/m/Y'),
                    'area' => $row->area_nama ?: 'Tanpa Divisi',
                    'qty' => $qty,
                    'satuan' => $row->satuan ?? '',
                    'hpp' => round($hpp, 2),
                    'nilai' => round($nilai, 2),
                    'kategori_penggunaan' => $row->kategori_penggunaan ? ucfirst(str_replace('_', ' ', (string) $row->kategori_penggunaan)) : '—',
                    'keterangan' => $row->keterangan_detail ?: '—',
                    'url' => route('unit-bisnis.admin-gu.transaksi.pengeluaran.show', (int) $row->pengeluaran_id),
                ];
            })
            ->all();
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category_id'])) {
            $query->where('b.kategori_id', (int) $filters['category_id']);
        }

        if (! empty($filters['division_id'])) {
            $query->where('d.divisi_peminta_id', (int) $filters['division_id']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['b.kode', 'b.nama']);
        }
    }
}
