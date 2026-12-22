<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailPembelian;
use App\Models\DetailPengeluaran;
use App\Models\DetailTransferStok;
use App\Models\MutasiStok;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
        return PermissionAccess::allows($user, ['store_pengeluaran.create', 'store_transfer.create']);
    }

    public function withAvailableStock(Collection $details, ?int $unitBisnisId = null): Collection
    {
        $availableStock = $this->availableStock($details->pluck('barang_id'), $unitBisnisId);
        $hppByBarang = $this->storeHppByBarangId($details->pluck('barang_id'), $unitBisnisId);

        return $details->each(function (DetailPembelian $detail) use ($availableStock, $hppByBarang): void {
            $barangId = $detail->barang_id;
            $hargaPerUnit = (float) ($hppByBarang[$barangId] ?? 0);
            $detail->qty_sisa = max(0, (float) $detail->qty_diminta - (float) ($detail->qty_diterima ?? 0));
            $detail->stok_store_tersedia = (int) ($availableStock[$barangId] ?? 0);
            $detail->setAttribute('harga_per_unit', $hargaPerUnit);
            $detail->setAttribute('total_harga', round((float) $detail->qty_diminta * $hargaPerUnit, 2));
        });
    }

    private function storeHppByBarangId(Collection|array $barangIds, ?int $unitBisnisId = null): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty() || $unitBisnisId === null) {
            return collect();
        }

        return Stok::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereIn('barang_id', $ids)
            ->where('is_aktif', true)
            ->pluck('hpp_terakhir', 'barang_id')
            ->map(static fn (mixed $hpp): float => (float) ($hpp ?? 0));
    }

    public function availableStock(Collection|array $barangIds, ?int $unitBisnisId = null): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        if ($unitBisnisId === null) {
            return $ids->mapWithKeys(static fn ($barangId): array => [$barangId => 0]);
        }

        $stockTotals = $this->stokService->totals($ids, 'store', null, $unitBisnisId);
        $pendingReservations = DetailTransferStok::query()
            ->join('transfer_stoks as ts', 'ts.id', '=', 'detail_transfer_stoks.transfer_stok_id')
            ->where('ts.unit_asal_id', $unitBisnisId)
            ->whereIn('detail_transfer_stoks.barang_id', $ids)
            ->whereIn('ts.status', ['draft', 'disiapkan', 'DRAFT', 'DISIAPKAN'])
            ->select('detail_transfer_stoks.barang_id')
            ->selectRaw('SUM(detail_transfer_stoks.qty_dikirim) AS total')
            ->groupBy('detail_transfer_stoks.barang_id')
            ->pluck('total', 'detail_transfer_stoks.barang_id');

        return $ids->mapWithKeys(static function ($barangId) use ($stockTotals, $pendingReservations): array {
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

    public function getNoticeCounters(?int $unitBisnisId = null): array
    {
        if ($unitBisnisId === null) {
            return ['countMenunggu' => 0, 'countSiapProses' => 0];
        }

        $countMenunggu = Pembelian::query()
            ->where('tujuan_type', 'internal_store')
            ->where('tujuan_unit_bisnis_id', $unitBisnisId)
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->whereDoesntHave('transferStok')
            ->count();

        $countSiapProses = TransferStok::query()
            ->where('unit_asal_id', $unitBisnisId)
            ->whereIn('status', ['DRAFT', 'DISIAPKAN', 'draft', 'disiapkan'])
            ->count();

        return compact('countMenunggu', 'countSiapProses');
    }

    public function getPermintaanListing(array $filters, int $perPage = 15, ?int $unitBisnisId = null): LengthAwarePaginator
    {
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = Pembelian::query()
            ->with([
                'unitBisnis:id,nama',
                'pembuat:id,name',
                'approver:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id_satuan,nama',
                'details.barang.kategori:id_kategori,nama',
                'transferStok:id,pembelian_id,nomor_sj,status',
            ])
            ->where('tujuan_type', 'internal_store')
            ->when(
                $unitBisnisId === null,
                static fn ($q) => $q->whereRaw('1 = 0'),
                static fn ($q) => $q->where('tujuan_unit_bisnis_id', $unitBisnisId),
            )
            ->whereIn('status', ['DISETUJUI', 'DIPESAN', 'SEBAGIAN_DITERIMA', 'SELESAI'])
            ->when($status !== '', static fn ($q) => $q->whereRaw('UPPER(status) = ?', [$status]))
            ->when($search !== '', static function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(static function ($inner) use ($term): void {
                    $inner->where('nomor_po', 'like', $term)
                        ->orWhereHas('unitBisnis', static fn ($uq) => $uq->where('nama', 'like', $term))
                        ->orWhereHas('details.barang', static fn ($bq) => $bq
                            ->where('nama', 'like', $term)
                            ->orWhere('kode', 'like', $term));
                });
            })
            ->latest('approved_at')
            ->latest('id');

        $paginator = $query->paginate($perPage)->withQueryString();

        $allDetails = $paginator->getCollection()->flatMap(static fn (Pembelian $po) => $po->details);
        $this->withAvailableStock($allDetails, $unitBisnisId);

        return $paginator;
    }

    public function getPemindahanFormData(?int $permintaanId, ?int $unitBisnisId = null): array
    {
        $approvedPermintaans = Pembelian::query()
            ->with(['unitBisnis:id,nama', 'pembuat:id,name'])
            ->where('tujuan_type', 'internal_store')
            ->when(
                $unitBisnisId === null,
                static fn ($q) => $q->whereRaw('1 = 0'),
                static fn ($q) => $q->where('tujuan_unit_bisnis_id', $unitBisnisId),
            )
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->whereDoesntHave('transferStok')
            ->latest('approved_at')
            ->get();

        $activePermintaan = null;
        $allocationDetails = collect();

        if ($permintaanId !== null && $permintaanId > 0 && $unitBisnisId !== null) {
            $activePermintaan = Pembelian::query()
                ->with([
                    'unitBisnis:id,nama',
                    'pembuat:id,name',
                    'approver:id,name',
                    'details.barang:id,kode,nama,satuan_id,kategori_id',
                    'details.barang.satuan:id_satuan,nama',
                    'details.barang.kategori:id_kategori,nama',
                ])
                ->where('tujuan_type', 'internal_store')
                ->where('tujuan_unit_bisnis_id', $unitBisnisId)
                ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
                ->find($permintaanId);

            if ($activePermintaan instanceof Pembelian) {
                $allocationDetails = $this->withAvailableStock($activePermintaan->details, $unitBisnisId);
            }
        }

        $unitUsers = User::query()
            ->where('is_aktif', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'activePermintaan' => $activePermintaan,
            'allocationDetails' => $allocationDetails,
            'unitUsers' => $unitUsers,
            'approvedPermintaans' => $approvedPermintaans,
            'nomorKeluar' => $this->generateNomorKeluar($unitBisnisId),
            'nomorReqLangsung' => $this->generateNomorKeluar($unitBisnisId),
        ];
    }

    public function getHistoriDocuments(array $filters, int $perPage = 15, ?int $unitBisnisId = null): array
    {
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';
        $tglAwal = $filters['tgl_awal'] ?? null;
        $tglAkhir = $filters['tgl_akhir'] ?? null;

        $query = TransferStok::query()
            ->with([
                'pembelian:id,nomor_po',
                'unitTujuan:id,nama',
                'pengirim:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id_satuan,nama',
                'details.barang.kategori:id_kategori,nama',
            ])
            ->when(
                $unitBisnisId === null,
                static fn ($q) => $q->whereRaw('1 = 0'),
                static fn ($q) => $q->where('unit_asal_id', $unitBisnisId),
            );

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

        $internalIssues = $unitBisnisId !== null
            ? Pengeluaran::query()
                ->with([
                    'pencatat:id,name',
                    'details.barang:id,kode,nama,satuan_id,kategori_id',
                    'details.barang.satuan:id_satuan,nama',
                    'details.barang.kategori:id_kategori,nama',
                ])
                ->where('unit_bisnis_id', $unitBisnisId)
                ->where('sumber_pencatatan', 'internal_store')
                ->when(! empty($tglAwal), static fn ($q) => $q->whereDate('tanggal_pengeluaran', '>=', $tglAwal))
                ->when(! empty($tglAkhir), static fn ($q) => $q->whereDate('tanggal_pengeluaran', '<=', $tglAkhir))
                ->when($search !== '', static function ($q) use ($search): void {
                    $term = '%'.$search.'%';
                    $q->where(static function ($inner) use ($term): void {
                        $inner->where('nomor_pengeluaran', 'like', $term)
                            ->orWhere('catatan', 'like', $term);
                    });
                })
                ->orderByDesc('tanggal_pengeluaran')
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        return compact('paginatedDocs', 'allTransfers', 'internalIssues');
    }

    public function searchBarang(string $term, int $limit = 20, ?int $unitBisnisId = null): Collection
    {
        $query = Barang::query()
            ->where('is_aktif', true)
            ->with(['satuan:id_satuan,nama', 'kategori:id_kategori,nama']);

        if ($term !== '') {
            $this->semanticSearch->apply($query, 'barangs', $term, 'q');
        }

        $barangs = $query->limit($limit)
            ->get(['id', 'kode', 'nama', 'satuan_id', 'kategori_id']);

        $availableStock = $this->availableStock($barangs->pluck('id'), $unitBisnisId);
        $hppByBarang = $this->storeHppByBarangId($barangs->pluck('id'), $unitBisnisId);

        return $barangs->map(static fn (Barang $barang): array => [
            'id' => $barang->id,
            'kode' => $barang->kode,
            'nama' => $barang->nama,
            'kategori' => $barang->kategori?->nama,
            'satuan' => $barang->satuan?->nama,
            'stok_tersedia' => (int) ($availableStock[$barang->id] ?? 0),
            'harga_satuan' => (float) ($hppByBarang[$barang->id] ?? 0),
        ]);
    }

    public function allocateRequest(
        Pembelian $pembelian,
        array $qtyDialokasikan,
        ?string $customNomorKeluar,
        ?int $userId = null,
        ?int $unitBisnisId = null,
    ): string {
        $storeUnit = $this->findStoreUnit($unitBisnisId);
        abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

        $nomorKeluar = ! empty($customNomorKeluar)
            ? strtoupper(trim($customNomorKeluar))
            : $this->generateNomorKeluar($storeUnit->id);

        DB::transaction(function () use ($qtyDialokasikan, $pembelian, $nomorKeluar, $userId, $storeUnit): void {
            $lockedPo = Pembelian::query()
                ->with('details.barang')
                ->whereKey($pembelian->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtoupper((string) $lockedPo->status) !== 'DISETUJUI'
                || $lockedPo->tujuan_type !== 'internal_store'
                || (int) $lockedPo->tujuan_unit_bisnis_id !== (int) $storeUnit->id) {
                throw ValidationException::withMessages([
                    'permintaan_id' => 'Hanya PO GU internal_store yang sudah disetujui SVP untuk unit Store ini yang dapat diproses.',
                ]);
            }

            $transfer = TransferStok::query()->create([
                'nomor_sj' => $nomorKeluar,
                'pembelian_id' => $lockedPo->id,
                'unit_asal_id' => $storeUnit->id,
                'unit_tujuan_id' => $lockedPo->unit_bisnis_id,
                'tanggal' => now()->toDateString(),
                'status' => 'DISIAPKAN',
                'dibuat_oleh' => $userId,
            ]);

            $totalSent = 0.0;

            foreach ($lockedPo->details as $detail) {
                $qty = (float) ($qtyDialokasikan[(string) $detail->id] ?? $qtyDialokasikan[$detail->id] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $stokAsal = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $detail->barang_id)
                    ->first();

                $saldoAsal = (float) ($stokAsal?->qty ?? 0);
                if ($saldoAsal < $qty) {
                    throw ValidationException::withMessages([
                        'qty_dialokasikan' => "Stok Store tidak mencukupi untuk {$detail->barang?->nama} (tersedia {$saldoAsal}, diminta {$qty}).",
                    ]);
                }

                $hppAsal = (float) ($stokAsal?->hpp_terakhir ?? 0);

                DetailTransferStok::query()->create([
                    'transfer_stok_id' => $transfer->id,
                    'barang_id' => $detail->barang_id,
                    'satuan_id' => $detail->satuan_id ?? $detail->barang?->satuan_id,
                    'qty_dikirim' => $qty,
                    'qty_diterima' => 0,
                    'hpp_asal_snapshot' => $hppAsal,
                ]);

                $totalSent += $qty;
            }

            if ($totalSent <= 0) {
                throw ValidationException::withMessages([
                    'qty_dialokasikan' => 'Masukkan jumlah minimal satu barang untuk disiapkan.',
                ]);
            }
        });

        return $nomorKeluar;
    }

    public function createInternalIssue(array $validated, ?int $userId = null, ?int $unitBisnisId = null): string
    {
        $storeUnit = $this->findStoreUnit($unitBisnisId);
        abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

        $nomorKeluar = ! empty($validated['nomor_keluar'])
            ? strtoupper(trim((string) $validated['nomor_keluar']))
            : $this->generateNomorKeluar($storeUnit->id);

        DB::transaction(function () use ($validated, $nomorKeluar, $storeUnit, $userId): void {
            $penerima = trim((string) ($validated['penerima'] ?? 'Internal Store'));
            $catatan = trim((string) ($validated['catatan'] ?? ''));
            $catatanGabungan = trim("Penerima: {$penerima}".($catatan !== '' ? " | {$catatan}" : ''));

            $header = Pengeluaran::query()->create([
                'nomor_pengeluaran' => $nomorKeluar,
                'unit_bisnis_id' => $storeUnit->id,
                'tanggal_pengeluaran' => now()->toDateString(),
                'sumber_pencatatan' => 'internal_store',
                'catatan' => $catatanGabungan,
                'status' => 'posted',
                'dicatat_oleh' => $userId,
                'posted_by' => $userId,
                'posted_at' => now(),
            ]);

            $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
            $items = $validated['items'] ?? [];
            $totalSent = 0.0;

            foreach ($items as $item) {
                $qty = (float) ($item['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();
                $stok = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $barang->id)
                    ->lockForUpdate()
                    ->first();

                $saldo = $stok instanceof Stok
                    ? (float) $stok->qty
                    : (float) ($this->availableStock([$barang->id], $storeUnit->id)[$barang->id] ?? 0);
                if ($saldo < $qty) {
                    throw ValidationException::withMessages([
                        'items' => "Stok Store tidak mencukupi untuk {$barang->nama} (tersedia {$saldo}, diminta {$qty}).",
                    ]);
                }

                $hppUnit = (float) ($stok?->hpp_terakhir ?? 0);
                $detail = DetailPengeluaran::query()->create([
                    'pengeluaran_id' => $header->id,
                    'barang_id' => $barang->id,
                    'qty' => $qty,
                    'satuan_id' => $barang->satuan_id,
                    'keterangan_detail' => $catatanGabungan,
                    'kategori_penggunaan' => 'operasional',
                    'hpp_unit_saat_transaksi' => $hppUnit,
                    'nilai_pengeluaran' => round($qty * $hppUnit, 4),
                ]);

                $ledger->recordOutgoingStock(
                    unit: $storeUnit,
                    barang: $barang,
                    qty: $qty,
                    jenisMutasi: MutasiStok::JENIS_KELUAR,
                    tanggal: now()->toDateString(),
                    referensiType: Pengeluaran::class,
                    referensiId: $header->id,
                    catatan: "Pengeluaran Store ({$header->nomor_pengeluaran}) - {$penerima}",
                    userId: $userId,
                    referensiDetailId: $detail->id,
                );

                $totalSent += $qty;
            }

            if ($totalSent <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu barang dengan jumlah lebih dari 0.',
                ]);
            }
        });

        return $nomorKeluar;
    }

    public function getPrintDocument(string $sjTarget, ?int $unitBisnisId = null): ?array
    {
        if ($unitBisnisId === null) {
            return null;
        }

        $transfer = TransferStok::query()
            ->where('unit_asal_id', $unitBisnisId)
            ->where('nomor_sj', 'LIKE', $sjTarget.'%')
            ->with([
                'pembelian:id,nomor_po',
                'unitTujuan:id,nama',
                'pengirim:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id_satuan,nama',
                'details.barang.kategori:id_kategori,nama',
            ])
            ->first();

        if ($transfer instanceof TransferStok) {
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
                'items' => $transfer->details->values()->map(static function (DetailTransferStok $it, int $idx): array {
                    $hargaSatuan = (float) ($it->hpp_asal_snapshot ?? 0);

                    return [
                        'no' => $idx + 1,
                        'kode' => $it->barang?->kode ?? '—',
                        'nama' => $it->barang?->nama ?? '—',
                        'kategori' => $it->barang?->kategori?->nama ?? '—',
                        'satuan' => $it->barang?->satuan?->nama ?? '—',
                        'qty' => (int) $it->qty_dikirim,
                        'harga_satuan' => $hargaSatuan,
                        'total_harga' => round((float) $it->qty_dikirim * $hargaSatuan, 4),
                    ];
                })->all(),
            ];
        }

        $issue = Pengeluaran::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('nomor_pengeluaran', 'LIKE', $sjTarget.'%')
            ->with([
                'unitBisnis:id,nama',
                'pencatat:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id_satuan,nama',
                'details.barang.kategori:id_kategori,nama',
            ])
            ->first();

        if (! $issue instanceof Pengeluaran) {
            return null;
        }

        return [
            'nomorKeluar' => $issue->nomor_pengeluaran,
            'waktu' => ($issue->tanggal_pengeluaran ?? $issue->created_at)?->translatedFormat('d F Y') ?? '—',
            'nomorPr' => null,
            'isLangsung' => true,
            'showKepada' => true,
            'petugas' => $issue->pencatat?->name ?? 'Admin Store',
            'tujuan' => $issue->unitBisnis?->nama ?? 'Internal Store',
            'pemohon' => 'Internal / Karyawan',
            'catatan' => $issue->catatan ?? '',
            'totalJenis' => $issue->details->count(),
            'totalQty' => (float) $issue->details->sum('qty'),
            'items' => $issue->details->values()->map(static function (DetailPengeluaran $it, int $idx): array {
                $hargaSatuan = (float) ($it->hpp_unit_saat_transaksi ?? 0);
                $totalHarga = (float) ($it->nilai_pengeluaran ?? 0);

                return [
                    'no' => $idx + 1,
                    'kode' => $it->barang?->kode ?? '—',
                    'nama' => $it->barang?->nama ?? '—',
                    'kategori' => $it->barang?->kategori?->nama ?? '—',
                    'satuan' => $it->barang?->satuan?->nama ?? '—',
                    'qty' => (float) $it->qty,
                    'harga_satuan' => $hargaSatuan,
                    'total_harga' => $totalHarga,
                ];
            })->all(),
        ];
    }

    public function generateNomorKeluar(?int $unitBisnisId = null): string
    {
        $date = now()->format('dmY');
        $rand = str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $prefix = 'OUT-STR-'.$date;

        $todayCount = TransferStok::query()
            ->where('nomor_sj', 'like', $prefix.'%')
            ->when(
                $unitBisnisId !== null,
                static fn ($q) => $q->where('unit_asal_id', $unitBisnisId),
                static fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->count()
            + Pengeluaran::query()
                ->where('nomor_pengeluaran', 'like', $prefix.'%')
                ->when(
                    $unitBisnisId !== null,
                    static fn ($q) => $q->where('unit_bisnis_id', $unitBisnisId),
                    static fn ($q) => $q->whereRaw('1 = 0'),
                )
                ->count();

        $seq = str_pad((string) ($todayCount + 1), 4, '0', STR_PAD_LEFT);

        return $prefix.$rand.'-'.$seq;
    }

    private function findStoreUnit(?int $unitBisnisId): ?UnitBisnis
    {
        if ($unitBisnisId === null) {
            return null;
        }

        return UnitBisnis::query()
            ->whereKey($unitBisnisId)
            ->where('is_aktif', true)
            ->first();
    }
}
