<?php

declare(strict_types=1);

namespace App\Services\AdminGu\Reports;

use App\Models\MutasiStok;
use App\Services\SemanticSearchService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StockMutationReportService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private readonly ReportCache $cache,
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * @param  array{category_id?: int|string|null, search?: string|null, page?: int}  $filters
     * @return array<string, mixed>
     */
    public function report(string $period, array $filters, bool $paginate = true, ?int $unitBisnisId = null): array
    {
        return $this->cache->remember($period, 'mutasi', $unitBisnisId ?? 0, [...$filters, 'paginated' => $paginate], function () use ($period, $filters, $paginate, $unitBisnisId): array {
            $start = $period.'-01';
            $end = Carbon::parse($start)->endOfMonth()->toDateString();
            $aggregate = $this->movementAggregate($start, $end, $unitBisnisId);
            $hpp = $this->latestHpp($end, $unitBisnisId);

            $query = DB::table('barangs as b')
                ->leftJoin('kategori_barangs as c', 'c.id', '=', 'b.kategori_id')
                ->leftJoin('satuans as u', 'u.id', '=', 'b.satuan_id')
                ->leftJoinSub($aggregate, 'm', 'm.barang_id', '=', 'b.id')
                ->leftJoinSub($hpp, 'hpp', 'hpp.barang_id', '=', 'b.id')
                ->where('b.scope', 'unit_bisnis')
                ->where('b.is_aktif', true)
                ->whereNull('b.deleted_at');

            $this->applyItemFilters($query, $filters);

            $totals = (clone $query)
                ->selectRaw('COALESCE(SUM(COALESCE(m.opening_qty, 0)), 0) AS saldo_awal')
                ->selectRaw('COALESCE(SUM(COALESCE(m.store_qty, 0)), 0) AS masuk_store')
                ->selectRaw('COALESCE(SUM(COALESCE(m.purchase_qty, 0)), 0) AS masuk_beli_umum')
                ->selectRaw('COALESCE(SUM(COALESCE(m.out_qty, 0)), 0) AS keluar_bersih')
                ->selectRaw('COALESCE(SUM(COALESCE(m.opname_qty, 0)), 0) AS selisih_opname')
                ->selectRaw('COALESCE(SUM(COALESCE(m.opening_qty, 0) + COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) - COALESCE(m.out_qty, 0) + COALESCE(m.opname_qty, 0)), 0) AS saldo_akhir')
                ->selectRaw('COALESCE(SUM((COALESCE(m.opening_qty, 0) + COALESCE(m.store_qty, 0) + COALESCE(m.purchase_qty, 0) - COALESCE(m.out_qty, 0) + COALESCE(m.opname_qty, 0)) * COALESCE(hpp.hpp, b.harga_satuan, 0)), 0) AS nilai_stok')
                ->first();

            $itemsQuery = (clone $query)
                ->select([
                    'b.id',
                    'b.kode',
                    'b.nama',
                    DB::raw('COALESCE(hpp.hpp, b.harga_satuan, 0) AS hpp'),
                    'c.nama as kategori',
                    'u.nama as satuan',
                    'm.opening_qty',
                    'm.store_qty',
                    'm.purchase_qty',
                    'm.out_qty',
                    'm.opname_qty',
                ])
                ->orderBy('b.kode');
            $itemsPage = $paginate
                ? $itemsQuery->paginate(self::PAGE_SIZE)->withQueryString()
                : null;
            $rows = $itemsPage?->getCollection() ?? $itemsQuery->get();

            $items = $rows->map(static function (object $row): array {
                $opening = round((float) ($row->opening_qty ?? 0), 3);
                $store = round((float) ($row->store_qty ?? 0), 3);
                $purchase = round((float) ($row->purchase_qty ?? 0), 3);
                $out = round((float) ($row->out_qty ?? 0), 3);
                $opname = round((float) ($row->opname_qty ?? 0), 3);
                $hpp = (float) ($row->hpp ?? 0);
                $closing = round($opening + $store + $purchase - $out + $opname, 3);

                return [
                    'kode' => $row->kode,
                    'nama' => $row->nama,
                    'satuan' => $row->satuan ?? '—',
                    'kategori' => $row->kategori ?? 'Umum',
                    'saldo_awal' => $opening,
                    'masuk_store' => $store,
                    'masuk_beli_umum' => $purchase,
                    'keluar_bersih' => $out,
                    'selisih_opname' => $opname,
                    'saldo_akhir' => $closing,
                    'hpp' => $hpp,
                    'nilai_stok' => round($closing * $hpp, 2),
                ];
            });
            if ($itemsPage !== null) {
                $itemsPage->setCollection($items);
                $items = $itemsPage;
            } else {
                $items = $items->all();
            }

            return [
                'items' => $items,
                'totals' => [
                    'saldo_awal' => (float) $totals->saldo_awal,
                    'masuk_store' => (float) $totals->masuk_store,
                    'masuk_beli_umum' => (float) $totals->masuk_beli_umum,
                    'keluar_bersih' => (float) $totals->keluar_bersih,
                    'selisih_opname' => (float) $totals->selisih_opname,
                    'saldo_akhir' => (float) $totals->saldo_akhir,
                    'nilai_stok' => (float) $totals->nilai_stok,
                ],
            ];
        });
    }

    /**
     * Aggregate the immutable ledger into report buckets.
     */
    private function movementAggregate(string $start, string $end, ?int $unitBisnisId): Builder
    {
        return DB::table('mutasi_stoks')
            ->where('status', MutasiStok::STATUS_POSTED)
            ->where('tanggal', '<=', $end)
            ->when($unitBisnisId !== null, static fn (Builder $query): Builder => $query->where('unit_bisnis_id', $unitBisnisId))
            ->select('barang_id')
            ->selectRaw(
                'SUM(CASE WHEN jenis_mutasi = ? THEN qty_perubahan WHEN tanggal < ? THEN qty_perubahan ELSE 0 END) AS opening_qty',
                [MutasiStok::JENIS_STOK_AWAL, $start],
            )
            ->selectRaw(
                'SUM(CASE WHEN tanggal >= ? AND jenis_mutasi = ? THEN qty_perubahan ELSE 0 END) AS store_qty',
                [$start, MutasiStok::JENIS_TRANSFER_MASUK],
            )
            ->selectRaw(
                'SUM(CASE WHEN tanggal >= ? AND jenis_mutasi IN (?, ?, ?) THEN qty_perubahan ELSE 0 END) AS purchase_qty',
                [$start, MutasiStok::JENIS_MASUK, MutasiStok::JENIS_RETUR, MutasiStok::JENIS_REVERSAL],
            )
            ->selectRaw(
                'SUM(CASE WHEN tanggal >= ? AND jenis_mutasi IN (?, ?, ?) AND qty_perubahan < 0 THEN -qty_perubahan ELSE 0 END) AS out_qty',
                [$start, MutasiStok::JENIS_KELUAR, MutasiStok::JENIS_TRANSFER_KELUAR, MutasiStok::JENIS_REVERSAL],
            )
            ->selectRaw(
                'SUM(CASE WHEN tanggal >= ? AND jenis_mutasi = ? THEN qty_perubahan ELSE 0 END) AS opname_qty',
                [$start, MutasiStok::JENIS_OPNAME],
            )
            ->groupBy('barang_id');
    }

    /**
     * Latest posted HPP per item up to the end of the period.
     */
    private function latestHpp(string $end, ?int $unitBisnisId): Builder
    {
        $latest = DB::table('mutasi_stoks')
            ->where('status', MutasiStok::STATUS_POSTED)
            ->where('tanggal', '<=', $end)
            ->when($unitBisnisId !== null, static fn (Builder $query): Builder => $query->where('unit_bisnis_id', $unitBisnisId))
            ->select('barang_id')
            ->selectRaw('MAX(id) AS latest_id')
            ->groupBy('barang_id');

        return DB::table('mutasi_stoks as lm')
            ->joinSub($latest, 'latest_movement', 'latest_movement.latest_id', '=', 'lm.id')
            ->select('lm.barang_id', 'lm.harga_satuan as hpp');
    }

    /**
     * @param  array{category_id?: int|string|null, search?: string|null}  $filters
     */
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
