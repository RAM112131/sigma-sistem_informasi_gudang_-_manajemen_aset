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

    public function listApprovedInternalStorePos(?UnitBisnis $storeUnit = null): Collection
    {
        return Pembelian::query()
            ->with(['unitBisnis:id,nama', 'details.barang.satuan'])
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->where('tujuan_type', 'internal_store')
            ->when(
                $storeUnit instanceof UnitBisnis,
                static fn ($q) => $q->where('tujuan_unit_bisnis_id', $storeUnit->id),
                static fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->whereDoesntHave('transferStok')
            ->latest('approved_at')
            ->get();
    }

    public function getTransferDetail(TransferStok $transferStok, ?UnitBisnis $storeUnit = null): TransferStok
    {
        if ($storeUnit instanceof UnitBisnis && (int) $transferStok->unit_asal_id !== (int) $storeUnit->id) {
            throw new InvalidArgumentException('Dokumen transfer bukan milik unit Store ini.');
        }

        return $transferStok->loadMissing([
            'unitAsal:id,nama',
            'unitTujuan:id,nama',
            'pembelian:id,nomor_po,tanggal',
            'pembuat:id,name',
            'pengirim:id,name',
            'details.barang:id,kode,nama,satuan_id',
            'details.barang.satuan:id_satuan,nama',
        ]);
    }

    public function createFromPo(UnitBisnis $storeUnit, User $actor, Pembelian $pembelian, array $validated = []): TransferStok
    {
        return DB::transaction(function () use ($storeUnit, $actor, $pembelian, $validated): TransferStok {
            $lockedPo = Pembelian::query()
                ->with('details.barang')
                ->whereKey($pembelian->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtoupper((string) $lockedPo->status) !== 'DISETUJUI'
                || $lockedPo->tujuan_type !== 'internal_store'
                || (int) $lockedPo->tujuan_unit_bisnis_id !== (int) $storeUnit->id) {
                throw new InvalidArgumentException('Hanya PO internal_store berstatus DISETUJUI untuk unit Store ini yang dapat ditransfer.');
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
                'status' => 'DRAFT',
                'supir_pengantar' => $validated['supir_pengantar'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'dibuat_oleh' => $actor->id,
            ]);

            foreach ($lockedPo->details as $detail) {
                $qty = (float) $detail->qty_diminta;
                $stokAsal = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $detail->barang_id)
                    ->first();

                $hppAsalSnapshot = (float) ($stokAsal?->hpp_terakhir ?? 0);

                DetailTransferStok::query()->create([
                    'transfer_stok_id' => $transfer->id,
                    'barang_id' => $detail->barang_id,
                    'satuan_id' => $detail->satuan_id ?? $detail->barang?->satuan_id,
                    'qty_dikirim' => $qty,
                    'qty_diterima' => 0,
                    'hpp_asal_snapshot' => $hppAsalSnapshot,
                    'catatan' => $detail->catatan,
                ]);
            }

            return $transfer->load(['unitTujuan', 'details.barang']);
        });
    }

    public function markPrepared(UnitBisnis $storeUnit, TransferStok $transfer): TransferStok
    {
        return DB::transaction(function () use ($storeUnit, $transfer): TransferStok {
            $locked = TransferStok::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->unit_asal_id !== (int) $storeUnit->id || strtoupper((string) $locked->status) !== 'DRAFT') {
                throw new InvalidArgumentException('Hanya dokumen transfer berstatus DRAFT yang dapat ditandai siap.');
            }

            $locked->update(['status' => 'DISIAPKAN']);

            return $locked->fresh(['unitTujuan', 'details.barang']);
        });
    }

    public function dispatchTransfer(UnitBisnis $storeUnit, User $actor, TransferStok $transfer, ?string $supir = null): TransferStok
    {
        return DB::transaction(function () use ($storeUnit, $actor, $transfer, $supir): TransferStok {
            $locked = TransferStok::query()
                ->with(['details.barang', 'pembelian'])
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_asal_id !== (int) $storeUnit->id
                || ! in_array(strtoupper((string) $locked->status), ['DRAFT', 'DISIAPKAN'], true)) {
                throw new InvalidArgumentException('Hanya dokumen transfer berstatus DRAFT atau DISIAPKAN yang dapat dikirim.');
            }

            $tanggal = $locked->tanggal?->toDateString() ?? now()->toDateString();

            foreach ($locked->details as $detail) {
                $qty = (float) $detail->qty_dikirim;
                $stokAsal = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $detail->barang_id)
                    ->lockForUpdate()
                    ->first();

                $saldoAsal = (float) ($stokAsal?->qty ?? 0);
                if ($saldoAsal < $qty) {
                    throw new InvalidArgumentException("Stok Store tidak mencukupi untuk {$detail->barang?->nama} (sisa {$saldoAsal}, butuh {$qty}).");
                }

                $hppAsalSnapshot = (float) ($stokAsal?->hpp_terakhir ?? 0);
                if ($hppAsalSnapshot <= 0) {
                    $hppAsalSnapshot = (float) ($detail->hpp_asal_snapshot ?? 0);
                }
                $detail->update(['hpp_asal_snapshot' => $hppAsalSnapshot]);

                if ($detail->barang instanceof Barang) {
                    $this->stockLedgerService->recordOutgoingStock(
                        unit: $storeUnit,
                        barang: $detail->barang,
                        qty: $qty,
                        jenisMutasi: MutasiStok::JENIS_TRANSFER_KELUAR,
                        tanggal: $tanggal,
                        referensiType: TransferStok::class,
                        referensiId: $locked->id,
                        catatan: "Transfer ke unit ({$locked->nomor_sj})",
                        userId: $actor->id,
                        referensiDetailId: (int) $detail->id,
                    );
                }
            }

            $locked->update([
                'status' => 'DIKIRIM',
                'supir_pengantar' => $supir !== null && trim($supir) !== '' ? trim($supir) : $locked->supir_pengantar,
                'dikirim_oleh' => $actor->id,
                'dikirim_at' => now(),
            ]);

            if ($locked->pembelian instanceof Pembelian) {
                $locked->pembelian->update(['status' => 'DIPESAN']);
            }

            return $locked->fresh(['unitTujuan', 'details.barang']);
        });
    }
}
