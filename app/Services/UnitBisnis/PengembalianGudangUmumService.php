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
use App\Services\AdminGu\Reports\ReportCache;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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
                'pengeluaranAsal:id,nomor_pengeluaran',
                'pencatat:id,name',
                'pemeriksa:id,name',
                'postedBy:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('nomor_pengembalian', 'like', "%{$search}%")
                        ->orWhereHas('pengeluaranAsal', fn (Builder $issue) => $issue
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
                ->with([
                    'details.barang:id,kode,nama,satuan_id',
                    'details.barang.satuan:id_satuan,nama',
                ])
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->whereHas('details')
                ->orderByDesc('tanggal_pengeluaran')
                ->orderByDesc('id')
                ->get(['id', 'nomor_pengeluaran', 'unit_bisnis_id', 'tanggal_pengeluaran']),
            'barangs' => Barang::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama']),
        ];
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
