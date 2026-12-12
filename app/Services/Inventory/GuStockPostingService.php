<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Barang;
use App\Models\MutasiStok;
use App\Models\PenerimaanPemindahanUnit;
use App\Models\PenerimaanUnit;
use App\Models\PengeluaranUnit;
use App\Models\PengeluaranUnitDetail;
use App\Models\PengembalianUnit;
use App\Models\Stok;
use App\Models\StokOpname;
use App\Models\TransferBarang;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Support\Carbon;

/**
 * Bridges Gudang Umum documents to the single stock ledger (PRD §6).
 *
 * Every posting is keyed by (referensi_type, referensi_id, sumber_detail_id)
 * and synchronized against the sum of already-posted movements, so the same
 * document can be re-verified or reopened without double counting.
 */
final class GuStockPostingService
{
    private const float EPSILON = 0.0001;

    public function __construct(
        private readonly StockLedgerService $ledger,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function resolveUnit(?User $user = null): ?UnitBisnis
    {
        return $this->unitResolver->resolve($user, 'unit_bisnis');
    }

    /**
     * Post a supplier receipt once its quantities and purchase price are verified.
     *
     * @return int number of ledger movements created/adjusted
     */
    public function postSupplierReceipt(PenerimaanUnit $receipt, ?User $user = null): int
    {
        $unit = $this->resolveUnit($user);

        if (! $unit instanceof UnitBisnis) {
            return 0;
        }

        $receipt->loadMissing('details');

        $changes = 0;

        foreach ($receipt->details as $detail) {
            $barang = $this->resolveBarang($detail->barang_id);

            if (! $barang instanceof Barang) {
                continue;
            }

            $targetQty = $this->goodReceiptQuantity(
                $detail->qty_diperiksa,
                $detail->qty_rusak_diperiksa,
                $detail->qty_diterima,
                $detail->qty_rusak,
            );

            $changes += $this->synchronize(
                unit: $unit,
                barang: $barang,
                targetQty: $targetQty,
                hargaSatuan: $this->detailPrice($detail->harga_beli, $barang),
                tanggal: $this->dateOf($receipt->tanggal_terima),
                jenisMasuk: MutasiStok::JENIS_MASUK,
                referensiType: PenerimaanUnit::class,
                referensiId: (int) $receipt->getKey(),
                sumberDetailId: (int) $detail->getKey(),
                catatan: "Penerimaan {$receipt->nomor_rcv} dari {$receipt->nama_supplier}",
                userId: $user?->getKey(),
            );
        }

        return $changes;
    }

    /**
     * Post the physical receipt of a Store transfer into the unit warehouse.
     *
     * The unit value follows the Store's weighted-average HPP, so inventory
     * value is conserved across the transfer.
     *
     * @return int number of ledger movements created/adjusted
     */
    public function postTransferReceipt(PenerimaanPemindahanUnit $receipt, ?User $user = null): int
    {
        $unit = $this->resolveUnit($user);

        if (! $unit instanceof UnitBisnis) {
            return 0;
        }

        $barang = $this->resolveBarang($receipt->barang_id);

        if (! $barang instanceof Barang) {
            return 0;
        }

        $receipt->loadMissing('transfer');

        $targetQty = $this->goodReceiptQuantity(
            $receipt->qty_diperiksa,
            $receipt->qty_rusak_diperiksa,
            $receipt->qty_diterima,
            $receipt->qty_rusak,
        );

        $tanggal = $this->dateOf($receipt->diterima_at ?? $receipt->created_at);

        return $this->synchronize(
            unit: $unit,
            barang: $barang,
            targetQty: $targetQty,
            hargaSatuan: $this->transferUnitCost($receipt, $barang),
            tanggal: $tanggal,
            jenisMasuk: MutasiStok::JENIS_TRANSFER_MASUK,
            referensiType: PenerimaanPemindahanUnit::class,
            referensiId: (int) $receipt->getKey(),
            sumberDetailId: (int) $receipt->getKey(),
            catatan: 'Terima kiriman '.($receipt->transfer?->nomor_sj ?? 'Gudang Store'),
            userId: $user?->getKey(),
        );
    }

    /**
     * Post goods issued to a requesting department and align the detail HPP.
     *
     * @return int number of ledger movements created/adjusted
     */
    public function postIssue(PengeluaranUnit $issue, ?User $user = null): int
    {
        $unit = $this->resolveUnit($user);

        if (! $unit instanceof UnitBisnis) {
            return 0;
        }

        $issue->loadMissing('details');
        $changes = 0;

        foreach ($issue->details as $detail) {
            $barang = $this->resolveBarang($detail->barang_id);

            if (! $barang instanceof Barang) {
                continue;
            }

            $targetQty = round(max(0.0, (float) ($detail->qty_keluar_rekonsiliasi ?? $detail->qty)), 4);

            $changes += $this->synchronize(
                unit: $unit,
                barang: $barang,
                targetQty: $targetQty,
                hargaSatuan: null,
                tanggal: $this->dateOf($issue->tanggal),
                jenisMasuk: MutasiStok::JENIS_RETUR,
                referensiType: PengeluaranUnit::class,
                referensiId: (int) $issue->getKey(),
                sumberDetailId: (int) $detail->getKey(),
                catatan: "BPB {$issue->nomor_bpb} untuk {$issue->bagian_peminta}",
                userId: $user?->getKey(),
                outgoing: true,
            );

            $this->syncDetailHpp($detail, $unit, $barang);
        }

        return $changes;
    }

    /**
     * Post unused goods returned to the warehouse at the original issue HPP.
     *
     * @return int number of ledger movements created/adjusted
     */
    public function postReturn(PengembalianUnit $pengembalian, ?User $user = null): int
    {
        $unit = $this->resolveUnit($user);

        if (! $unit instanceof UnitBisnis) {
            return 0;
        }

        $barang = $this->resolveBarang($pengembalian->barang_id);

        if (! $barang instanceof Barang) {
            return 0;
        }

        $detail = $pengembalian->pengeluaran_unit_detail_id !== null
            ? PengeluaranUnitDetail::query()->find($pengembalian->pengeluaran_unit_detail_id)
            : null;

        return $this->synchronize(
            unit: $unit,
            barang: $barang,
            targetQty: round(max(0.0, (float) $pengembalian->qty_kembali), 4),
            hargaSatuan: $this->detailPrice($detail?->harga_hpp, $barang),
            tanggal: $this->dateOf($pengembalian->tanggal_kembali),
            jenisMasuk: MutasiStok::JENIS_RETUR,
            referensiType: PengembalianUnit::class,
            referensiId: (int) $pengembalian->getKey(),
            sumberDetailId: (int) $pengembalian->getKey(),
            catatan: "Pengembalian {$pengembalian->nama_barang} dari {$pengembalian->bagian_peminta}",
            userId: $user?->getKey(),
        );
    }

    /**
     * Apply an applied stock opname by moving the ledger to the physical count.
     *
     * @return int number of ledger movements created
     */
    public function postOpname(StokOpname $opname, ?User $user = null): int
    {
        $unit = $this->resolveUnit($user);

        if (! $unit instanceof UnitBisnis) {
            return 0;
        }

        $opname->loadMissing('details');
        $changes = 0;

        foreach ($opname->details as $detail) {
            if ($detail->qty_fisik === null) {
                continue;
            }

            $barang = $this->resolveBarang($detail->barang_id);

            if (! $barang instanceof Barang) {
                continue;
            }

            $currentQty = (float) Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->where('is_aktif', true)
                ->sum('qty');

            $delta = round((float) $detail->qty_fisik - $currentQty, 4);

            if (abs($delta) < self::EPSILON) {
                continue;
            }

            $this->ledger->recordAdjustment(
                unit: $unit,
                barang: $barang,
                deltaQty: $delta,
                hargaSatuan: $this->detailPrice($detail->harga_satuan, $barang),
                tanggal: $this->dateOf($opname->tanggal_efektif),
                referensiType: StokOpname::class,
                referensiId: (int) $opname->getKey(),
                sumberDetailId: (int) $detail->getKey(),
                catatan: 'Penyesuaian opname '.$opname->periode->format('Y-m'),
                userId: $user?->getKey(),
            );

            $changes++;
        }

        return $changes;
    }

    /**
     * Move the ledger towards a target quantity for one document line.
     */
    private function synchronize(
        UnitBisnis $unit,
        Barang $barang,
        float $targetQty,
        ?float $hargaSatuan,
        string $tanggal,
        string $jenisMasuk,
        string $referensiType,
        int $referensiId,
        int $sumberDetailId,
        string $catatan,
        ?int $userId,
        bool $outgoing = false,
    ): int {
        $posted = (float) MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->where('referensi_type', $referensiType)
            ->where('referensi_id', $referensiId)
            ->where('sumber_detail_id', $sumberDetailId)
            ->where('status', MutasiStok::STATUS_POSTED)
            ->sum('qty_perubahan');

        $signedTarget = $outgoing ? -$targetQty : $targetQty;
        $delta = round($signedTarget - $posted, 4);

        if (abs($delta) < self::EPSILON) {
            return 0;
        }

        if ($delta > 0) {
            // A positive delta restores quantity. For outgoing documents this is
            // a correction, so the value must return at the original issue HPP
            // instead of the current moving average.
            $restorePrice = $outgoing
                ? $this->postedUnitValue($unit, $barang, $referensiType, $referensiId, $sumberDetailId, $hargaSatuan)
                : ($hargaSatuan ?? 0.0);

            $this->ledger->recordIncomingReceipt(
                unit: $unit,
                barang: $barang,
                qty: $delta,
                hargaSatuan: $restorePrice,
                tanggal: $tanggal,
                referensiType: $referensiType,
                referensiId: $referensiId,
                sumberDetailId: $sumberDetailId,
                catatan: $posted != 0 ? $catatan.' (koreksi)' : $catatan,
                userId: $userId,
                jenisMutasi: $outgoing ? MutasiStok::JENIS_REVERSAL : $jenisMasuk,
            );
        } else {
            $this->ledger->recordOutgoingStock(
                unit: $unit,
                barang: $barang,
                qty: abs($delta),
                jenisMutasi: $outgoing ? MutasiStok::JENIS_KELUAR : MutasiStok::JENIS_REVERSAL,
                tanggal: $tanggal,
                referensiType: $referensiType,
                referensiId: $referensiId,
                sumberDetailId: $sumberDetailId,
                catatan: $posted != 0 || ! $outgoing ? $catatan.' (koreksi)' : $catatan,
                userId: $userId,
                allowNegative: ! $outgoing,
            );
        }

        return 1;
    }

    /**
     * Weighted average value of the movements already posted for one line.
     */
    private function postedUnitValue(
        UnitBisnis $unit,
        Barang $barang,
        string $referensiType,
        int $referensiId,
        int $sumberDetailId,
        ?float $fallback,
    ): float {
        $posted = MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->where('referensi_type', $referensiType)
            ->where('referensi_id', $referensiId)
            ->where('sumber_detail_id', $sumberDetailId)
            ->where('status', MutasiStok::STATUS_POSTED)
            ->where('qty_perubahan', '<>', 0)
            ->get(['qty_perubahan', 'nilai_mutasi']);

        $qty = 0.0;
        $value = 0.0;

        foreach ($posted as $movement) {
            $qty += abs((float) $movement->qty_perubahan);
            $value += abs((float) $movement->nilai_mutasi);
        }

        if ($qty > 0 && $value > 0) {
            return round($value / $qty, 6);
        }

        return $fallback ?? 0.0;
    }

    private function syncDetailHpp(PengeluaranUnitDetail $detail, UnitBisnis $unit, Barang $barang): void
    {
        $movement = MutasiStok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->where('referensi_type', PengeluaranUnit::class)
            ->where('referensi_id', $detail->pengeluaran_unit_id)
            ->where('sumber_detail_id', $detail->getKey())
            ->where('status', MutasiStok::STATUS_POSTED)
            ->orderByDesc('id')
            ->first(['harga_satuan']);

        if ($movement === null) {
            return;
        }

        $hpp = (float) $movement->harga_satuan;

        if ($hpp <= 0) {
            return;
        }

        $netUsed = max(0.0, round((float) $detail->qty - (float) $detail->qty_kembali, 3));

        $detail->forceFill([
            'harga_hpp' => round($hpp, 2),
            'subtotal_nilai' => round($netUsed * $hpp, 2),
        ])->save();
    }

    private function goodReceiptQuantity(
        mixed $checkedQty,
        mixed $checkedDamaged,
        mixed $receivedQty,
        mixed $damagedQty,
    ): float {
        $quantity = $checkedQty !== null ? (float) $checkedQty : (float) $receivedQty;
        $damaged = $checkedQty !== null ? (float) ($checkedDamaged ?? $damagedQty ?? 0) : (float) ($damagedQty ?? 0);

        return round(max(0.0, $quantity - $damaged), 4);
    }

    private function transferUnitCost(PenerimaanPemindahanUnit $receipt, Barang $barang): float
    {
        $transfer = $receipt->transfer;

        if ($transfer instanceof TransferBarang && $transfer->getKey() !== null) {
            $outgoing = MutasiStok::query()
                ->where('referensi_type', TransferBarang::class)
                ->where('referensi_id', $transfer->getKey())
                ->where('jenis_mutasi', MutasiStok::JENIS_TRANSFER_KELUAR)
                ->where('status', MutasiStok::STATUS_POSTED)
                ->where('qty_perubahan', '<', 0)
                ->orderBy('id')
                ->first(['nilai_mutasi', 'qty_perubahan']);

            if ($outgoing instanceof MutasiStok) {
                $outQty = abs((float) $outgoing->qty_perubahan);

                if ($outQty > 0 && (float) $outgoing->nilai_mutasi > 0) {
                    return round((float) $outgoing->nilai_mutasi / $outQty, 6);
                }
            }
        }

        return $this->detailPrice(null, $barang);
    }

    private function detailPrice(mixed $price, Barang $barang): float
    {
        $value = (float) ($price ?? 0);

        if ($value > 0) {
            return round($value, 6);
        }

        return max(0.0, round((float) ($barang->harga_satuan ?? 0), 6));
    }

    private function resolveBarang(?int $barangId): ?Barang
    {
        if ($barangId === null) {
            return null;
        }

        return Barang::query()->whereKey($barangId)->first();
    }

    private function dateOf(mixed $value): string
    {
        if ($value === null) {
            return now()->toDateString();
        }

        return Carbon::parse($value)->toDateString();
    }
}
