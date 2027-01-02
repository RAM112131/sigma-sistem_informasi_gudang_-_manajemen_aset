<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OpnameDiscrepancyReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function report(int $unitBisnisId, string $period, array $filters, bool $paginate = false): array
    {
        return $this->cache->remember($period, 'selisih', $unitBisnisId, [...$filters, 'paginated' => $paginate], function () use ($unitBisnisId, $period, $filters, $paginate): array {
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

            $opnameDetailsSub = DB::table('detail_stok_opname as d')
                ->join('stok_opnames as h', 'h.id', '=', 'd.stok_opname_id')
                ->where('h.unit_bisnis_id', $unitBisnisId)
                ->whereIn('h.status', ['disetujui', 'selesai'])
                ->whereDate('h.tanggal_opname', '>=', $start)
                ->whereDate('h.tanggal_opname', '<=', $end)
                ->whereNotNull('d.qty_fisik')
                ->select([
                    'd.barang_id',
                    'h.nomor_opname',
                    'h.status as opname_status',
                    'd.qty_sistem',
                    'd.qty_fisik',
                    'd.hpp_referensi',
                    'd.alasan_selisih',
                    'd.status_tindak_lanjut',
                ]);

            $opnameQuery = DB::table('barangs as b')
                ->join('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'b.id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId)
                        ->where('s.is_aktif', '=', true);
                })
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->leftJoinSub($opnameDetailsSub, 'od', 'od.barang_id', '=', 'b.id')
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at');
            $this->applyItemFilters($opnameQuery, $filters, 'b');

            $opnameRows = $opnameQuery
                ->select([
                    'od.nomor_opname',
                    'od.opname_status',
                    'b.kode',
                    'b.nama',
                    'c.nama as kategori',
                    'u.nama as satuan',
                    DB::raw('COALESCE(od.qty_sistem, s.qty, 0) as qty_sistem'),
                    'od.qty_fisik',
                    DB::raw('COALESCE(NULLIF(od.hpp_referensi, 0), s.hpp_terakhir, 0) as harga_satuan'),
                    'od.alasan_selisih as catatan',
                    'od.status_tindak_lanjut',
                ])
                ->selectRaw('CASE WHEN od.qty_fisik IS NOT NULL THEN (od.qty_fisik - COALESCE(od.qty_sistem, s.qty, 0)) ELSE 0 END AS selisih_qty')
                ->selectRaw('CASE WHEN od.qty_fisik IS NOT NULL THEN ((od.qty_fisik - COALESCE(od.qty_sistem, s.qty, 0)) * COALESCE(NULLIF(od.hpp_referensi, 0), s.hpp_terakhir, 0)) ELSE 0 END AS selisih_nilai');

            $opnameTotals = DB::query()
                ->fromSub(clone $opnameRows, 'opname_rows')
                ->selectRaw('COALESCE(SUM(selisih_qty), 0) AS difference_qty')
                ->selectRaw('COALESCE(SUM(selisih_nilai), 0) AS difference_value')
                ->first();

            if ($paginate) {
                $opnameItems = $opnameRows
                    ->orderBy('kode')
                    ->paginate(self::PAGE_SIZE, ['*'], 'opname_page', (int) ($filters['opname_page'] ?? 1))
                    ->withQueryString();
                $opnameItems->setCollection($opnameItems->getCollection()->map(
                    fn (object $row): array => $this->formatOpnameItem($row),
                ));
            } else {
                $opnameItems = $opnameRows
                    ->orderBy('kode')
                    ->get()
                    ->map(fn (object $row): array => $this->formatOpnameItem($row))
                    ->all();
            }

            $damagedQuery = DB::table('detail_pengembalians as dp')
                ->join('pengembalians as p', 'p.id', '=', 'dp.pengembalian_id')
                ->leftJoin('divisi_pemintas as dv', 'dv.id_divisi_peminta', '=', 'p.divisi_peminta_id')
                ->leftJoin('barangs as b', 'b.id', '=', 'dp.barang_id')
                ->leftJoin('stoks as s', static function ($join) use ($unitBisnisId): void {
                    $join->on('s.barang_id', '=', 'dp.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unitBisnisId);
                })
                ->leftJoin('kategori_barangs as c', 'c.id_kategori', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id_satuan', '=', 'b.satuan_id')
                ->where('p.unit_bisnis_id', $unitBisnisId)
                ->where('p.status', 'posted')
                ->whereDate('p.tanggal_pengembalian', '>=', $start)
                ->whereDate('p.tanggal_pengembalian', '<=', $end)
                ->where('dp.qty_rusak', '>', 0);
            $this->applyItemFilters($damagedQuery, $filters, 'b');

            $damagedRows = $damagedQuery
                ->select([
                    'p.tanggal_pengembalian as verified_at',
                    'p.nomor_pengembalian as document_number',
                    DB::raw("COALESCE(dv.nama, p.dikembalikan_oleh_nama, 'Pengembalian Unit') as source_name"),
                    'b.kode',
                    'b.nama',
                    'c.nama as kategori',
                    'u.nama as satuan',
                    'p.status as handling_status',
                    'dp.qty_rusak as damaged_qty',
                    DB::raw('COALESCE(NULLIF(dp.nilai_unit_referensi, 0), s.hpp_terakhir, 0) as hpp'),
                    DB::raw('(dp.qty_rusak * COALESCE(NULLIF(dp.nilai_unit_referensi, 0), s.hpp_terakhir, 0)) as impact_value'),
                    'dp.catatan as note',
                    DB::raw("'Pengembalian Rusak' as source_type"),
                ]);

            $damagedTotals = DB::query()
                ->fromSub(clone $damagedRows, 'damaged_rows')
                ->selectRaw('COALESCE(SUM(damaged_qty), 0) AS damaged_qty')
                ->selectRaw('COALESCE(SUM(impact_value), 0) AS damaged_value')
                ->first();

            if ($paginate) {
                $damagedItems = $damagedRows
                    ->orderByDesc('verified_at')
                    ->orderByDesc('document_number')
                    ->paginate(self::PAGE_SIZE, ['*'], 'damaged_page', (int) ($filters['damaged_page'] ?? 1))
                    ->withQueryString();
                $damagedItems->setCollection($damagedItems->getCollection()->map(
                    fn (object $row): array => $this->formatDamagedItem($row),
                ));
            } else {
                $damagedItems = $damagedRows
                    ->orderByDesc('verified_at')
                    ->orderByDesc('document_number')
                    ->get()
                    ->map(fn (object $row): array => $this->formatDamagedItem($row))
                    ->all();
            }

            return [
                'opname_items' => $opnameItems,
                'damaged_items' => $damagedItems,
                'totals' => [
                    'difference_qty' => (float) ($opnameTotals->difference_qty ?? 0),
                    'difference_value' => (float) ($opnameTotals->difference_value ?? 0),
                    'damaged_qty' => (float) ($damagedTotals->damaged_qty ?? 0),
                    'damaged_value' => (float) ($damagedTotals->damaged_value ?? 0),
                ],
            ];
        });
    }

    private function formatOpnameItem(object $row): array
    {
        $hasCount = $row->qty_fisik !== null;
        $selisih = $hasCount ? (float) $row->selisih_qty : 0.0;
        $hasilLabel = ! $hasCount
            ? 'Belum Dihitung'
            : match (true) {
                $selisih < -0.0001 => 'Kurang',
                $selisih > 0.0001 => 'Lebih',
                default => 'Sesuai',
            };
        $statusLabel = ! $hasCount
            ? 'Belum Opname'
            : match (strtolower((string) ($row->opname_status ?? ''))) {
                'disetujui' => 'Disetujui',
                'selesai' => 'Selesai',
                'draft' => 'Konsep',
                'diajukan' => 'Menunggu',
                default => ucfirst((string) ($row->opname_status ?? '—')),
            };

        return [
            'document_number' => (string) ($row->nomor_opname ?? '—'),
            'kode' => $row->kode,
            'nama' => $row->nama,
            'kategori' => $row->kategori ?? 'Umum',
            'satuan' => $row->satuan ?? '—',
            'saldo_sistem' => (float) $row->qty_sistem,
            'stok_fisik' => $hasCount ? (float) $row->qty_fisik : null,
            'hasil' => $hasilLabel,
            'selisih_qty' => $selisih,
            'hpp' => (float) $row->harga_satuan,
            'selisih_nilai' => $hasCount ? (float) $row->selisih_nilai : 0.0,
            'status_label' => $statusLabel,
            'catatan' => $row->catatan,
        ];
    }

    private function formatDamagedItem(object $row): array
    {
        $statusLabel = match (strtolower((string) ($row->handling_status ?? ''))) {
            'posted' => 'Selesai',
            'draft' => 'Konsep',
            'diperiksa' => 'Sudah Dicek',
            'reversed' => 'Dibatalkan (Koreksi)',
            'dibatalkan' => 'Dibatalkan',
            default => (string) ($row->handling_status ?? '—'),
        };

        return [
            'document_number' => $row->document_number,
            'source_name' => $row->source_name,
            'kode' => $row->kode ?? '—',
            'nama' => $row->nama ?? 'Barang tidak tersedia',
            'kategori' => $row->kategori ?? 'Umum',
            'satuan' => $row->satuan ?? '—',
            'damaged_qty' => (float) $row->damaged_qty,
            'hpp' => (float) $row->hpp,
            'impact_value' => (float) $row->impact_value,
            'handling_status' => $statusLabel,
            'note' => $row->note,
            'source_type' => $row->source_type,
        ];
    }

    private function applyItemFilters(Builder $query, array $filters, string $barangAlias): void
    {
        if (! empty($filters['category_id'])) {
            $query->where("{$barangAlias}.kategori_id", (int) $filters['category_id']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ["{$barangAlias}.kode", "{$barangAlias}.nama"]);
        }
    }
}
