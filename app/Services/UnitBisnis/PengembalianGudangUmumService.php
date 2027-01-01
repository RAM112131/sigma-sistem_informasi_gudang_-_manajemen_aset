<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DetailPengembalian;
use App\Models\DivisiPeminta;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\ReportCache;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PengembalianGudangUmumService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
        private readonly DailyHppCalculationService $dailyHppService,
        private readonly ?ReportCache $reportCache = null,
    ) {}

    public function paginate(UnitBisnis $unit, array $filters): LengthAwarePaginator
    {
        return Pengembalian::query()
            ->with([
                'divisiPeminta:id_divisi_peminta,nama',
                'pengeluaranAsal:id,nomor_pengeluaran',
                'pencatat:id,name',
                'pemeriksa:id,name',
                'postedBy:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.kategori:id_kategori,nama',
                'details.barang.satuan:id_satuan,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('nomor_pengembalian', 'like', "%{$search}%")
                        ->orWhere('dikembalikan_oleh_nama', 'like', "%{$search}%")
                        ->orWhereHas('divisiPeminta', fn (Builder $divisi) => $divisi
                            ->where('nama', 'like', "%{$search}%"))
                        ->orWhereHas('pengeluaranAsal', fn (Builder $issue) => $issue
                            ->where('nomor_pengeluaran', 'like', "%{$search}%"))
                        ->orWhereHas('details.barang', fn (Builder $barang) => $barang
                            ->where('kode', 'like', "%{$search}%")
                            ->orWhere('nama', 'like', "%{$search}%"));
                });
            })
            ->when($filters['divisi_id'] ?? null, fn (Builder $query, mixed $divisiId) => $query
                ->where('divisi_peminta_id', (int) $divisiId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['dari'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal_pengembalian', '>=', $date))
            ->when($filters['sampai'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal_pengembalian', '<=', $date))
            ->orderByDesc('tanggal_pengembalian')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }

    public function formData(UnitBisnis $unit): array
    {
        $unitId = (int) $unit->getKey();

        $divisis = DivisiPeminta::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_divisi_peminta', 'nama']);

        $issuedRows = DetailPengeluaran::query()
            ->join('pengeluarans as p', 'p.id', '=', 'detail_pengeluarans.pengeluaran_id')
            ->join('barangs as b', 'b.id', '=', 'detail_pengeluarans.barang_id')
            ->leftJoin('kategori_barangs as kb', 'kb.id_kategori', '=', 'b.kategori_id')
            ->leftJoin('satuans as s', 's.id_satuan', '=', 'detail_pengeluarans.satuan_id')
            ->leftJoin('satuans as bs', 'bs.id_satuan', '=', 'b.satuan_id')
            ->where('p.unit_bisnis_id', $unitId)
            ->where('p.status', 'posted')
            ->whereNotNull('detail_pengeluarans.divisi_peminta_id')
            ->selectRaw('
                detail_pengeluarans.divisi_peminta_id,
                detail_pengeluarans.barang_id,
                b.kode,
                b.nama,
                COALESCE(kb.nama, \'—\') AS kategori_nama,
                COALESCE(s.nama, bs.nama, \'unit\') AS satuan_nama,
                SUM(detail_pengeluarans.qty) AS qty_keluar
            ')
            ->groupBy(
                'detail_pengeluarans.divisi_peminta_id',
                'detail_pengeluarans.barang_id',
                'b.kode',
                'b.nama',
                'kb.nama',
                's.nama',
                'bs.nama',
            )
            ->orderBy('b.nama')
            ->get();

        $returnedRows = DetailPengembalian::query()
            ->join('pengembalians as r', 'r.id', '=', 'detail_pengembalians.pengembalian_id')
            ->where('r.unit_bisnis_id', $unitId)
            ->whereIn('r.status', ['draft', 'diperiksa', 'posted'])
            ->whereNotNull('r.divisi_peminta_id')
            ->selectRaw('r.divisi_peminta_id, detail_pengembalians.barang_id, SUM(detail_pengembalians.qty_dikembalikan) AS qty_returned')
            ->groupBy('r.divisi_peminta_id', 'detail_pengembalians.barang_id')
            ->get()
            ->keyBy(static fn ($row): string => $row->divisi_peminta_id.'_'.$row->barang_id);

        // Also subtract legacy returns that only linked pengeluaran_asal_id (without divisi_peminta_id)
        $legacyReturnedByBarang = DetailPengembalian::query()
            ->join('pengembalians as r', 'r.id', '=', 'detail_pengembalians.pengembalian_id')
            ->join('detail_pengeluarans as dp', 'dp.pengeluaran_id', '=', 'r.pengeluaran_asal_id')
            ->where('r.unit_bisnis_id', $unitId)
            ->whereNull('r.divisi_peminta_id')
            ->whereIn('r.status', ['draft', 'diperiksa', 'posted'])
            ->whereColumn('dp.barang_id', 'detail_pengembalians.barang_id')
            ->whereNotNull('dp.divisi_peminta_id')
            ->selectRaw('dp.divisi_peminta_id, detail_pengembalians.barang_id, SUM(detail_pengembalians.qty_dikembalikan) AS qty_returned')
            ->groupBy('dp.divisi_peminta_id', 'detail_pengembalians.barang_id')
            ->get()
            ->keyBy(static fn ($row): string => $row->divisi_peminta_id.'_'.$row->barang_id);

        $itemsByDivisi = [];
        foreach ($issuedRows as $row) {
            $divisiId = (int) $row->divisi_peminta_id;
            $barangId = (int) $row->barang_id;
            $key = $divisiId.'_'.$barangId;

            $qtyIssued = round((float) $row->qty_keluar, 4);
            $qtyAlready = round(
                (float) ($returnedRows->get($key)?->qty_returned ?? 0)
                + (float) ($legacyReturnedByBarang->get($key)?->qty_returned ?? 0),
                4,
            );
            $qtyRemaining = max(0.0, round($qtyIssued - $qtyAlready, 4));
            if ($qtyRemaining <= 0) {
                continue;
            }

            $itemsByDivisi[$divisiId][] = [
                'barang_id' => $barangId,
                'kode' => (string) $row->kode,
                'nama' => (string) $row->nama,
                'kategori_nama' => (string) $row->kategori_nama,
                'satuan_nama' => (string) $row->satuan_nama,
                'qty_keluar' => $qtyIssued,
                'qty_sudah_kembali' => $qtyAlready,
                'qty_sisa' => $qtyRemaining,
            ];
        }

        $divisisPayload = $divisis
            ->map(static fn (DivisiPeminta $divisi): array => [
                'id' => (int) $divisi->id_divisi_peminta,
                'nama' => (string) $divisi->nama,
                'items' => array_values($itemsByDivisi[(int) $divisi->id_divisi_peminta] ?? []),
            ])
            ->values()
            ->all();

        return [
            'divisis' => $divisis,
            'divisisPayload' => $divisisPayload,
            'nomorPreview' => $this->previewNomorPengembalian($unit),
        ];
    }

    public function createAndPost(UnitBisnis $unit, User $actor, array $validated): Pengembalian
    {
        $unitId = (int) $unit->getKey();
        $divisiId = (int) $validated['divisi_peminta_id'];
        $tanggal = Carbon::parse((string) $validated['tanggal_pengembalian'])->toDateString();
        $this->dailyHppService->assertPeriodOpen($unitId, $tanggal);

        $attempt = 0;
        while (true) {
            $attempt++;

            try {
                $posted = DB::transaction(function () use ($unit, $unitId, $divisiId, $actor, $validated, $tanggal): Pengembalian {
                    $divisi = DivisiPeminta::query()
                        ->where('unit_bisnis_id', $unitId)
                        ->where('is_aktif', true)
                        ->findOrFail($divisiId);

                    // Aggregate all posted outgoing qty for this division
                    $issuedByBarang = DetailPengeluaran::query()
                        ->join('pengeluarans as p', 'p.id', '=', 'detail_pengeluarans.pengeluaran_id')
                        ->where('p.unit_bisnis_id', $unitId)
                        ->where('p.status', 'posted')
                        ->where('detail_pengeluarans.divisi_peminta_id', $divisiId)
                        ->selectRaw('detail_pengeluarans.barang_id, SUM(detail_pengeluarans.qty) AS qty_issued')
                        ->groupBy('detail_pengeluarans.barang_id')
                        ->pluck('qty_issued', 'barang_id');

                    $returnedByBarang = DetailPengembalian::query()
                        ->join('pengembalians as r', 'r.id', '=', 'detail_pengembalians.pengembalian_id')
                        ->where('r.unit_bisnis_id', $unitId)
                        ->where('r.divisi_peminta_id', $divisiId)
                        ->whereIn('r.status', ['draft', 'diperiksa', 'posted'])
                        ->selectRaw('detail_pengembalians.barang_id, SUM(detail_pengembalians.qty_dikembalikan) AS qty_returned')
                        ->groupBy('detail_pengembalians.barang_id')
                        ->pluck('qty_returned', 'barang_id');

                    $legacyReturnedByBarang = DetailPengembalian::query()
                        ->join('pengembalians as r', 'r.id', '=', 'detail_pengembalians.pengembalian_id')
                        ->join('detail_pengeluarans as dp', 'dp.pengeluaran_id', '=', 'r.pengeluaran_asal_id')
                        ->where('r.unit_bisnis_id', $unitId)
                        ->whereNull('r.divisi_peminta_id')
                        ->where('dp.divisi_peminta_id', $divisiId)
                        ->whereIn('r.status', ['draft', 'diperiksa', 'posted'])
                        ->whereColumn('dp.barang_id', 'detail_pengembalians.barang_id')
                        ->selectRaw('detail_pengembalians.barang_id, SUM(detail_pengembalians.qty_dikembalikan) AS qty_returned')
                        ->groupBy('detail_pengembalians.barang_id')
                        ->pluck('qty_returned', 'barang_id');

                    $requestedByBarang = [];
                    foreach ($validated['items'] as $index => $item) {
                        $barangId = (int) $item['barang_id'];
                        $qtyReturned = round((float) $item['qty_dikembalikan'], 4);
                        $kondisi = strtolower((string) ($item['kondisi'] ?? ''));

                        if (! in_array($kondisi, ['layak', 'rusak'], true)) {
                            throw ValidationException::withMessages([
                                "items.{$index}.kondisi" => 'Status pengembalian harus layak atau rusak.',
                            ]);
                        }

                        if (! isset($issuedByBarang[$barangId]) || (float) $issuedByBarang[$barangId] <= 0) {
                            throw ValidationException::withMessages([
                                "items.{$index}.barang_id" => "Barang belum pernah dikeluarkan ke divisi {$divisi->nama}.",
                            ]);
                        }

                        $requestedByBarang[$barangId] = round(($requestedByBarang[$barangId] ?? 0) + $qtyReturned, 4);
                    }

                    $barangIds = array_keys($requestedByBarang);
                    $barangsById = Barang::query()->whereIn('id', $barangIds)->get()->keyBy('id');

                    foreach ($requestedByBarang as $barangId => $qtyRequested) {
                        $qtyIssued = (float) ($issuedByBarang[$barangId] ?? 0);
                        $qtyAlreadyReturned = (float) ($returnedByBarang[$barangId] ?? 0)
                            + (float) ($legacyReturnedByBarang[$barangId] ?? 0);
                        $qtyRemaining = max(0.0, round($qtyIssued - $qtyAlreadyReturned, 4));

                        if ($qtyRequested > $qtyRemaining + 0.0001) {
                            $barangName = $barangsById->get($barangId)?->nama ?? 'Barang';
                            throw ValidationException::withMessages([
                                'items' => "{$barangName}: qty pengembalian melebihi sisa yang dapat dikembalikan oleh {$divisi->nama} ({$qtyRemaining}).",
                            ]);
                        }
                    }

                    // Auto-pick latest posted pengeluaran (LIFO) for HPP reference per barang
                    $latestDetailsByBarang = [];
                    $sourcePengeluaranIds = [];
                    foreach ($barangIds as $barangId) {
                        $latestDetail = DetailPengeluaran::query()
                            ->with('pengeluaran:id,tanggal_pengeluaran,hpp_unit_snapshot')
                            ->join('pengeluarans as p', 'p.id', '=', 'detail_pengeluarans.pengeluaran_id')
                            ->where('p.unit_bisnis_id', $unitId)
                            ->where('p.status', 'posted')
                            ->where('detail_pengeluarans.divisi_peminta_id', $divisiId)
                            ->where('detail_pengeluarans.barang_id', $barangId)
                            ->orderByDesc('p.tanggal_pengeluaran')
                            ->orderByDesc('p.id')
                            ->orderByDesc('detail_pengeluarans.id')
                            ->select('detail_pengeluarans.*')
                            ->first();

                        if ($latestDetail instanceof DetailPengeluaran) {
                            $latestDetailsByBarang[$barangId] = $latestDetail;
                            $sourcePengeluaranIds[] = (int) $latestDetail->pengeluaran_id;
                        }
                    }

                    $explicitIssueId = ! empty($validated['pengeluaran_asal_id'])
                        ? (int) $validated['pengeluaran_asal_id']
                        : null;
                    $resolvedIssueId = $explicitIssueId
                        ?? ($sourcePengeluaranIds !== [] ? $sourcePengeluaranIds[0] : null);

                    $header = Pengembalian::query()->create([
                        'nomor_pengembalian' => $this->reserveNomorPengembalian($unit, now()),
                        'unit_bisnis_id' => $unitId,
                        'divisi_peminta_id' => $divisiId,
                        'pengeluaran_asal_id' => $resolvedIssueId,
                        'tanggal_pengembalian' => $tanggal,
                        'dikembalikan_oleh_nama' => $validated['dikembalikan_oleh_nama'] ?? $divisi->nama,
                        'dicatat_oleh' => $actor->getKey(),
                        'diperiksa_oleh' => $actor->getKey(),
                        'posted_by' => $actor->getKey(),
                        'posted_at' => now(),
                        'status' => 'posted',
                        'catatan' => $validated['catatan'] ?? null,
                    ]);

                    $affectedBarangIds = [];

                    foreach ($validated['items'] as $item) {
                        $barangId = (int) $item['barang_id'];
                        $barang = $barangsById->get($barangId);
                        /** @var DetailPengeluaran|null $latestDetail */
                        $latestDetail = $latestDetailsByBarang[$barangId] ?? null;
                        $qtyReturned = round((float) $item['qty_dikembalikan'], 4);
                        $kondisi = strtolower((string) $item['kondisi']);
                        $qtyUsable = $kondisi === 'layak' ? $qtyReturned : 0.0;
                        $qtyDamaged = $kondisi === 'rusak' ? $qtyReturned : 0.0;
                        $unitValue = (float) (
                            $latestDetail?->hpp_unit_saat_transaksi
                            ?? $latestDetail?->hpp_unit_snapshot
                            ?? $latestDetail?->pengeluaran?->hpp_unit_snapshot
                            ?? 0
                        );

                        $detail = DetailPengembalian::query()->create([
                            'pengembalian_id' => $header->getKey(),
                            'barang_id' => $barangId,
                            'qty_dikembalikan' => $qtyReturned,
                            'qty_layak_pakai' => $qtyUsable,
                            'qty_rusak' => $qtyDamaged,
                            'kondisi' => $kondisi,
                            'nilai_unit_referensi' => $unitValue,
                            'catatan' => $item['catatan'] ?? null,
                        ]);

                        if ($qtyUsable > 0 && $barang instanceof Barang) {
                            $this->stockLedgerService->recordAdjustment(
                                unit: $unit,
                                barang: $barang,
                                deltaQty: $qtyUsable,
                                jenisMutasi: MutasiStok::JENIS_RETUR,
                                tanggal: $tanggal,
                                referensiType: Pengembalian::class,
                                referensiId: (int) $header->getKey(),
                                referensiDetailId: (int) $detail->getKey(),
                                catatan: "Pengembalian {$header->nomor_pengembalian} ({$divisi->nama})",
                                userId: (int) $actor->getKey(),
                                hargaSatuan: $unitValue,
                            );
                            $affectedBarangIds[] = $barangId;
                        }
                    }

                    foreach (array_unique($affectedBarangIds) as $barangId) {
                        $this->dailyHppService->recalculateDailyBucket(
                            $unit,
                            $barangId,
                            $tanggal,
                            (int) $actor->getKey(),
                        );
                    }

                    return $header->fresh(['divisiPeminta', 'details.barang', 'postedBy']);
                }, attempts: 3);

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit($unitId);

        return $posted;
    }

    public function previewNomorPengembalian(UnitBisnis $unit, ?Carbon $date = null): string
    {
        $targetDate = $date ?? now();
        $prefix = $this->nomorDatePrefix($unit, $targetDate);
        $next = $this->nextSequence((int) $unit->getKey(), $prefix, lock: false);

        return $prefix.'-'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function reserveNomorPengembalian(UnitBisnis $unit, Carbon $date): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [
                crc32('pengembalian_gu_nomor_'.$unit->getKey().'_'.$date->toDateString()),
            ]);
        }

        $prefix = $this->nomorDatePrefix($unit, $date);
        $next = $this->nextSequence((int) $unit->getKey(), $prefix, lock: true);

        return $prefix.'-'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function nomorDatePrefix(UnitBisnis $unit, Carbon $date): string
    {
        $code = app(TransaksiGudangUmumService::class)->abbreviateUnitCode($unit);

        return 'RET-'.$code.'-'.$date->format('dmY');
    }

    private function nextSequence(int $unitId, string $prefix, bool $lock = false): int
    {
        $query = Pengembalian::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('nomor_pengembalian', 'like', $prefix.'%');

        if ($lock) {
            $query->lockForUpdate();
        }

        $numbers = $query->pluck('nomor_pengembalian');
        $max = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/';

        foreach ($numbers as $number) {
            if (preg_match($pattern, (string) $number, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $max + 1;
    }

    public function createDraft(UnitBisnis $unit, User $actor, array $validated): Pengembalian
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_pengembalian'])->toDateString();

        return DB::transaction(function () use ($unit, $actor, $validated, $tanggal): Pengembalian {
            $pengeluaran = Pengeluaran::query()
                ->with(['details.barang'])
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->lockForUpdate()
                ->findOrFail((int) $validated['pengeluaran_asal_id']);

            $sourceByBarang = $pengeluaran->details->groupBy('barang_id');
            $returnedByBarang = DetailPengembalian::query()
                ->join('pengembalians', 'pengembalians.id', '=', 'detail_pengembalians.pengembalian_id')
                ->where('pengembalians.pengeluaran_asal_id', $pengeluaran->getKey())
                ->whereIn('pengembalians.status', ['draft', 'diperiksa', 'posted'])
                ->selectRaw('detail_pengembalians.barang_id, SUM(detail_pengembalians.qty_dikembalikan) AS qty_returned')
                ->groupBy('detail_pengembalians.barang_id')
                ->pluck('qty_returned', 'barang_id');

            $requestedByBarang = [];
            foreach ($validated['items'] as $index => $item) {
                $barangId = (int) $item['barang_id'];
                $qtyReturned = round((float) $item['qty_dikembalikan'], 4);
                $qtyUsable = round((float) ($item['qty_layak_pakai'] ?? 0), 4);
                $qtyDamaged = round((float) ($item['qty_rusak'] ?? 0), 4);

                if (abs(($qtyUsable + $qtyDamaged) - $qtyReturned) > 0.0001) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty_rusak" => 'Qty layak pakai dan rusak/karantina harus sama dengan qty yang dikembalikan.',
                    ]);
                }

                if (! $sourceByBarang->has($barangId)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.barang_id" => 'Barang tidak tercantum pada pengeluaran asal.',
                    ]);
                }

                $requestedByBarang[$barangId] = round(($requestedByBarang[$barangId] ?? 0) + $qtyReturned, 4);
            }

            foreach ($requestedByBarang as $barangId => $qtyRequested) {
                $qtyIssued = (float) $sourceByBarang->get($barangId)->sum('qty');
                $qtyAlreadyReturned = (float) ($returnedByBarang[$barangId] ?? 0);
                $qtyRemaining = max(0.0, round($qtyIssued - $qtyAlreadyReturned, 4));

                if ($qtyRequested > $qtyRemaining + 0.0001) {
                    $barangName = $sourceByBarang->get($barangId)->first()?->barang?->nama ?? 'Barang';
                    throw ValidationException::withMessages([
                        'items' => "{$barangName}: qty pengembalian melebihi sisa yang dapat dikembalikan ({$qtyRemaining}).",
                    ]);
                }
            }

            $header = Pengembalian::query()->create([
                'nomor_pengembalian' => sprintf(
                    'RET-GU-%s-%s',
                    now()->format('Ymd'),
                    strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
                ),
                'unit_bisnis_id' => $unit->getKey(),
                'pengeluaran_asal_id' => $pengeluaran->getKey(),
                'tanggal_pengembalian' => $tanggal,
                'dikembalikan_oleh_nama' => $validated['dikembalikan_oleh_nama'] ?? null,
                'dicatat_oleh' => $actor->getKey(),
                'status' => 'draft',
                'catatan' => $validated['catatan'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $barangId = (int) $item['barang_id'];
                /** @var DetailPengeluaran $sourceDetail */
                $sourceDetail = $sourceByBarang->get($barangId)->first();
                $qtyReturned = round((float) $item['qty_dikembalikan'], 4);
                $qtyUsable = round((float) ($item['qty_layak_pakai'] ?? 0), 4);
                $qtyDamaged = round((float) ($item['qty_rusak'] ?? 0), 4);

                DetailPengembalian::query()->create([
                    'pengembalian_id' => $header->getKey(),
                    'barang_id' => $barangId,
                    'qty_dikembalikan' => $qtyReturned,
                    'qty_layak_pakai' => $qtyUsable,
                    'qty_rusak' => $qtyDamaged,
                    'kondisi' => $item['kondisi'],
                    'nilai_unit_referensi' => (float) (
                        $sourceDetail->hpp_unit_saat_transaksi
                        ?? $sourceDetail->hpp_unit_snapshot
                        ?? $pengeluaran->hpp_unit_snapshot
                        ?? 0
                    ),
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $header->fresh(['details.barang']);
        }, attempts: 3);
    }

    public function inspect(UnitBisnis $unit, User $actor, Pengembalian $pengembalian): Pengembalian
    {
        return DB::transaction(function () use ($unit, $actor, $pengembalian): Pengembalian {
            $locked = Pengembalian::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($pengembalian->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'pengembalian' => 'Hanya draft pengembalian yang dapat ditandai sudah diperiksa.',
                ]);
            }

            $locked->update([
                'status' => 'diperiksa',
                'diperiksa_oleh' => $actor->getKey(),
            ]);

            return $locked->fresh(['details.barang']);
        }, attempts: 3);
    }

    public function post(UnitBisnis $unit, User $actor, Pengembalian $pengembalian): Pengembalian
    {
        $posted = DB::transaction(function () use ($unit, $actor, $pengembalian): Pengembalian {
            $locked = Pengembalian::query()
                ->with(['details.barang'])
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($pengembalian->getKey());

            if ($locked->status !== 'diperiksa') {
                throw ValidationException::withMessages([
                    'pengembalian' => 'Hanya pengembalian yang sudah diperiksa yang dapat diposting.',
                ]);
            }

            $this->dailyHppService->assertPeriodOpen(
                (int) $unit->getKey(),
                Carbon::parse($locked->tanggal_pengembalian)->toDateString(),
            );

            $locked->pengeluaranAsal()
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->lockForUpdate()
                ->firstOrFail();

            $affectedBarangIds = [];
            foreach ($locked->details as $detail) {
                $qtyUsable = (float) $detail->qty_layak_pakai;
                if ($qtyUsable <= 0 || ! $detail->barang instanceof Barang) {
                    continue;
                }

                $this->stockLedgerService->recordAdjustment(
                    unit: $unit,
                    barang: $detail->barang,
                    deltaQty: $qtyUsable,
                    jenisMutasi: MutasiStok::JENIS_RETUR,
                    tanggal: Carbon::parse($locked->tanggal_pengembalian)->toDateString(),
                    referensiType: Pengembalian::class,
                    referensiId: (int) $locked->getKey(),
                    referensiDetailId: (int) $detail->getKey(),
                    catatan: "Pengembalian {$locked->nomor_pengembalian}",
                    userId: (int) $actor->getKey(),
                    hargaSatuan: (float) $detail->nilai_unit_referensi,
                );
                $affectedBarangIds[] = (int) $detail->barang_id;
            }

            $locked->update([
                'status' => 'posted',
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket(
                    $unit,
                    $barangId,
                    Carbon::parse($locked->tanggal_pengembalian)->toDateString(),
                    (int) $actor->getKey(),
                );
            }

            return $locked->fresh(['details.barang', 'postedBy']);
        }, attempts: 3);

        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit((int) $unit->getKey());

        return $posted;
    }
}
