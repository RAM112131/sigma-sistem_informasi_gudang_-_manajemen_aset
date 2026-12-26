<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DetailPengembalian;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PengembalianGudangUmumService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
        private readonly DailyHppCalculationService $dailyHppService,
    ) {}

    public function paginate(UnitBisnis $unit, array $filters = []): LengthAwarePaginator
    {
        return Pengembalian::query()
            ->with([
                'pengeluaranAsal:id,nomor_pengeluaran,tanggal_pengeluaran',
                'pemeriksa:id,name',
                'pencatat:id,name',
                'postedBy:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('nomor_pengembalian', 'like', "%{$search}%")
                        ->orWhere('dikembalikan_oleh_nama', 'like', "%{$search}%")
                        ->orWhereHas('pengeluaranAsal', fn (Builder $source) => $source
                            ->where('nomor_pengeluaran', 'like', "%{$search}%"))
                        ->orWhereHas('details.barang', fn (Builder $barang) => $barang
                            ->where('kode', 'like', "%{$search}%")
                            ->orWhere('nama', 'like', "%{$search}%"));
                });
            })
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
        return [
            'postedPengeluarans' => Pengeluaran::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->with('details.barang:id,kode,nama')
                ->orderByDesc('tanggal_pengeluaran')
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'nomor_pengeluaran', 'tanggal_pengeluaran']),
            'barangs' => Barang::query()
                ->with('satuan:id_satuan,nama')
                ->where('is_aktif', true)
                ->whereHas('stoks', fn (Builder $query) => $query
                    ->where('unit_bisnis_id', $unit->getKey())
                    ->where('is_aktif', true))
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'satuan_id']),
        ];
    }

    public function createDraft(UnitBisnis $unit, User $actor, array $validated): Pengembalian
    {
        return DB::transaction(function () use ($unit, $actor, $validated): Pengembalian {
            $sourceId = $validated['pengeluaran_asal_id'] ?? null;
            if ($sourceId === null) {
                throw ValidationException::withMessages([
                    'pengeluaran_asal_id' => 'Pilih pengeluaran posted sebagai referensi pengembalian.',
                ]);
            }

            $source = Pengeluaran::query()
                ->with('details:id,pengeluaran_id,barang_id')
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->findOrFail($sourceId);
            $sourceBarangIds = $source->details->pluck('barang_id')->map(static fn (mixed $id): int => (int) $id);
            $requestedBarangIds = collect($validated['items'])
                ->pluck('barang_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique();
            $activeUnitBarangIds = Barang::query()
                ->whereIn('id', $requestedBarangIds)
                ->where('is_aktif', true)
                ->whereHas('stoks', fn (Builder $query): Builder => $query
                    ->where('unit_bisnis_id', $unit->getKey())
                    ->where('is_aktif', true))
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id);

            if ($requestedBarangIds->diff($sourceBarangIds)->isNotEmpty()
                || $requestedBarangIds->diff($activeUnitBarangIds)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Barang pengembalian harus aktif pada unit ini dan tercantum pada pengeluaran asal.',
                ]);
            }

            $return = Pengembalian::query()->create([
                'nomor_pengembalian' => sprintf(
                    'RET-GU-%s-%s',
                    now()->format('Ymd'),
                    strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
                ),
                'unit_bisnis_id' => $unit->getKey(),
                'pengeluaran_asal_id' => $source->getKey(),
                'tanggal_pengembalian' => $validated['tanggal_pengembalian'],
                'dikembalikan_oleh_nama' => $validated['dikembalikan_oleh_nama'] ?? null,
                'dicatat_oleh' => $actor->getKey(),
                'status' => 'draft',
                'catatan' => $validated['catatan'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $qty = round((float) $item['qty_dikembalikan'], 4);
                $qtyLayak = round((float) ($item['qty_layak_pakai'] ?? 0), 4);
                $qtyRusak = round((float) ($item['qty_rusak'] ?? ($qty - $qtyLayak)), 4);

                if (round($qtyLayak + $qtyRusak, 4) !== $qty) {
                    throw ValidationException::withMessages([
                        'items' => 'Jumlah barang layak dan rusak harus sama dengan Qty Dikembalikan.',
                    ]);
                }

                DetailPengembalian::query()->create([
                    'pengembalian_id' => $return->getKey(),
                    'barang_id' => (int) $item['barang_id'],
                    'qty_dikembalikan' => $qty,
                    'qty_layak_pakai' => $qtyLayak,
                    'qty_rusak' => $qtyRusak,
                    'kondisi' => $item['kondisi'],
                    'nilai_unit_referensi' => null,
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $return->fresh(['details.barang']);
        });
    }

    public function inspect(UnitBisnis $unit, User $actor, Pengembalian $pengembalian): Pengembalian
    {
        return DB::transaction(function () use ($unit, $actor, $pengembalian): Pengembalian {
            $locked = Pengembalian::query()
                ->whereKey($pengembalian->getKey())
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'draft' || $locked->pengeluaran_asal_id === null) {
                throw ValidationException::withMessages([
                    'pengembalian' => 'Hanya draft dengan pengeluaran asal yang dapat diperiksa.',
                ]);
            }

            $locked->update([
                'status' => 'diperiksa',
                'diperiksa_oleh' => $actor->getKey(),
            ]);

            return $locked->fresh();
        });
    }

    public function post(UnitBisnis $unit, User $actor, Pengembalian $pengembalian): Pengembalian
    {
        return DB::transaction(function () use ($unit, $actor, $pengembalian): Pengembalian {
            $locked = Pengembalian::query()
                ->with('details.barang')
                ->whereKey($pengembalian->getKey())
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'diperiksa' || $locked->pengeluaran_asal_id === null) {
                throw ValidationException::withMessages([
                    'pengembalian' => 'Pengembalian harus diperiksa dan memiliki pengeluaran asal sebelum diposting.',
                ]);
            }

            $source = Pengeluaran::query()
                ->with('details')
                ->whereKey($locked->pengeluaran_asal_id)
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->lockForUpdate()
                ->firstOrFail();
            $tanggal = $locked->tanggal_pengembalian->toDateString();
            $this->dailyHppService->assertPeriodOpen((int) $unit->getKey(), $tanggal);

            $sourceDetails = $source->details->groupBy('barang_id');
            $existingReturns = DB::table('detail_pengembalians')
                ->join('pengembalians', 'pengembalians.id', '=', 'detail_pengembalians.pengembalian_id')
                ->where('pengembalians.unit_bisnis_id', $unit->getKey())
                ->where('pengembalians.pengeluaran_asal_id', $source->getKey())
                ->whereIn('pengembalians.status', ['diperiksa', 'posted'])
                ->where('pengembalians.id', '!=', $locked->getKey())
                ->selectRaw('detail_pengembalians.barang_id, SUM(detail_pengembalians.qty_dikembalikan) AS qty')
                ->groupBy('detail_pengembalians.barang_id')
                ->pluck('qty', 'barang_id');

            $affectedBarangIds = [];
            $returnedQtyByBarang = $existingReturns
                ->mapWithKeys(static fn (mixed $qty, string|int $barangId): array => [(int) $barangId => (float) $qty])
                ->all();
            foreach ($locked->details as $detail) {
                $issuedDetails = $sourceDetails->get($detail->barang_id, collect());
                if ($issuedDetails->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => "Barang {$detail->barang_id} tidak terdapat pada pengeluaran asal.",
                    ]);
                }

                $issuedQty = (float) $issuedDetails->sum('qty');
                $previouslyReturned = (float) ($returnedQtyByBarang[$detail->barang_id] ?? 0);
                $returnQty = (float) $detail->qty_dikembalikan;
                if ($previouslyReturned + $returnQty > $issuedQty + 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "Total barang kembali melebihi Qty Pengeluaran asal untuk {$detail->barang?->nama}.",
                    ]);
                }

                $issuedQtyForBarang = (float) $issuedDetails->sum('qty');
                $issuedValueForBarang = (float) $issuedDetails->sum(
                    static fn (DetailPengeluaran $sourceDetail): float => (float) $sourceDetail->qty
                        * (float) ($sourceDetail->hpp_unit_saat_transaksi ?? 0),
                );
                $hpp = $issuedQtyForBarang > 0 ? round($issuedValueForBarang / $issuedQtyForBarang, 6) : 0.0;
                $layakQty = (float) $detail->qty_layak_pakai;
                $rusakQty = (float) $detail->qty_rusak;
                if (round($layakQty + $rusakQty, 4) !== round($returnQty, 4)) {
                    throw ValidationException::withMessages([
                        'items' => "Qty layak dan rusak untuk {$detail->barang?->nama} harus sama dengan total kembali.",
                    ]);
                }

                $detail->update(['nilai_unit_referensi' => $hpp]);
                $returnedQtyByBarang[$detail->barang_id] = round($previouslyReturned + $returnQty, 4);

                if ($layakQty > 0 && $detail->barang instanceof Barang) {
                    $this->stockLedgerService->recordAdjustment(
                        unit: $unit,
                        barang: $detail->barang,
                        deltaQty: $layakQty,
                        jenisMutasi: MutasiStok::JENIS_RETUR,
                        tanggal: $tanggal,
                        referensiType: Pengembalian::class,
                        referensiId: (int) $locked->getKey(),
                        referensiDetailId: (int) $detail->getKey(),
                        catatan: "Pengembalian layak pakai {$locked->nomor_pengembalian}",
                        userId: (int) $actor->getKey(),
                        hargaSatuan: $hpp,
                    );
                    $affectedBarangIds[] = $detail->barang_id;
                }
            }

            $locked->update([
                'status' => 'posted',
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket(
                    $unit,
                    (int) $barangId,
                    $tanggal,
                    (int) $actor->getKey(),
                );
            }

            return $locked->fresh(['details.barang', 'postedBy']);
        }, attempts: 3);
    }
}
