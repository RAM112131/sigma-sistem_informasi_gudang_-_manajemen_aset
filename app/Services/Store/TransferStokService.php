<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailTransferStok;
use App\Models\MutasiStok;
use App\Models\Pembelian;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class TransferStokService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
    ) {}

    public function listTransfers(UnitBisnis $storeUnit): LengthAwarePaginator
    {
        return TransferStok::query()
            ->with(['unitTujuan:id,nama', 'pembelian:id,nomor_po', 'pembuat:id,name', 'pengirim:id,name'])
            ->withCount('details')
            ->where('unit_asal_id', $storeUnit->id)
            ->latest('tanggal')
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return Collection<int, Pembelian>
     */
    public function listApprovedInternalStorePos(): Collection
    {
        return Pembelian::query()
            ->with(['unitBisnis:id,nama', 'details.barang.satuan'])
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->where('tujuan_type', 'internal_store')
            ->whereDoesntHave('transferStok')
            ->latest('approved_at')
            ->get();
    }

    public function getTransferDetail(TransferStok $transferStok): TransferStok
    {
        return $transferStok->loadMissing([
            'unitAsal:id,nama',
            'unitTujuan:id,nama',
            'pembelian:id,nomor_po,tanggal',
            'pembuat:id,name',
            'pengirim:id,name',
            'details.barang:id,kode,nama,satuan_id',
            'details.barang.satuan:id,nama',
        ]);
    }

    /**
     * @param  array{tanggal?: string|null, supir_pengantar?: string|null, catatan?: string|null}  $validated
     */
    public function createFromPo(UnitBisnis $storeUnit, User $actor, Pembelian $pembelian, array $validated = []): TransferStok
    {
        return DB::transaction(function () use ($storeUnit, $actor, $pembelian, $validated): TransferStok {
            $lockedPo = Pembelian::query()
                ->with('details.barang')
                ->whereKey($pembelian->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtoupper((string) $lockedPo->status) !== 'DISETUJUI' || $lockedPo->tujuan_type !== 'internal_store') {
                throw new InvalidArgumentException('Hanya PO internal_store berstatus DISETUJUI yang dapat ditransfer.');
            }

            if (TransferStok::query()->where('pembelian_id', $lockedPo->id)->exists()) {
                throw new InvalidArgumentException("PO {$lockedPo->nomor_po} sudah pernah dibuatkan dokumen transfer Store.");
            }

            $tanggal = $validated['tanggal'] ?? now()->toDateString();
            $nomorSj = sprintf('SJ-TRF-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $transfer = TransferStok::query()->create([
                'nomor_sj' => $nomorSj,
                'pembelian_id' => $lockedPo->id,
                'unit_asal_id' => $storeUnit->id,
                'unit_tujuan_id' => $lockedPo->unit_bisnis_id,
                'tanggal' => $tanggal,
                'status' => 'DIKIRIM',
                'supir_pengantar' => $validated['supir_pengantar'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'dibuat_oleh' => $actor->id,
                'dikirim_oleh' => $actor->id,
                'dikirim_at' => now(),
            ]);

            foreach ($lockedPo->details as $detail) {
                $qty = (float) $detail->qty_diminta;
                $stokAsal = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $detail->barang_id)
                    ->lockForUpdate()
                    ->first();

                $saldoAsal = (float) ($stokAsal?->qty ?? 0);
                if ($saldoAsal < $qty) {
                    throw new InvalidArgumentException("Stok Store tidak mencukupi untuk {$detail->barang?->nama} (sisa {$saldoAsal}, butuh {$qty}).");
                }

                $hppAsalSnapshot = (float) ($stokAsal?->hpp_terakhir ?? $detail->estimasi_harga ?? 0);

                $transferDetail = DetailTransferStok::query()->create([
                    'transfer_stok_id' => $transfer->id,
                    'barang_id' => $detail->barang_id,
                    'satuan_id' => $detail->satuan_id ?? $detail->barang?->satuan_id,
                    'qty_dikirim' => $qty,
                    'qty_diterima' => 0,
                    'hpp_asal_snapshot' => $hppAsalSnapshot,
                    'catatan' => $detail->catatan,
                ]);

                if ($detail->barang instanceof Barang) {
                    $this->stockLedgerService->recordOutgoingStock(
                        unit: $storeUnit,
                        barang: $detail->barang,
                        qty: $qty,
                        jenisMutasi: MutasiStok::JENIS_TRANSFER_KELUAR,
                        tanggal: $tanggal,
                        referensiType: TransferStok::class,
                        referensiId: $transfer->id,
                        catatan: "Transfer ke unit ({$transfer->nomor_sj})",
                        userId: $actor->id,
                        referensiDetailId: (int) $transferDetail->id,
                    );
                }
            }

            $lockedPo->update(['status' => 'DIPESAN']);

            return $transfer->load(['unitTujuan', 'details.barang']);
        });
    }
}
