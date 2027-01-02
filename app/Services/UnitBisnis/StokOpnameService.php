<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailStokOpname;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\StokOpname;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\ReportCache;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\StokService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StokOpnameService
{
    public const array PAGE_SIZES = [10, 20];

    public const int DEFAULT_PAGE_SIZE = 20;

    public function __construct(
        private readonly StokService $stokService,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly ?SemanticSearchService $semanticSearch = null,
        private readonly ?StockLedgerService $stockLedgerService = null,
        private readonly ?DailyHppCalculationService $dailyHppService = null,
        private readonly ?ReportCache $reportCache = null,
    ) {}

    public static function defaultPeriod(): string
    {
        return now()->startOfMonth()->format('Y-m');
    }

    public function availablePeriods(): array
    {
        $currentMonth = now()->startOfMonth();

        return collect(range(0, 11))
            ->map(static fn (int $monthsBack): string => $currentMonth
                ->copy()
                ->subMonthsNoOverflow($monthsBack)
                ->format('Y-m'))
            ->all();
    }

    public function getPageData(array $filters, User $user): array
    {
        $unit = $this->unitFor($user);
        $periode = $filters['periode'] ?? self::defaultPeriod();
        $periodStart = $this->periodStart($periode);

        $opname = StokOpname::query()
            ->with(['approvedBy:id,name', 'keputusanOleh:id,name'])
            ->where('unit_bisnis_id', $unit->id)
            ->whereDate('periode', $periodStart->toDateString())
            ->first();

        $query = Barang::query()
            ->with('satuan:id_satuan,nama')
            ->join('stoks as unit_stok', static function (JoinClause $join) use ($unit): void {
                $join->on('unit_stok.barang_id', '=', 'barangs.id')
                    ->where('unit_stok.unit_bisnis_id', '=', $unit->id)
                    ->where('unit_stok.is_aktif', '=', true);
            })
            ->select([
                'barangs.*',
                'unit_stok.qty as unit_stok_qty',
                'unit_stok.hpp_terakhir as unit_stok_hpp',
            ])
            ->where('barangs.is_aktif', true);

        if ($opname !== null) {
            $query->leftJoin('detail_stok_opname as opname_detail', function (JoinClause $join) use ($opname): void {
                $join->on('opname_detail.barang_id', '=', 'barangs.id')
                    ->where('opname_detail.stok_opname_id', '=', $opname->getKey());
            })->addSelect([
                'opname_detail.qty_sistem as opname_qty_sistem',
                'opname_detail.qty_fisik as opname_qty_fisik',
                'opname_detail.updated_at as opname_updated_at',
                'opname_detail.alasan_selisih as opname_catatan',
            ]);
        }

        $search = trim($filters['q'] ?? '');
        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['barangs.kode', 'barangs.nama']);
        }

        $status = $filters['status'] ?? 'semua';
        if ($status !== 'semua') {
            if ($opname === null) {
                if ($status !== 'belum') {
                    $query->whereRaw('1 = 0');
                }
            } else {
                $query->whereExists(function ($details) use ($opname, $status): void {
                    $details->selectRaw('1')
                        ->from('detail_stok_opname as filter_detail')
                        ->whereColumn('filter_detail.barang_id', 'barangs.id')
                        ->where('filter_detail.stok_opname_id', $opname->getKey());

                    match ($status) {
                        'belum' => $details->whereNull('filter_detail.qty_fisik'),
                        'sesuai' => $details->whereNotNull('filter_detail.qty_fisik')
                            ->whereColumn('filter_detail.qty_fisik', '=', 'filter_detail.qty_sistem'),
                        'kurang' => $details->whereNotNull('filter_detail.qty_fisik')
                            ->whereColumn('filter_detail.qty_fisik', '<', 'filter_detail.qty_sistem'),
                        'lebih' => $details->whereNotNull('filter_detail.qty_fisik')
                            ->whereColumn('filter_detail.qty_fisik', '>', 'filter_detail.qty_sistem'),
                        default => null,
                    };
                });
            }
        }

        $query->orderBy('barangs.nama')->orderBy('barangs.id');
        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PAGE_SIZE);
        $items = $query->paginate($perPage)->withQueryString();

        $items->through(function (Barang $barang) use ($opname): array {
            $isApplied = in_array($opname?->status, ['disetujui', 'selesai', 'diterapkan'], true);
            $isSnapshotReady = $isApplied || $barang->opname_qty_fisik !== null;
            $saldoSistem = $opname !== null && $barang->opname_qty_sistem !== null && $isSnapshotReady
                ? (float) $barang->opname_qty_sistem
                : round(max(0.0, (float) ($barang->unit_stok_qty ?? 0)), 4);
            $hppUnit = round(max(0.0, (float) ($barang->unit_stok_hpp ?? 0)), 6);
            $qtyFisik = $opname !== null && $barang->opname_qty_fisik !== null
                ? (float) $barang->opname_qty_fisik
                : null;
            $qtySelisih = $qtyFisik === null || ! $isSnapshotReady
                ? null
                : round($qtyFisik - $saldoSistem, 4);
            $snapshotAt = $qtyFisik !== null && ($barang->opname_updated_at ?? null) !== null
                ? Carbon::parse($barang->opname_updated_at)
                : $opname?->snapshot_at;

            return [
                'barang' => $barang,
                'saldo_sistem' => $saldoSistem,
                'qty_fisik' => $qtyFisik,
                'qty_sistem_at' => $snapshotAt,
                'snapshot_fresh' => $isApplied || $snapshotAt !== null,
                'needs_snapshot' => ! $isApplied && $qtyFisik !== null && $snapshotAt === null,
                'qty_selisih' => $qtySelisih,
                'nilai_selisih' => $qtySelisih === null
                    ? null
                    : round($qtySelisih * $hppUnit, 2),
                'catatan' => $opname !== null ? (string) ($barang->opname_catatan ?? '') : '',
                'status' => $this->statusFor($qtySelisih),
            ];
        });

        $isCurrentPeriod = $periode === self::defaultPeriod();
        $isEditable = $opname !== null
            ? in_array($opname->status, ['draft', 'ditolak'], true)
            : $isCurrentPeriod;

        return [
            'opname' => $opname,
            'items' => $items,
            'metrics' => $this->metrics($opname, $unit),
            'period' => $periode,
            'periodLabel' => $periodStart->locale('id')->translatedFormat('F Y'),
            'periodOptions' => $this->selectablePeriodOptions($unit, $periode),
            'isCurrentPeriod' => $isCurrentPeriod,
            'isEditable' => $isEditable,
            'pageSizes' => self::PAGE_SIZES,
            'filters' => [
                'status' => $status,
                'q' => $search,
                'per_page' => $perPage,
            ],
        ];
    }

    public function getDraftsPageData(User $user): array
    {
        $unit = $this->unitFor($user);
        $drafts = StokOpname::query()
            ->with('unitBisnis:id,nama')
            ->withCount([
                'details',
                'details as counted_details_count' => static fn (Builder $query): Builder => $query
                    ->whereNotNull('qty_fisik'),
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'draft')
            ->orderByDesc('periode')
            ->orderByDesc('updated_at')
            ->paginate(15);

        return [
            'drafts' => $drafts,
            'activeUnit' => $unit,
        ];
    }

    public function getReviewPageData(User $user): array
    {
        $unit = $this->unitFor($user);
        $opnames = StokOpname::query()
            ->with([
                'dibuatOleh:id,name',
                'keputusanOleh:id,name',
                'approvedBy:id,name',
            ])
            ->withCount([
                'details',
                'details as selisih_count' => static fn (Builder $query): Builder => $query
                    ->whereRaw('ABS(selisih_qty) > 0.0001'),
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->whereIn('status', ['diajukan', 'selesai', 'ditolak'])
            ->orderByRaw("CASE WHEN status = 'diajukan' THEN 0 ELSE 1 END")
            ->orderByDesc('periode')
            ->orderByDesc('id')
            ->paginate(15);

        $pendingIds = $opnames->getCollection()
            ->where('status', 'diajukan')
            ->pluck('id')
            ->all();

        $driftedByOpname = [];
        if ($pendingIds !== []) {
            $driftedRows = DB::table('detail_stok_opname as d')
                ->leftJoin('stoks as s', static function (JoinClause $join) use ($unit): void {
                    $join->on('s.barang_id', '=', 'd.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unit->getKey());
                })
                ->whereIn('d.stok_opname_id', $pendingIds)
                ->whereRaw('ABS(COALESCE(s.qty, 0) - d.qty_sistem) > 0.0001')
                ->groupBy('d.stok_opname_id')
                ->selectRaw('d.stok_opname_id, COUNT(*) as drifted_count')
                ->get();

            foreach ($driftedRows as $row) {
                $driftedByOpname[(int) $row->stok_opname_id] = (int) $row->drifted_count;
            }
        }

        $opnames->getCollection()->each(static function (StokOpname $opname) use ($driftedByOpname): void {
            $opname->setAttribute('drifted_count', $driftedByOpname[(int) $opname->getKey()] ?? 0);
        });

        return ['opnames' => $opnames];
    }

    public function getReviewShowPageData(User $user, StokOpname $targetOpname, array $filters = []): array
    {
        $unit = $this->unitFor($user);
        $opname = StokOpname::query()
            ->with([
                'unitBisnis:id,nama',
                'dibuatOleh:id,name',
                'keputusanOleh:id,name',
                'approvedBy:id,name',
            ])
            ->withCount([
                'details',
                'details as selisih_count' => static fn (Builder $query): Builder => $query
                    ->whereRaw('ABS(selisih_qty) > 0.0001'),
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->whereIn('status', ['diajukan', 'disetujui', 'selesai', 'ditolak'])
            ->findOrFail($targetOpname->getKey());

        $isPending = $opname->status === 'diajukan';
        $driftedCount = 0;
        if ($isPending) {
            $driftedCount = (int) DB::table('detail_stok_opname as d')
                ->leftJoin('stoks as s', static function (JoinClause $join) use ($unit): void {
                    $join->on('s.barang_id', '=', 'd.barang_id')
                        ->where('s.unit_bisnis_id', '=', $unit->getKey());
                })
                ->where('d.stok_opname_id', $opname->getKey())
                ->whereRaw('ABS(COALESCE(s.qty, 0) - d.qty_sistem) > 0.0001')
                ->count();
        }

        $selisihCount = (int) ($opname->selisih_count ?? 0);
        $defaultScope = $selisihCount > 0 ? 'selisih' : 'semua';
        $scope = in_array($filters['scope'] ?? null, ['selisih', 'semua'], true)
            ? (string) $filters['scope']
            : $defaultScope;
        $search = trim((string) ($filters['q'] ?? ''));
        $perPage = in_array((int) ($filters['per_page'] ?? 25), [25, 50], true)
            ? (int) ($filters['per_page'] ?? 25)
            : 25;

        $query = DetailStokOpname::query()
            ->join('barangs', 'barangs.id', '=', 'detail_stok_opname.barang_id')
            ->leftJoin('stoks as live_stok', static function (JoinClause $join) use ($unit): void {
                $join->on('live_stok.barang_id', '=', 'detail_stok_opname.barang_id')
                    ->where('live_stok.unit_bisnis_id', '=', $unit->getKey());
            })
            ->where('detail_stok_opname.stok_opname_id', $opname->getKey())
            ->select([
                'detail_stok_opname.id',
                'detail_stok_opname.barang_id',
                'barangs.kode as barang_kode',
                'barangs.nama as barang_nama',
                'detail_stok_opname.qty_sistem',
                'detail_stok_opname.qty_fisik',
                'detail_stok_opname.selisih_qty',
                'detail_stok_opname.hpp_referensi',
                'detail_stok_opname.alasan_selisih',
                DB::raw('COALESCE(live_stok.qty, 0) as qty_terkini'),
            ]);

        if ($scope === 'selisih') {
            $query->where(static function (Builder $builder) use ($isPending): void {
                $builder->whereRaw('ABS(detail_stok_opname.selisih_qty) > 0.0001');
                if ($isPending) {
                    $builder->orWhereRaw('ABS(COALESCE(live_stok.qty, 0) - detail_stok_opname.qty_sistem) > 0.0001');
                }
            });
        }

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['barangs.kode', 'barangs.nama']);
        }

        $details = $query
            ->orderBy('barangs.nama')
            ->orderBy('detail_stok_opname.id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'opname' => $opname,
            'details' => $details,
            'driftedCount' => $driftedCount,
            'filters' => [
                'q' => $search,
                'scope' => $scope,
                'per_page' => $perPage,
            ],
        ];
    }

    public function getReviewDetails(User $user, StokOpname $submittedOpname, array $filters = []): array
    {
        $unit = $this->unitFor($user);
        $opname = StokOpname::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->whereIn('status', ['diajukan', 'disetujui', 'selesai', 'ditolak'])
            ->findOrFail($submittedOpname->getKey());

        $isPending = $opname->status === 'diajukan';
        $search = trim((string) ($filters['q'] ?? ''));
        $scope = ($filters['scope'] ?? 'selisih') === 'semua' ? 'semua' : 'selisih';
        $perPage = min(100, max(10, (int) ($filters['per_page'] ?? 25)));

        $query = DetailStokOpname::query()
            ->join('barangs', 'barangs.id', '=', 'detail_stok_opname.barang_id')
            ->leftJoin('stoks as live_stok', static function (JoinClause $join) use ($unit): void {
                $join->on('live_stok.barang_id', '=', 'detail_stok_opname.barang_id')
                    ->where('live_stok.unit_bisnis_id', '=', $unit->getKey());
            })
            ->where('detail_stok_opname.stok_opname_id', $opname->getKey())
            ->select([
                'detail_stok_opname.id',
                'detail_stok_opname.barang_id',
                'barangs.kode as barang_kode',
                'barangs.nama as barang_nama',
                'detail_stok_opname.qty_sistem',
                'detail_stok_opname.qty_fisik',
                'detail_stok_opname.selisih_qty',
                'detail_stok_opname.hpp_referensi',
                'detail_stok_opname.alasan_selisih',
                DB::raw('COALESCE(live_stok.qty, 0) as qty_terkini'),
            ]);

        if ($scope === 'selisih') {
            $query->where(static function (Builder $builder) use ($isPending): void {
                $builder->whereRaw('ABS(detail_stok_opname.selisih_qty) > 0.0001');
                if ($isPending) {
                    $builder->orWhereRaw('ABS(COALESCE(live_stok.qty, 0) - detail_stok_opname.qty_sistem) > 0.0001');
                }
            });
        }

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['barangs.kode', 'barangs.nama']);
        }

        $paginator = $query
            ->orderBy('barangs.nama')
            ->orderBy('detail_stok_opname.id')
            ->paginate($perPage);

        $rows = [];
        foreach ($paginator->items() as $idx => $detail) {
            $qtySistem = round((float) $detail->qty_sistem, 4);
            $qtyTerkini = round((float) $detail->qty_terkini, 4);
            $hasDrift = $isPending && abs($qtyTerkini - $qtySistem) > 0.0001;
            $rows[] = [
                'no' => ($paginator->firstItem() ?? 1) + $idx,
                'kode' => (string) $detail->barang_kode,
                'nama' => (string) $detail->barang_nama,
                'qty_sistem' => $qtySistem,
                'qty_fisik' => $detail->qty_fisik !== null ? round((float) $detail->qty_fisik, 4) : null,
                'selisih_qty' => round((float) $detail->selisih_qty, 4),
                'qty_terkini' => $qtyTerkini,
                'has_saldo_drift' => $hasDrift,
                'alasan' => (string) ($detail->alasan_selisih ?? ''),
            ];
        }

        return [
            'rows' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
                'per_page' => $paginator->perPage(),
            ],
        ];
    }

    public function opnameForExport(User $user, StokOpname $targetOpname): StokOpname
    {
        $unit = $this->unitFor($user);

        return StokOpname::query()
            ->with(['unitBisnis:id,nama'])
            ->where('unit_bisnis_id', $unit->getKey())
            ->whereIn('status', ['diajukan', 'disetujui', 'selesai', 'ditolak'])
            ->findOrFail($targetOpname->getKey());
    }

    public function getAdjustmentsPageData(User $user): array
    {
        $unit = $this->unitFor($user);
        $opnames = StokOpname::query()
            ->with([
                'keputusanOleh:id,name',
                'details.barang:id,kode,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->whereIn('status', ['selesai', 'ditolak'])
            ->orderByDesc('keputusan_at')
            ->orderByDesc('id')
            ->paginate(15);

        return ['opnames' => $opnames];
    }

    public function saveDraft(
        User $user,
        string $periode,
        array $items,
        ?int $snapshotBarangId = null,
    ): StokOpname {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);

        return DB::transaction(function () use ($user, $unit, $periodStart, $items, $snapshotBarangId): StokOpname {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('stok_opname_'.$unit->id.'_'.$periodStart->toDateString())]);
            }
            $opname = $this->draftFor($periodStart, $unit, (int) $user->getKey());
            $systemBalances = [];
            if ($snapshotBarangId !== null) {
                $qty = Stok::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('barang_id', $snapshotBarangId)
                    ->where('is_aktif', true)
                    ->value('qty');
                $systemBalances[$snapshotBarangId] = round(max(0.0, (float) ($qty ?? 0)), 4);
            }
            $this->saveItems($opname, $items, $snapshotBarangId, $systemBalances);

            return $opname;
        }, attempts: 3);
    }

    public function submit(User $user, string $periode, array $items): StokOpname
    {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);

        $completed = DB::transaction(function () use ($user, $unit, $periodStart, $items): StokOpname {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('stok_opname_'.$unit->id.'_'.$periodStart->toDateString())]);
            }
            $opname = $this->draftFor($periodStart, $unit, (int) $user->getKey());
            $this->saveItems($opname, $items);

            $details = $opname->details()->with('barang')->lockForUpdate()->get();
            if ($details->isEmpty() || $details->contains(static fn (DetailStokOpname $detail): bool => $detail->qty_fisik === null)) {
                throw ValidationException::withMessages([
                    'items' => 'Semua barang harus memiliki hitungan fisik sebelum opname diselesaikan.',
                ]);
            }

            foreach ($details as $detail) {
                if ((float) $detail->qty_fisik !== (float) $detail->qty_sistem && trim((string) $detail->alasan_selisih) === '') {
                    throw ValidationException::withMessages([
                        'items' => "Catatan selisih wajib diisi untuk barang {$detail->barang?->kode}.",
                    ]);
                }
            }

            $hasDiscrepancy = $details->contains(
                static fn (DetailStokOpname $detail): bool => abs((float) $detail->qty_fisik - (float) $detail->qty_sistem) > 0.0001,
            );

            $now = now();
            $opname->update([
                'diajukan_at' => $now,
                'dihitung_oleh' => $user->getKey(),
            ]);

            $note = $hasDiscrepancy
                ? 'Diselesaikan langsung oleh Admin Gudang Umum.'
                : 'Otomatis selesai: seluruh hitungan fisik sesuai dengan saldo sistem (selisih 0).';

            return $this->postOpnameAdjustments(
                unit: $unit,
                opname: $opname,
                details: $details,
                user: $user,
                tanggalOpname: $now->toDateString(),
                decisionNote: $note,
                errorKey: 'items',
            );
        }, attempts: 3);

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit((int) $unit->id);

        return $completed;
    }

    public function approve(User $user, StokOpname $submittedOpname, ?string $decisionNote = null): StokOpname
    {
        $unit = $this->unitFor($user);

        $approved = DB::transaction(function () use ($user, $unit, $submittedOpname, $decisionNote): StokOpname {
            $opname = StokOpname::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($submittedOpname->getKey());

            if ($opname->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'opname' => 'Hanya pengajuan opname yang menunggu keputusan yang dapat disetujui.',
                ]);
            }

            if (
                ((int) ($opname->dihitung_oleh ?? 0) === (int) $user->getKey())
                || ((int) ($opname->dicatat_oleh ?? 0) === (int) $user->getKey())
            ) {
                throw ValidationException::withMessages([
                    'opname' => 'Pembuat atau petugas hitung opname tidak dapat menyetujui penyesuaiannya sendiri (prinsip pemisahan tugas).',
                ]);
            }

            $details = $opname->details()->with('barang')->lockForUpdate()->get();
            if ($details->isEmpty() || $details->contains(static fn (DetailStokOpname $detail): bool => $detail->qty_fisik === null)) {
                throw ValidationException::withMessages([
                    'opname' => 'Pengajuan opname belum memiliki hitungan fisik lengkap.',
                ]);
            }

            foreach ($details as $detail) {
                if ((float) $detail->qty_fisik !== (float) $detail->qty_sistem && trim((string) $detail->alasan_selisih) === '') {
                    throw ValidationException::withMessages([
                        'opname' => "Catatan selisih wajib diisi untuk barang {$detail->barang?->kode}.",
                    ]);
                }
            }

            $tanggalOpname = Carbon::parse($opname->diajukan_at ?? $opname->tanggal_opname ?? now())->toDateString();

            return $this->postOpnameAdjustments(
                unit: $unit,
                opname: $opname,
                details: $details,
                user: $user,
                tanggalOpname: $tanggalOpname,
                decisionNote: $decisionNote,
                errorKey: 'opname',
            );
        }, attempts: 3);

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit((int) $unit->id);

        return $approved;
    }

    /**
     * Post stock adjustments, recalculate daily HPP, and mark the opname session completed.
     *
     * @param  Collection<int, DetailStokOpname>  $details
     */
    private function postOpnameAdjustments(
        UnitBisnis $unit,
        StokOpname $opname,
        Collection $details,
        User $user,
        string $tanggalOpname,
        ?string $decisionNote = null,
        string $errorKey = 'opname',
    ): StokOpname {
        $hppService = $this->dailyHppService ?? app(DailyHppCalculationService::class);
        $ledgerService = $this->stockLedgerService ?? app(StockLedgerService::class);
        $hppService->assertPeriodOpen($unit->id, $tanggalOpname);

        $barangIds = $details->pluck('barang_id')->map(static fn (mixed $id): int => (int) $id)->unique()->all();
        $lockedStocks = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('barang_id', $barangIds)
            ->lockForUpdate()
            ->get(['barang_id', 'qty'])
            ->keyBy('barang_id');

        $drifted = [];
        foreach ($details as $detail) {
            $snapshotQty = round((float) $detail->qty_sistem, 4);
            $currentQty = round((float) ($lockedStocks->get($detail->barang_id)?->qty ?? 0), 4);
            if (abs($currentQty - $snapshotQty) > 0.0001) {
                $code = $detail->barang?->kode ?? "#{$detail->barang_id}";
                $drifted[] = "{$code} (snapshot {$snapshotQty} → saldo terkini {$currentQty})";
            }
        }

        if ($drifted !== []) {
            $preview = implode(', ', array_slice($drifted, 0, 5));
            $suffix = count($drifted) > 5 ? ' dan '.(count($drifted) - 5).' barang lainnya' : '';
            throw ValidationException::withMessages([
                $errorKey => "Saldo stok berubah sejak snapshot opname untuk: {$preview}{$suffix}. Lakukan hitung ulang agar transaksi berjalan tidak tertimpa.",
            ]);
        }

        $adjustedBarangIds = [];

        foreach ($details as $detail) {
            $selisih = round((float) $detail->qty_fisik - (float) $detail->qty_sistem, 4);

            if (abs($selisih) > 0.0001 && $detail->barang instanceof Barang) {
                $ledgerService->recordAdjustment(
                    unit: $unit,
                    barang: $detail->barang,
                    deltaQty: $selisih,
                    jenisMutasi: MutasiStok::JENIS_OPNAME,
                    tanggal: $tanggalOpname,
                    referensiType: StokOpname::class,
                    referensiId: (int) $opname->getKey(),
                    referensiDetailId: (int) $detail->getKey(),
                    catatan: $detail->alasan_selisih ?: "Penyesuaian opname {$opname->nomor_opname}",
                    userId: (int) $user->getKey(),
                );
                $adjustedBarangIds[] = $detail->barang->id;
                $detail->update(['status_tindak_lanjut' => 'disesuaikan']);
            } else {
                $detail->update(['status_tindak_lanjut' => 'sesuai']);
            }
        }

        foreach (array_unique($adjustedBarangIds) as $barangId) {
            $hppService->recalculateDailyBucket($unit, (int) $barangId, $tanggalOpname, (int) $user->getKey());
        }

        $opname->update([
            'status' => 'selesai',
            'tanggal_opname' => $tanggalOpname,
            'keputusan_oleh' => $user->getKey(),
            'keputusan_at' => now(),
            'catatan_keputusan' => trim((string) $decisionNote) ?: null,
            'approved_by' => $user->getKey(),
            'approved_at' => now(),
            'posted_by' => $user->getKey(),
            'posted_at' => now(),
        ]);

        StokService::clearWarehouseCache('unit_bisnis', $unit->id);

        return $opname->fresh();
    }

    public function reject(User $user, StokOpname $submittedOpname, string $reason): StokOpname
    {
        $unit = $this->unitFor($user);

        return DB::transaction(function () use ($user, $unit, $submittedOpname, $reason): StokOpname {
            $opname = StokOpname::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($submittedOpname->getKey());

            if ($opname->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'opname' => 'Hanya pengajuan opname yang menunggu keputusan yang dapat ditolak.',
                ]);
            }

            $opname->update([
                'status' => 'ditolak',
                'keputusan_oleh' => $user->getKey(),
                'keputusan_at' => now(),
                'catatan_keputusan' => trim($reason),
            ]);

            return $opname->fresh();
        }, attempts: 3);
    }

    public function resetDraft(string $periode, User $user): void
    {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);

        DB::transaction(function () use ($periodStart, $unit): void {
            $opname = StokOpname::query()
                ->where('unit_bisnis_id', $unit->id)
                ->whereDate('periode', $periodStart->toDateString())
                ->lockForUpdate()
                ->first();

            if ($opname === null) {
                return;
            }

            $this->ensureDraft($opname);
            $opname->details()->update([
                'qty_fisik' => null,
                'selisih_qty' => 0,
                'alasan_selisih' => null,
            ]);
        }, attempts: 3);
    }

    public function deleteDraft(User $user, StokOpname $draftOpname): StokOpname
    {
        $unit = $this->unitFor($user);

        return DB::transaction(function () use ($unit, $draftOpname): StokOpname {
            $opname = StokOpname::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($draftOpname->getKey());

            if ($opname->status !== 'draft') {
                throw ValidationException::withMessages([
                    'opname' => 'Hanya draf opname yang dapat dihapus.',
                ]);
            }

            $snapshot = clone $opname;
            $opname->details()->delete();
            $opname->delete();

            return $snapshot;
        }, attempts: 3);
    }

    public function appliedOpname(string $periode, User $user): StokOpname
    {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);
        $opname = StokOpname::query()
            ->with(['unitBisnis:id,nama', 'details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id_satuan,nama'])
            ->where('unit_bisnis_id', $unit->id)
            ->whereDate('periode', $periodStart->toDateString())
            ->whereIn('status', ['diajukan', 'disetujui', 'selesai'])
            ->first();

        abort_if($opname === null, 404, 'Dokumen PDF tersedia untuk opname yang sudah diajukan atau selesai.');

        return $opname;
    }

    private function periodStart(string $periode): Carbon
    {
        abort_unless(in_array($periode, $this->availablePeriods(), true), 422, 'Periode opname tidak valid.');

        return Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfDay();
    }

    private function draftFor(Carbon $periodStart, UnitBisnis $unit, int $userId): StokOpname
    {
        $opname = StokOpname::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereDate('periode', $periodStart->toDateString())
            ->lockForUpdate()
            ->first();

        if ($opname !== null) {
            if ($opname->status === 'ditolak') {
                $opname->update([
                    'status' => 'draft',
                    'diajukan_at' => null,
                ]);
            }
            $this->ensureDraft($opname);

            return $opname;
        }

        if ($periodStart->format('Y-m') !== self::defaultPeriod()) {
            throw ValidationException::withMessages([
                'periode' => 'Draf opname baru hanya dapat dibuat untuk periode bulan berjalan.',
            ]);
        }

        $barangs = Barang::query()
            ->join('stoks as unit_stok', static function (JoinClause $join) use ($unit): void {
                $join->on('unit_stok.barang_id', '=', 'barangs.id')
                    ->where('unit_stok.unit_bisnis_id', '=', $unit->id)
                    ->where('unit_stok.is_aktif', '=', true);
            })
            ->where('barangs.is_aktif', true)
            ->orderBy('barangs.id')
            ->get([
                'barangs.id',
                'barangs.kode',
                'barangs.nama',
                'barangs.satuan_id',
                'unit_stok.qty as unit_stok_qty',
                'unit_stok.hpp_terakhir as unit_stok_hpp',
            ]);

        $opname = StokOpname::query()->create([
            'nomor_opname' => 'SO-'.$periodStart->format('Ym').'-'.strtoupper(substr(bin2hex(random_bytes(2)), 0, 4)),
            'unit_bisnis_id' => $unit->id,
            'tanggal_opname' => now(),
            'periode' => $periodStart->toDateString(),
            'jenis_opname' => 'periodik',
            'status' => 'draft',
            'snapshot_at' => now(),
            'dicatat_oleh' => $userId,
        ]);

        foreach ($barangs->chunk(250) as $chunk) {
            $rows = $chunk->map(static fn (Barang $barang): array => [
                'stok_opname_id' => $opname->getKey(),
                'barang_id' => $barang->getKey(),
                'qty_sistem' => round(max(0.0, (float) ($barang->unit_stok_qty ?? 0)), 4),
                'hpp_referensi' => round(max(0.0, (float) ($barang->unit_stok_hpp ?? 0)), 6),
                'selisih_qty' => 0,
                'status_tindak_lanjut' => 'belum',
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            if ($rows !== []) {
                DetailStokOpname::query()->insert($rows);
            }
        }

        return $opname;
    }

    private function unitFor(User $user): UnitBisnis
    {
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');

        if (! $unit instanceof UnitBisnis) {
            throw ValidationException::withMessages([
                'unit_bisnis' => 'Unit bisnis aktif tidak ditemukan untuk pengguna ini.',
            ]);
        }

        return $unit;
    }

    private function saveItems(
        StokOpname $opname,
        array $items,
        ?int $snapshotBarangId = null,
        array $systemBalances = [],
    ): void {
        $barangIds = collect($items)->pluck('barang_id')->map(static fn (mixed $id): int => (int) $id);
        $details = $opname->details()
            ->whereIn('barang_id', $barangIds)
            ->lockForUpdate()
            ->get()
            ->keyBy('barang_id');

        if ($details->count() !== $barangIds->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Ada barang yang tidak termasuk dalam lembar opname periode dan gudang ini.',
            ]);
        }

        if ($snapshotBarangId !== null && ! $details->has($snapshotBarangId)) {
            throw ValidationException::withMessages([
                'items' => 'Barang yang dipilih untuk menyimpan snapshot tidak termasuk dalam draf ini.',
            ]);
        }

        foreach ($items as $item) {
            $barangId = (int) $item['barang_id'];
            $detail = $details->get($barangId);
            $qtyFisik = $item['qty_fisik'] ?? null;
            $qtySistem = $snapshotBarangId === $barangId && array_key_exists($barangId, $systemBalances)
                ? (float) $systemBalances[$barangId]
                : (float) $detail->qty_sistem;
            $selisihQty = $qtyFisik !== null ? round((float) $qtyFisik - $qtySistem, 4) : 0.0;
            $attributes = [
                'qty_sistem' => $qtySistem,
                'qty_fisik' => $qtyFisik,
                'selisih_qty' => $selisihQty,
                'nilai_selisih' => round($selisihQty * (float) ($detail->hpp_referensi ?? 0), 4),
                'alasan_selisih' => trim((string) ($item['catatan'] ?? '')) ?: null,
            ];

            $detail->update($attributes);
        }
    }

    private function quantityChanged(string|int|float|null $currentQuantity, string|int|float|null $newQuantity): bool
    {
        if ($currentQuantity === null || $newQuantity === null) {
            return $currentQuantity !== $newQuantity;
        }

        return round((float) $currentQuantity, 3) !== round((float) $newQuantity, 3);
    }

    private function ensureDraft(StokOpname $opname): void
    {
        if ($opname->status !== 'draft') {
            throw ValidationException::withMessages([
                'periode' => 'Opname periode ini sudah diterapkan dan tidak dapat diubah.',
            ]);
        }
    }

    private function balanceFor(int|string $barangId, array $totals): float
    {
        return round(max(
            0,
            (float) ($totals['awal'][$barangId] ?? 0)
                + (float) ($totals['masuk'][$barangId] ?? 0)
                - (float) ($totals['keluar'][$barangId] ?? 0),
        ), 3);
    }

    private function metrics(?StokOpname $opname, UnitBisnis $unit): array
    {
        if ($opname === null) {
            $total = Stok::query()
                ->join('barangs', 'barangs.id', '=', 'stoks.barang_id')
                ->where('stoks.unit_bisnis_id', $unit->id)
                ->where('stoks.is_aktif', true)
                ->where('barangs.is_aktif', true)
                ->whereNull('barangs.deleted_at')
                ->count();

            return [
                ...$this->emptyMetrics(),
                'total' => $total,
                'belum' => $total,
            ];
        }

        $row = DB::table('detail_stok_opname')
            ->where('stok_opname_id', $opname->getKey())
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN qty_fisik IS NOT NULL THEN 1 END) AS dihitung')
            ->selectRaw('SUM(CASE WHEN qty_fisik IS NOT NULL AND qty_fisik = qty_sistem THEN 1 ELSE 0 END) AS sesuai')
            ->selectRaw('SUM(CASE WHEN qty_fisik IS NOT NULL AND qty_fisik < qty_sistem THEN 1 ELSE 0 END) AS kurang')
            ->selectRaw('SUM(CASE WHEN qty_fisik IS NOT NULL AND qty_fisik > qty_sistem THEN 1 ELSE 0 END) AS lebih')
            ->selectRaw('SUM(CASE WHEN qty_fisik IS NOT NULL AND qty_fisik < qty_sistem THEN (qty_fisik - qty_sistem) * COALESCE(hpp_referensi, 0) ELSE 0 END) AS nilai_kurang')
            ->selectRaw('SUM(CASE WHEN qty_fisik IS NOT NULL AND qty_fisik > qty_sistem THEN (qty_fisik - qty_sistem) * COALESCE(hpp_referensi, 0) ELSE 0 END) AS nilai_lebih')
            ->selectRaw('SUM(CASE WHEN qty_fisik IS NOT NULL THEN (qty_fisik - qty_sistem) * COALESCE(hpp_referensi, 0) ELSE 0 END) AS nilai_bersih')
            ->selectRaw('0 AS needs_snapshot')
            ->first();

        $total = (int) $row->total;
        $dihitung = (int) $row->dihitung;
        $isDraft = $opname->status === 'draft';

        return [
            'total' => $total,
            'dihitung' => $dihitung,
            'belum' => $total - $dihitung,
            'needs_snapshot' => $isDraft ? (int) $row->needs_snapshot : 0,
            'sesuai' => (int) $row->sesuai,
            'kurang' => (int) $row->kurang,
            'lebih' => (int) $row->lebih,
            'nilai_kurang' => (float) $row->nilai_kurang,
            'nilai_lebih' => (float) $row->nilai_lebih,
            'nilai_bersih' => (float) $row->nilai_bersih,
            'progress' => $total === 0 ? 0.0 : round($dihitung / $total * 100, 1),
            'akurasi' => $dihitung === 0 ? 0.0 : round((int) $row->sesuai / $dihitung * 100, 1),
        ];
    }

    private function emptyMetrics(): array
    {
        return [
            'total' => 0,
            'dihitung' => 0,
            'belum' => 0,
            'needs_snapshot' => 0,
            'sesuai' => 0,
            'kurang' => 0,
            'lebih' => 0,
            'nilai_kurang' => 0.0,
            'nilai_lebih' => 0.0,
            'nilai_bersih' => 0.0,
            'progress' => 0.0,
            'akurasi' => 0.0,
        ];
    }

    private function statusFor(?float $selisih): string
    {
        return match (true) {
            $selisih === null => 'belum',
            $selisih < 0 => 'kurang',
            $selisih > 0 => 'lebih',
            default => 'sesuai',
        };
    }

    private function periodOptionLabels(): array
    {
        return collect($this->availablePeriods())
            ->mapWithKeys(static function (string $period): array {
                $date = Carbon::createFromFormat('Y-m-d', $period.'-01');

                return [$period => $date->locale('id')->translatedFormat('F Y')];
            })
            ->all();
    }

    private function selectablePeriodOptions(UnitBisnis $unit, string $selectedPeriod): array
    {
        $existingPeriods = StokOpname::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->pluck('periode')
            ->filter()
            ->map(static fn (mixed $date): string => Carbon::parse($date)->format('Y-m'))
            ->all();

        $allowed = collect([self::defaultPeriod(), $selectedPeriod, ...$existingPeriods])
            ->unique()
            ->filter(fn (string $period): bool => in_array($period, $this->availablePeriods(), true))
            ->sortDesc()
            ->values();

        return $allowed
            ->mapWithKeys(static function (string $period): array {
                $date = Carbon::createFromFormat('Y-m-d', $period.'-01');

                return [$period => $date->locale('id')->translatedFormat('F Y')];
            })
            ->all();
    }
}
