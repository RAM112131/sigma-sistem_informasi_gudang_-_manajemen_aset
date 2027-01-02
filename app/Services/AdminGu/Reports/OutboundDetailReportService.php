<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class OutboundDetailReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = true): array
    {
        return $this->cache->remember($period, 'pengeluaran', $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate): array {
            $monthStart = Carbon::parse($period.'-01');
            $selectedDay = isset($filters['day']) && $filters['day'] !== '' ? (int) $filters['day'] : null;
            if ($selectedDay !== null) {
                $clampedDay = min(max(1, $selectedDay), (int) $monthStart->daysInMonth);
                $dayDate = $monthStart->copy()->day($clampedDay)->toDateString();
                $start = $dayDate.' 00:00:00';
                $end = $dayDate.' 23:59:59';
            } else {
                $start = $monthStart->toDateString().' 00:00:00';
                $end = $monthStart->copy()->endOfMonth()->toDateString().' 23:59:59';
            }

            $query = DB::table('detail_pengeluarans as d')
                ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
                ->leftJoin('barangs as b', 'b.id', '=', 'd.barang_id')
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', DB::raw('COALESCE(d.satuan_id, b.satuan_id)'))
                ->leftJoin('divisi_pemintas as div', 'div.id_divisi_peminta', '=', 'd.divisi_peminta_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'd.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->where('h.unit_bisnis_id', $unitBisnisId)
                ->where('h.status', 'posted')
                ->whereDate('h.tanggal_pengeluaran', '>=', substr($start, 0, 10))
                ->whereDate('h.tanggal_pengeluaran', '<=', substr($end, 0, 10));

            $this->applyFilters($query, $filters);

            $hppExpr = 'COALESCE(NULLIF(d.hpp_unit_saat_transaksi, 0), NULLIF(s.hpp_terakhir, 0), 0)';
            $valueExpr = "COALESCE(NULLIF(d.nilai_pengeluaran, 0), COALESCE(d.qty, 0) * {$hppExpr})";

            $totalsRow = (clone $query)
                ->selectRaw('COUNT(DISTINCT h.id) AS total_docs')
                ->selectRaw('COUNT(DISTINCT d.divisi_peminta_id) AS total_divisions')
                ->selectRaw('COALESCE(SUM(COALESCE(d.qty, 0)), 0) AS total_qty')
                ->selectRaw("COALESCE(SUM({$valueExpr}), 0) AS total_value")
                ->first();

            $itemsQuery = (clone $query)
                ->select([
                    'd.id as detail_id',
                    'h.id as pengeluaran_id',
                    'h.nomor_pengeluaran',
                    'h.tanggal_pengeluaran',
                    'b.kode as barang_kode',
                    'b.nama as barang_nama',
                    'c.nama as kategori_nama',
                    'u.nama as satuan_nama',
                    'div.nama as divisi_nama',
                    'd.qty',
                    'd.keterangan_detail',
                ])
                ->selectRaw("{$hppExpr} AS hpp_unit")
                ->selectRaw("{$valueExpr} AS total_nilai")
                ->orderByDesc('h.tanggal_pengeluaran')
                ->orderByDesc('h.id')
                ->orderBy('d.id');

            $page = $paginate
                ? $itemsQuery->paginate(self::PAGE_SIZE)->withQueryString()
                : null;
            $rows = $page?->getCollection() ?? $itemsQuery->get();

            $items = $rows->map(static fn (object $row): array => [
                'detail_id' => (int) $row->detail_id,
                'pengeluaran_id' => (int) $row->pengeluaran_id,
                'tanggal' => Carbon::parse((string) $row->tanggal_pengeluaran)->format('d/m/Y'),
                'nomor_pengeluaran' => (string) $row->nomor_pengeluaran,
                'kode' => (string) ($row->barang_kode ?? '—'),
                'nama' => (string) ($row->barang_nama ?? '—'),
                'kategori' => (string) ($row->kategori_nama ?? 'Umum'),
                'satuan' => (string) ($row->satuan_nama ?? '—'),
                'divisi' => (string) ($row->divisi_nama ?: '—'),
                'qty' => (float) ($row->qty ?? 0),
                'hpp' => (float) ($row->hpp_unit ?? 0),
                'total_nilai' => (float) ($row->total_nilai ?? 0),
                'keterangan' => trim((string) ($row->keterangan_detail ?? '')),
                'url' => route('unit-bisnis.admin-gu.transaksi.pengeluaran.show', ['pengeluaran' => $row->pengeluaran_id]),
            ]);

            if ($page !== null) {
                $page->setCollection($items);
                $items = $page;
            } else {
                $items = $items->all();
            }

            return [
                'items' => $items,
                'totals' => [
                    'total_docs' => (int) ($totalsRow->total_docs ?? 0),
                    'total_divisions' => (int) ($totalsRow->total_divisions ?? 0),
                    'total_qty' => (float) ($totalsRow->total_qty ?? 0),
                    'total_value' => (float) ($totalsRow->total_value ?? 0),
                ],
            ];
        });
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
                ->applyTextSearchColumns($query, $search, ['b.kode', 'b.nama', 'h.nomor_pengeluaran', 'div.nama', 'd.keterangan_detail']);
        }
    }
}
