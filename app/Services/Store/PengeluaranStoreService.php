<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailPembelian;
use App\Models\DetailPermintaan;
use App\Models\DetailTransferStok;
use App\Models\MutasiStok;
use App\Models\Pembelian;
use App\Models\PermintaanBarang;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class PengeluaranStoreService
{
    public function __construct(
        private StokService $stokService,
        private SemanticSearchService $semanticSearch,
        private ?StockLedgerService $stockLedgerService = null,
        private ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function canCreateTransfers(User $user): bool
    {
        return $user->can('store_pengeluaran.create');
    }

    /**
     * @param  Collection<int, DetailPermintaan>  $details
     * @return Collection<int, DetailPermintaan>
     */
    public function withAvailableStock(Collection $details): Collection
    {
        $availableStock = $this->availableStock($details->pluck('barang_id'));

        return $details->each(function (DetailPermintaan $detail) use ($availableStock): void {
            $barangId = $detail->barang_id;
            $detail->qty_sisa = max(0, (int) $detail->qty_diminta - (int) ($detail->qty_disetujui ?? 0));
            $detail->stok_store_tersedia = (int) ($availableStock[$barangId] ?? 0);
        });
    }

    /**
     * @param  Collection<int, int|string>|array<int, int|string>  $barangIds
     * @return Collection<int|string, int>
     */
    public function availableStock(Collection|array $barangIds): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        $stockTotals = $this->stokService->totals($ids, 'store');
        $pendingReservations = DetailTransferStok::query()
            ->join('transfer_stoks as ts', 'ts.id', '=', 'detail_transfer_stoks.transfer_stok_id')
            ->whereIn('detail_transfer_stoks.barang_id', $ids)
            ->whereIn('ts.status', ['draft', 'disiapkan'])
            ->select('detail_transfer_stoks.barang_id')
            ->selectRaw('SUM(detail_transfer_stoks.qty_dikirim) AS total')
            ->groupBy('detail_transfer_stoks.barang_id')
            ->pluck('total', 'detail_transfer_stoks.barang_id');

        return $ids->mapWithKeys(function ($barangId) use ($stockTotals, $pendingReservations): array {
            $physicalStock = max(
                0,
                (int) ($stockTotals['awal'][$barangId] ?? 0)
                    + (int) ($stockTotals['masuk'][$barangId] ?? 0)
                    - (int) ($stockTotals['keluar'][$barangId] ?? 0)
            );

            return [
                $barangId => max(0, $physicalStock - (int) ($pendingReservations[$barangId] ?? 0)),
            ];
        });
    }

    /**
     * @return array{countMenunggu: int, countSiapProses: int}
     */
    public function getNoticeCounters(): array
    {
        $countMenunggu = Pembelian::query()
            ->where('tujuan_type', 'internal_store')
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->whereDoesntHave('transferStok')
            ->count();

        $countSiapProses = TransferStok::query()
            ->whereIn('status', ['DRAFT', 'DISIAPKAN'])
            ->count();

        return compact('countMenunggu', 'countSiapProses');
    }

    /**
     * @param  array{status?: ?string, search?: ?string}  $filters
     */
    public function getPermintaanListing(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ''));

        $poQuery = Pembelian::query()
            ->select([
                'id',
                'nomor_po',
                'unit_bisnis_id',
                'status',
                'catatan',
                'decision_note',
                'dibuat_oleh',
                'approved_by',
                'approved_at',
                'tanggal',
                'created_at',
            ])
            ->where('tujuan_type', 'internal_store')
            ->whereIn('status', ['DISETUJUI', 'DIPESAN', 'SEBAGIAN_DITERIMA', 'SELESAI'])
            ->withCount('details')
            ->with([
                'unitBisnis:id,nama',
                'pembuat:id,name',
                'approver:id,name',
                'transferStok:id,pembelian_id,nomor_sj,status',
                'details' => static function (HasMany $details): void {
                    $details->select([
                        'id',
                        'pembelian_id',
                        'barang_id',
                        'satuan_id',
                        'qty_diminta',
                        'qty_diterima',
                    ])->with([
                        'barang:id,nama,satuan_id,kategori_id',
                        'barang.satuan:id,nama',
                        'barang.kategori:id,nama',
                        'satuan:id,nama',
                    ]);
                },
            ]);

        if ($search !== '') {
            $term = '%'.$search.'%';
            $poQuery->where(static function (Builder $q) use ($term): void {
                $q->where('nomor_po', 'like', $term)
                    ->orWhereHas('unitBisnis', static fn (Builder $uq) => $uq->where('nama', 'like', $term))
                    ->orWhereHas('pembuat', static fn (Builder $pq) => $pq->where('name', 'like', $term))
                    ->orWhereHas('details.barang', static fn (Builder $bq) => $bq->where('nama', 'like', $term));
            });
        }

        if ($status !== '') {
            $poQuery->whereRaw('UPPER(status) = ?', [$status]);
        }

        $paginator = $poQuery
            ->orderByRaw("CASE WHEN UPPER(status) = 'DISETUJUI' THEN 0 ELSE 1 END")
            ->latest('approved_at')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $barangIds = collect($paginator->items())
            ->flatMap(static fn (Pembelian $po) => $po->details->pluck('barang_id'))
            ->unique()
            ->values();
        $availableStock = $this->availableStock($barangIds);

        foreach ($paginator->items() as $po) {
            foreach ($po->details as $detail) {
                /** @var DetailPembelian $detail */
                $detail->setAttribute('qty_disetujui', (float) $detail->qty_diterima);
                $detail->setAttribute('qty_sisa', max(0.0, (float) $detail->qty_diminta - (float) $detail->qty_diterima));
                $detail->setAttribute('stok_store_tersedia', (int) ($availableStock[$detail->barang_id] ?? 0));
            }
        }

        return $paginator;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPemindahanFormData(?int $activePermintaanId = null): array
    {
        $unitUsers = User::query()
            ->whereHas('roles', static fn (Builder $q) => $q->whereIn('name', [
                'Admin Gudang Umum',
                'Recording Gudang Umum',
            ]))
            ->where('is_aktif', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $approvedPermintaans = PermintaanBarang::query()
            ->whereIn('status', ['draft', 'diajukan', 'diproses'])
            ->whereHas('details', static fn (Builder $d) => $d->whereRaw('COALESCE(qty_disetujui, 0) < qty_diminta'))
            ->with([
                'peminta:id,name',
                'details' => static fn (HasMany $d) => $d->with(['barang:id,nama,satuan_id', 'barang.satuan:id,nama']),
            ])
            ->orderBy('created_at', 'asc')
            ->get();

        $activePermintaan = null;
        $allocationDetails = collect();

        if ($activePermintaanId !== null) {
            $activePermintaan = PermintaanBarang::query()
                ->whereKey($activePermintaanId)
                ->with([
                    'peminta:id,name',
                    'details' => static fn (HasMany $details) => $details
                        ->with([
                            'barang:id,nama,satuan_id,kategori_id',
                            'barang.satuan:id,nama',
                            'barang.kategori:id,nama',
                        ])
                        ->orderBy('id'),
                ])
                ->first();

            abort_unless($activePermintaan, 404);
            $allocationDetails = $this->withAvailableStock($activePermintaan->details);
        }

        $nomorKeluar = $this->generateNomorKeluar();

        return [
            'unitUsers' => $unitUsers,
            'approvedPermintaans' => $approvedPermintaans,
            'activePermintaan' => $activePermintaan,
            'allocationDetails' => $allocationDetails,
            'nomorKeluar' => $nomorKeluar,
            'nomorReqLangsung' => $nomorKeluar,
        ];
    }

    public function getTransfersMenungguKirim(int $perPage = 15): LengthAwarePaginator
    {
        return TransferStok::query()
            ->with(['unitTujuan:id,nama', 'details.barang:id,nama,satuan_id', 'details.barang.satuan:id,nama'])
            ->whereIn('status', ['draft', 'disiapkan'])
            ->orderBy('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array{search?: ?string, tgl_awal?: ?string, tgl_akhir?: ?string, status?: ?string}  $filters
     * @return array{paginatedDocs: LengthAwarePaginator, allTransfers: Collection}
     */
    public function getHistoriDocuments(array $filters, int $perPage = 15): array
    {
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';
        $tglAwal = $filters['tgl_awal'] ?? null;
        $tglAkhir = $filters['tgl_akhir'] ?? null;

        $query = TransferStok::query()
            ->with([
                'unitTujuan:id,nama',
                'pengirim:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id,nama',
                'details.barang.kategori:id,nama',
            ]);

        if ($status !== '') {
            $query->whereRaw('LOWER(status) = ?', [strtolower($status)]);
        }

        if ($search !== '') {
            $this->semanticSearch->applyTextSearchColumns(
                $query,
                $search,
                ['nomor_sj'],
                ['details.barang' => ['nama', 'kode']],
            );
        }

        if (! empty($tglAwal)) {
            $query->whereDate('tanggal', '>=', $tglAwal);
        }

        if (! empty($tglAkhir)) {
            $query->whereDate('tanggal', '<=', $tglAkhir);
        }

        $paginatedDocs = $query
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $allTransfers = $paginatedDocs->getCollection()->keyBy('nomor_sj');

        return compact('paginatedDocs', 'allTransfers');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function searchBarang(string $term, int $limit = 20): Collection
    {
        $query = Barang::query()
            ->where('is_aktif', true)
            ->with(['satuan:id,nama', 'kategori:id,nama']);

        if ($term !== '') {
            $this->semanticSearch->apply($query, 'barangs', $term, 'q');
        }

        $barangs = $query->limit($limit)
            ->get(['id', 'kode', 'nama', 'satuan_id', 'kategori_id']);

        $availableStock = $this->availableStock($barangs->pluck('id'));

        return $barangs->map(fn (Barang $barang): array => [
            'id' => $barang->id,
            'kode' => $barang->kode,
            'nama' => $barang->nama,
            'kategori' => $barang->kategori?->nama,
            'satuan' => $barang->satuan?->nama,
            'stok_tersedia' => (int) ($availableStock[$barang->id] ?? 0),
        ]);
    }

    /**
     * @param  array<string|int, int>  $qtyDialokasikan
     *
     * @throws ValidationException
     */
    public function allocateRequest(
        PermintaanBarang $permintaan,
        array $qtyDialokasikan,
        ?string $customNomorKeluar,
        ?int $userId = null,
    ): string {
        $nomorKeluar = ! empty($customNomorKeluar)
            ? strtoupper(trim($customNomorKeluar))
            : $this->generateNomorKeluar();

        DB::transaction(function () use ($qtyDialokasikan, $permintaan, $nomorKeluar, $userId): void {
            $lockedRequest = PermintaanBarang::query()
                ->whereKey($permintaan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $details = $lockedRequest->details()->with('barang')->lockForUpdate()->get();
            $storeUnit = ($this->unitResolver ?? app(UnitBisnisContextResolver::class))->resolve(null, 'store');
            $targetUnitId = $lockedRequest->unit_bisnis_id;
            abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

            $transfer = TransferStok::query()->create([
                'nomor_sj' => $nomorKeluar,
                'unit_asal_id' => $storeUnit->id,
                'unit_tujuan_id' => $targetUnitId,
                'tanggal' => now()->toDateString(),
                'status' => 'DIKIRIM',
                'dibuat_oleh' => $userId ?? Auth::id(),
                'dikirim_oleh' => $userId ?? Auth::id(),
                'dikirim_at' => now(),
            ]);

            $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
            $totalSent = 0;

            foreach ($details as $detail) {
                $qty = (int) ($qtyDialokasikan[(string) $detail->id] ?? $qtyDialokasikan[$detail->id] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $stokAsal = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $detail->barang_id)
                    ->first();

                DetailTransferStok::query()->create([
                    'transfer_stok_id' => $transfer->id,
                    'barang_id' => $detail->barang_id,
                    'satuan_id' => $detail->barang?->satuan_id,
                    'qty_dikirim' => $qty,
                    'qty_diterima' => 0,
                    'hpp_asal_snapshot' => (float) ($stokAsal?->hpp_terakhir ?? 0),
                ]);

                if ($detail->barang instanceof Barang) {
                    $ledger->recordOutgoingStock(
                        unit: $storeUnit,
                        barang: $detail->barang,
                        qty: (float) $qty,
                        jenisMutasi: MutasiStok::JENIS_TRANSFER_KELUAR,
                        tanggal: now()->toDateString(),
                        referensiType: TransferStok::class,
                        referensiId: $transfer->id,
                        catatan: "Pemindahan {$transfer->nomor_sj}",
                        userId: $userId ?? Auth::id(),
                    );
                }

                $detail->update(['qty_disetujui' => ((float) ($detail->qty_disetujui ?? 0)) + $qty]);
                $totalSent += $qty;
            }

            if ($totalSent < 1) {
                throw ValidationException::withMessages([
                    'qty_dialokasikan' => 'Masukkan jumlah minimal satu barang untuk dikirim.',
                ]);
            }

            $lockedRequest->update(['status' => 'diproses']);
        });

        return $nomorKeluar;
    }

    /**
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    public function createDirectTransfer(array $validated, ?int $userId = null): string
    {
        $nomorKeluar = ! empty($validated['nomor_keluar'])
            ? strtoupper(trim($validated['nomor_keluar']))
            : $this->generateNomorKeluar();

        $items = $validated['items'] ?? [[
            'barang_id' => $validated['barang_id'],
            'qty' => $validated['qty_diminta'],
        ]];

        DB::transaction(function () use ($nomorKeluar, $items, $userId, $validated): void {
            $storeUnit = ($this->unitResolver ?? app(UnitBisnisContextResolver::class))->resolve(null, 'store');
            $targetUnit = UnitBisnis::query()->whereKey($validated['gudang_tujuan_id'] ?? null)->first()
                ?? UnitBisnis::query()->whereRaw("LOWER(nama) NOT LIKE '%store%'")->orderBy('id')->first();
            abort_if(! $storeUnit instanceof UnitBisnis || ! $targetUnit instanceof UnitBisnis, 422);

            $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
            $transfer = TransferStok::query()->create([
                'nomor_sj' => $nomorKeluar,
                'unit_asal_id' => $storeUnit->id,
                'unit_tujuan_id' => $targetUnit->id,
                'tanggal' => now()->toDateString(),
                'status' => 'DIKIRIM',
                'dibuat_oleh' => $userId ?? Auth::id(),
                'dikirim_oleh' => $userId ?? Auth::id(),
                'dikirim_at' => now(),
            ]);

            foreach ($items as $item) {
                $barang = Barang::query()->where('is_aktif', true)->whereKey((int) $item['barang_id'])->lockForUpdate()->first();
                $qty = (int) $item['qty'];

                if (! $barang instanceof Barang) {
                    throw ValidationException::withMessages(['items' => 'Barang tidak ditemukan atau tidak aktif.']);
                }

                $available = (int) ($this->availableStock([$barang->id])[$barang->id] ?? 0);
                if ($qty > $available) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah untuk {$barang->nama} melebihi stok yang tersedia ({$available}).",
                    ]);
                }

                $stokAsal = Stok::query()->where('unit_bisnis_id', $storeUnit->id)->where('barang_id', $barang->id)->first();

                DetailTransferStok::query()->create([
                    'transfer_stok_id' => $transfer->id,
                    'barang_id' => $barang->id,
                    'satuan_id' => $barang->satuan_id,
                    'qty_dikirim' => $qty,
                    'qty_diterima' => 0,
                    'hpp_asal_snapshot' => (float) ($stokAsal?->hpp_terakhir ?? 0),
                ]);

                $ledger->recordOutgoingStock(
                    unit: $storeUnit,
                    barang: $barang,
                    qty: (float) $qty,
                    jenisMutasi: MutasiStok::JENIS_TRANSFER_KELUAR,
                    tanggal: now()->toDateString(),
                    referensiType: TransferStok::class,
                    referensiId: $transfer->id,
                    catatan: "Pemindahan langsung {$transfer->nomor_sj}",
                    userId: $userId ?? Auth::id(),
                );
            }
        });

        return $nomorKeluar;
    }

    public function rejectRequest(PermintaanBarang $permintaan, string $alasanPenolakan): void
    {
        DB::transaction(static function () use ($permintaan, $alasanPenolakan): void {
            $lockedRequest = PermintaanBarang::query()->whereKey($permintaan->id)->lockForUpdate()->firstOrFail();
            $lockedRequest->update([
                'status' => 'ditolak',
                'alasan' => $alasanPenolakan,
            ]);
        });
    }

    public function confirmShipment(
        TransferStok $transfer,
        int $qtyDikirim,
        ?string $supirPengantar,
        ?string $fotoPath,
        int $userId,
    ): string {
        $transfer->update([
            'status' => 'DIKIRIM',
            'supir_pengantar' => $supirPengantar,
            'dikirim_oleh' => $userId,
            'dikirim_at' => now(),
        ]);

        return $transfer->nomor_sj;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPrintDocument(string $sjTarget): ?array
    {
        $transfer = TransferStok::query()
            ->where('nomor_sj', 'LIKE', $sjTarget.'%')
            ->with([
                'pembelian:id,nomor_po',
                'unitTujuan:id,nama',
                'pengirim:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id,nama',
                'details.barang.kategori:id,nama',
            ])
            ->first();

        if (! $transfer instanceof TransferStok) {
            return null;
        }

        return [
            'nomorKeluar' => $transfer->nomor_sj,
            'waktu' => ($transfer->dikirim_at ?? $transfer->created_at)?->translatedFormat('d F Y') ?? '—',
            'nomorPr' => $transfer->pembelian?->nomor_po,
            'isLangsung' => $transfer->pembelian === null,
            'showKepada' => true,
            'petugas' => $transfer->pengirim?->name ?? 'Admin Store',
            'tujuan' => $transfer->unitTujuan?->nama ?? 'Unit Bisnis',
            'pemohon' => '—',
            'catatan' => $transfer->catatan ?? '',
            'totalJenis' => $transfer->details->count(),
            'totalQty' => (int) $transfer->details->sum('qty_dikirim'),
            'items' => $transfer->details->values()->map(static fn (DetailTransferStok $it, int $idx): array => [
                'no' => $idx + 1,
                'kode' => $it->barang?->kode ?? '—',
                'nama' => $it->barang?->nama ?? '—',
                'kategori' => $it->barang?->kategori?->nama ?? '—',
                'satuan' => $it->barang?->satuan?->nama ?? '—',
                'qty' => (int) $it->qty_dikirim,
            ])->all(),
        ];
    }

    public function generateNomorKeluar(): string
    {
        $date = now()->format('dmY');
        $rand = str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $prefix = 'OUT-STR-'.$date;

        $todayCount = TransferStok::query()
            ->where('nomor_sj', 'like', $prefix.'%')
            ->count();

        $seq = str_pad((string) ($todayCount + 1), 4, '0', STR_PAD_LEFT);

        return $prefix.$rand.'-'.$seq;
    }
}
