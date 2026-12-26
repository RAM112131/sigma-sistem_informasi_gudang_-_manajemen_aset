<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailStokOpname;
use App\Models\MutasiStok;
use App\Models\StokOpname;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\StokService;
use Illuminate\Database\Eloquent\Builder;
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
            ->where('unit_bisnis_id', $unit->id)
            ->where('periode', $periodStart->toDateString())
            ->first();

        $query = Barang::query()
            ->with('satuan:id_satuan,nama')
            ->select('barangs.*')
            ->where('barangs.is_aktif', true)
            ->whereHas('stoks', fn (Builder $stock): Builder => $stock
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true));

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
        $liveBalanceIds = $items->getCollection()
            ->filter(static fn (Barang $barang): bool => $opname === null
                || ($opname->status === 'draft' && $barang->opname_qty_fisik === null))
            ->modelKeys();
        $liveStockTotals = $liveBalanceIds !== []
            ? $this->stokService->totals($liveBalanceIds, 'unit_bisnis', unitBisnisId: $unit->id)
            : ['awal' => collect(), 'masuk' => collect(), 'keluar' => collect()];

        $items->through(function (Barang $barang) use ($opname, $liveStockTotals): array {
            $isApplied = $opname?->status === 'selesai';
            $isSnapshotReady = $isApplied || $barang->opname_qty_fisik !== null;
            $saldoSistem = $opname !== null && $barang->opname_qty_sistem !== null && $isSnapshotReady
                ? (float) $barang->opname_qty_sistem
                : $this->balanceFor($barang->getKey(), $liveStockTotals);
            $qtyFisik = $opname !== null && $barang->opname_qty_fisik !== null
                ? (float) $barang->opname_qty_fisik
                : null;
            $qtySelisih = $qtyFisik === null || ! $isSnapshotReady
                ? null
                : round($qtyFisik - $saldoSistem, 3);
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
                    : round($qtySelisih * (float) ($barang->harga_satuan ?? 0), 2),
                'catatan' => $opname !== null ? (string) ($barang->opname_catatan ?? '') : '',
                'status' => $this->statusFor($qtySelisih),
            ];
        });

        return [
            'opname' => $opname,
            'items' => $items,
            'metrics' => $this->metrics($opname, $unit->id),
            'period' => $periode,
            'periodLabel' => $periodStart->locale('id')->translatedFormat('F Y'),
            'periodOptions' => $this->periodOptionLabels(),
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

        return ['drafts' => $drafts];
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
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('stok_opname_'.$periodStart->toDateString())]);
            }
            $opname = $this->draftFor($periodStart, $unit, (int) $user->getKey());
            $systemBalances = [];
            if ($snapshotBarangId !== null) {
                $stockTotals = $this->stokService->totals([$snapshotBarangId], 'unit_bisnis', unitBisnisId: $unit->id);
                $systemBalances[$snapshotBarangId] = $this->balanceFor($snapshotBarangId, $stockTotals);
            }
            $this->saveItems($opname, $items, $snapshotBarangId, $systemBalances);

            return $opname;
        }, attempts: 3);
    }

    public function getReviewPageData(User $user): array
    {
        $unit = $this->unitFor($user);
        $opnames = StokOpname::query()
            ->with([
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
                'dibuatOleh:id,name',
            ])
            ->withCount([
                'details',
                'details as counted_details_count' => static fn (Builder $query): Builder => $query
                    ->whereNotNull('qty_fisik'),
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'diajukan')
            ->orderByDesc('diajukan_at')
            ->orderByDesc('id')
            ->paginate(15);

        return ['opnames' => $opnames];
    }

    public function getAdjustmentPageData(User $user): array
    {
        $unit = $this->unitFor($user);
        $opnames = StokOpname::query()
            ->with([
                'details.barang:id,kode,nama',
                'keputusanOleh:id,name',
                'approvedBy:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('status', ['selesai', 'ditolak'])
            ->orderByDesc('keputusan_at')
            ->orderByDesc('id')
            ->paginate(15);

        return ['opnames' => $opnames];
    }

    public function submit(User $user, string $periode, array $items): StokOpname
    {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);

        return DB::transaction(function () use ($user, $unit, $periodStart, $items): StokOpname {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('stok_opname_'.$periodStart->toDateString())]);
            }

            $opname = $this->draftFor($periodStart, $unit, (int) $user->getKey());
            $this->saveItems($opname, $items);
            $details = $opname->details()->with('barang')->lockForUpdate()->get();

            if ($details->isEmpty() || $details->contains(static fn (DetailStokOpname $detail): bool => $detail->qty_fisik === null)) {
                throw ValidationException::withMessages([
                    'items' => 'Hitung jumlah fisik untuk setiap barang sebelum mengajukan opname.',
                ]);
            }

            foreach ($details as $detail) {
                if ((float) $detail->qty_fisik !== (float) $detail->qty_sistem
                    && trim((string) $detail->alasan_selisih) === '') {
                    throw ValidationException::withMessages([
                        'items' => "Alasan selisih wajib diisi untuk barang {$detail->barang?->kode}.",
                    ]);
                }

                $detail->update(['status_tindak_lanjut' => 'diajukan']);
            }

            $opname->update([
                'status' => 'diajukan',
                'diajukan_at' => now(),
            ]);

            return $opname->fresh();
        }, attempts: 3);
    }

    public function approve(User $user, StokOpname $opname, ?string $note = null): StokOpname
    {
        $unit = $this->unitFor($user);

        return DB::transaction(function () use ($user, $unit, $opname, $note): StokOpname {
            $locked = StokOpname::query()
                ->whereKey($opname->getKey())
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'opname' => 'Hanya opname berstatus diajukan yang dapat disetujui.',
                ]);
            }

            $details = $locked->details()->with('barang')->lockForUpdate()->get();
            if ($details->isEmpty() || $details->contains(static fn (DetailStokOpname $detail): bool => $detail->qty_fisik === null)) {
                throw ValidationException::withMessages([
                    'opname' => 'Seluruh hitungan fisik harus lengkap sebelum keputusan persetujuan.',
                ]);
            }

            $tanggalPenyesuaian = now()->toDateString();
            $hppService = $this->dailyHppService ?? app(DailyHppCalculationService::class);
            $ledgerService = $this->stockLedgerService ?? app(StockLedgerService::class);
            $hppService->assertPeriodOpen($unit->getKey(), $tanggalPenyesuaian);
            $adjustedBarangIds = [];

            foreach ($details as $detail) {
                $selisih = round((float) $detail->qty_fisik - (float) $detail->qty_sistem, 4);

                if (abs($selisih) > 0.0001 && $detail->barang instanceof Barang) {
                    $ledgerService->recordAdjustment(
                        unit: $unit,
                        barang: $detail->barang,
                        deltaQty: $selisih,
                        jenisMutasi: MutasiStok::JENIS_OPNAME,
                        tanggal: $tanggalPenyesuaian,
                        referensiType: StokOpname::class,
                        referensiId: (int) $locked->getKey(),
                        referensiDetailId: (int) $detail->getKey(),
                        catatan: $detail->alasan_selisih ?: "Penyesuaian opname {$locked->nomor_opname}",
                        userId: (int) $user->getKey(),
                        hargaSatuan: (float) $detail->hpp_referensi,
                    );
                    $adjustedBarangIds[] = $detail->barang->id;
                }

                $detail->update([
                    'status_tindak_lanjut' => abs($selisih) > 0.0001 ? 'disesuaikan' : 'sesuai',
                ]);
            }

            foreach (array_unique($adjustedBarangIds) as $barangId) {
                $hppService->recalculateDailyBucket(
                    $unit,
                    (int) $barangId,
                    $tanggalPenyesuaian,
                    (int) $user->getKey(),
                );
            }

            $locked->update([
                'status' => 'selesai',
                'keputusan_oleh' => $user->getKey(),
                'keputusan_at' => now(),
                'catatan_keputusan' => trim((string) $note) ?: null,
                'approved_by' => $user->getKey(),
                'approved_at' => now(),
                'posted_by' => $user->getKey(),
                'posted_at' => now(),
            ]);

            StokService::clearWarehouseCache('unit_bisnis', $unit->getKey());

            return $locked->fresh();
        }, attempts: 3);
    }

    public function reject(User $user, StokOpname $opname, string $reason): StokOpname
    {
        $unit = $this->unitFor($user);

        return DB::transaction(function () use ($user, $unit, $opname, $reason): StokOpname {
            $locked = StokOpname::query()
                ->whereKey($opname->getKey())
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'opname' => 'Hanya opname berstatus diajukan yang dapat ditolak.',
                ]);
            }

            $locked->update([
                'status' => 'ditolak',
                'keputusan_oleh' => $user->getKey(),
                'keputusan_at' => now(),
                'catatan_keputusan' => trim($reason),
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }

    public function resetDraft(string $periode, User $user): void
    {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);

        DB::transaction(function () use ($periodStart, $unit): void {
            $opname = StokOpname::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('periode', $periodStart->toDateString())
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

    public function appliedOpname(string $periode, User $user): StokOpname
    {
        $periodStart = $this->periodStart($periode);
        $unit = $this->unitFor($user);
        $opname = StokOpname::query()
            ->with(['unitBisnis:id,nama', 'details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id_satuan,nama'])
            ->where('unit_bisnis_id', $unit->id)
            ->where('periode', $periodStart->toDateString())
            ->where('status', 'selesai')
            ->first();

        abort_if($opname === null, 404, 'Berita acara tersedia setelah penyesuaian diterapkan.');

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
            ->where('periode', $periodStart->toDateString())
            ->lockForUpdate()
            ->first();

        if ($opname !== null) {
            $this->ensureDraft($opname);

            return $opname;
        }

        $barangs = Barang::query()
            ->with('satuan:id_satuan,nama')
            ->where('is_aktif', true)
            ->whereHas('stoks', fn (Builder $stock): Builder => $stock
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true))
            ->orderBy('id')
            ->get(['id', 'kode', 'nama', 'satuan_id', 'harga_satuan']);
        $stockTotals = $this->stokService->totals($barangs->modelKeys(), 'unit_bisnis', unitBisnisId: $unit->id);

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
            $rows = $chunk->map(fn (Barang $barang): array => [
                'stok_opname_id' => $opname->getKey(),
                'barang_id' => $barang->getKey(),
                'qty_sistem' => $this->balanceFor($barang->getKey(), $stockTotals),
                'hpp_referensi' => (float) ($barang->harga_satuan ?? 0),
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

    private function metrics(?StokOpname $opname, int $unitBisnisId): array
    {
        if ($opname === null) {
            return [
                ...$this->emptyMetrics(),
                'total' => Barang::query()
                    ->where('is_aktif', true)
                    ->whereHas('stoks', fn (Builder $stock): Builder => $stock
                        ->where('unit_bisnis_id', $unitBisnisId)
                        ->where('is_aktif', true))
                    ->count(),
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
}
