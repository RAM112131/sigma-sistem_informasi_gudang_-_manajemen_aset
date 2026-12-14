<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\MutasiStok;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class PengeluaranStoreService
{
    public function __construct(
        private StokService $stokService,
        private SemanticSearchService $semanticSearch,
        private StockLedgerService $stockLedgerService,
    ) {}

    public function canCreateTransfers(User $user): bool
    {
        return PermissionAccess::allows($user, ['store_pengeluaran.create', 'store_transfer.create']);
    }

    /**
     * @param  Collection<int, int|string>|array<int, int|string>  $barangIds
     * @return Collection<int|string, float>
     */
    public function availableStock(Collection|array $barangIds): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        $stockTotals = $this->stokService->totals($ids, 'store');

        return $ids->mapWithKeys(static function ($barangId) use ($stockTotals): array {
            $physicalStock = max(
                0.0,
                (float) ($stockTotals['awal'][$barangId] ?? 0)
                    + (float) ($stockTotals['masuk'][$barangId] ?? 0)
                    - (float) ($stockTotals['keluar'][$barangId] ?? 0)
            );

            return [$barangId => $physicalStock];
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
    public function getPoGuListing(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ''));

        return Pembelian::query()
            ->with([
                'unitBisnis:id,nama',
                'pembuat:id,name',
                'approver:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id,nama',
                'transferStok:id,pembelian_id,nomor_sj,status',
            ])
            ->where('tujuan_type', 'internal_store')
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
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function getPemindahanFormData(UnitBisnis $storeUnit, ?int $poId = null): array
    {
        $approvedPos = Pembelian::query()
            ->with(['unitBisnis:id,nama', 'details.barang.satuan'])
            ->where('tujuan_type', 'internal_store')
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->whereDoesntHave('transferStok')
            ->latest('approved_at')
            ->get();

        $activePo = $poId !== null && $poId > 0
            ? $approvedPos->firstWhere('id', $poId)
            : null;

        if ($activePo instanceof Pembelian) {
            $stockMap = $this->availableStock($activePo->details->pluck('barang_id'));
            foreach ($activePo->details as $detail) {
                $detail->setAttribute('stok_store_tersedia', (float) ($stockMap[$detail->barang_id] ?? 0));
            }
        }

        $barangs = Barang::query()
            ->with('satuan:id,nama')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id']);

        $storeStockMap = Stok::query()
            ->where('unit_bisnis_id', $storeUnit->id)
            ->pluck('qty', 'barang_id');

        foreach ($barangs as $b) {
            $b->setAttribute('stok_store', (float) ($storeStockMap[$b->id] ?? 0));
        }

        return [
            'approvedPos' => $approvedPos,
            'activePo' => $activePo,
            'barangs' => $barangs,
            'nomorDokumenInternal' => sprintf('ISS-STR-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 4))),
        ];
    }

    /**
     * @param  array{search?: ?string, status?: ?string, tglAwal?: ?string, tglAkhir?: ?string}  $filters
     * @return array{transfers: LengthAwarePaginator, internalIssues: LengthAwarePaginator}
     */
    public function getHistoriDocuments(UnitBisnis $storeUnit, array $filters, int $perPage = 15): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        $tglAwal = $filters['tglAwal'] ?? null;
        $tglAkhir = $filters['tglAkhir'] ?? null;

        $transfers = TransferStok::query()
            ->with([
                'unitTujuan:id,nama',
                'pembelian:id,nomor_po',
                'pengirim:id,name',
                'details.barang:id,kode,nama,kategori_id,satuan_id',
                'details.barang.kategori:id,nama',
                'details.barang.satuan:id,nama',
            ])
            ->where('unit_asal_id', $storeUnit->id)
            ->when($status !== '', static fn ($q) => $q->whereRaw('UPPER(status) = ?', [$status]))
            ->when($tglAwal, static fn ($q, $d) => $q->whereDate('tanggal', '>=', $d))
            ->when($tglAkhir, static fn ($q, $d) => $q->whereDate('tanggal', '<=', $d))
            ->when($search !== '', static function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(static function ($inner) use ($term): void {
                    $inner->where('nomor_sj', 'like', $term)
                        ->orWhereHas('pembelian', static fn ($pq) => $pq->where('nomor_po', 'like', $term))
                        ->orWhereHas('unitTujuan', static fn ($uq) => $uq->where('nama', 'like', $term));
                });
            })
            ->latest('tanggal')
            ->latest('id')
            ->paginate($perPage, ['*'], 'transfer_page')
            ->withQueryString();

        $internalIssues = Pengeluaran::query()
            ->with([
                'pencatat:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id,nama',
            ])
            ->where('unit_bisnis_id', $storeUnit->id)
            ->when($tglAwal, static fn ($q, $d) => $q->whereDate('tanggal_pengeluaran', '>=', $d))
            ->when($tglAkhir, static fn ($q, $d) => $q->whereDate('tanggal_pengeluaran', '<=', $d))
            ->when($search !== '', static function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(static function ($inner) use ($term): void {
                    $inner->where('nomor_pengeluaran', 'like', $term)
                        ->orWhere('catatan', 'like', $term);
                });
            })
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->paginate($perPage, ['*'], 'issue_page')
            ->withQueryString();

        return compact('transfers', 'internalIssues');
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function recordInternalIssue(UnitBisnis $storeUnit, User $actor, array $validated): Pengeluaran
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_pengeluaran'])->toDateString();

        return DB::transaction(function () use ($storeUnit, $actor, $validated, $tanggal): Pengeluaran {
            $nomor = ! empty($validated['nomor_pengeluaran'])
                ? (string) $validated['nomor_pengeluaran']
                : sprintf('ISS-STR-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)));

            $penerima = trim((string) ($validated['penerima_nama'] ?? ''));
            $keperluan = trim((string) ($validated['catatan'] ?? ''));
            $catatanGabungan = trim("Penerima: {$penerima}".($keperluan !== '' ? " | {$keperluan}" : ''));

            $header = Pengeluaran::query()->create([
                'nomor_pengeluaran' => $nomor,
                'unit_bisnis_id' => $storeUnit->id,
                'tanggal_pengeluaran' => $tanggal,
                'sumber_pencatatan' => 'internal_store',
                'catatan' => $catatanGabungan,
                'status' => 'posted',
                'dicatat_oleh' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            foreach ($validated['items'] as $item) {
                $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();
                $qty = (float) $item['qty'];

                $stok = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $barang->id)
                    ->lockForUpdate()
                    ->first();

                $saldo = (float) ($stok?->qty ?? 0);
                if ($saldo < $qty) {
                    throw new InvalidArgumentException("Stok Store tidak mencukupi untuk {$barang->nama} (tersedia {$saldo}, diminta {$qty}).");
                }

                $hppUnit = (float) ($stok?->hpp_terakhir ?? $barang->harga_satuan ?? 0);
                $detail = DetailPengeluaran::query()->create([
                    'pengeluaran_id' => $header->id,
                    'barang_id' => $barang->id,
                    'qty' => $qty,
                    'satuan_id' => $barang->satuan_id,
                    'keterangan_detail' => $item['catatan'] ?? $catatanGabungan,
                    'kategori_penggunaan' => 'operasional',
                    'hpp_unit_saat_transaksi' => $hppUnit,
                    'nilai_pengeluaran' => round($qty * $hppUnit, 4),
                ]);

                $this->stockLedgerService->recordOutgoingStock(
                    unit: $storeUnit,
                    barang: $barang,
                    qty: $qty,
                    jenisMutasi: MutasiStok::JENIS_KELUAR,
                    tanggal: $tanggal,
                    referensiType: Pengeluaran::class,
                    referensiId: $header->id,
                    catatan: "Pengeluaran Internal Store ({$header->nomor_pengeluaran}) - {$penerima}",
                    userId: $actor->id,
                    referensiDetailId: $detail->id,
                );
            }

            return $header->fresh(['details.barang']);
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function searchBarang(string $query): Collection
    {
        $barangs = $this->semanticSearch->apply(
            Barang::query()
                ->with(['kategori:id,nama', 'satuan:id,nama'])
                ->where('is_aktif', true),
            'barangs',
            $query
        )
            ->orderBy('nama')
            ->limit(15)
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $stockMap = $this->availableStock($barangs->pluck('id'));

        return $barangs->map(static fn (Barang $b): array => [
            'id' => $b->id,
            'kode' => $b->kode,
            'nama' => $b->nama,
            'kategori' => $b->kategori?->nama ?? 'Umum',
            'satuan' => $b->satuan?->nama ?? 'unit',
            'stok' => (float) ($stockMap[$b->id] ?? 0),
        ]);
    }
}
